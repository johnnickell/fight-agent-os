#include "publisher.h"

#include <CommonCrypto/CommonDigest.h>
#include <assert.h>
#include <errno.h>
#include <fcntl.h>
#include <stdio.h>
#include <string.h>
#include <sys/file.h>
#include <sys/stat.h>
#include <sys/xattr.h>
#include <unistd.h>

#define COMMON "repo/.git"
#define CONFIG COMMON "/config"
#define SAVED COMMON "/config.saved"
#define GIT_LOCK COMMON "/config.lock"
#define HOST_LOCK COMMON "/fightagentos-checkoutlink.lock"

struct fixture {
    struct fight_marker_target target;
    unsigned admitted, finalized;
    bool allow, acknowledge, move;
    const char *change_admin_file;
    struct fight_file_id after;
};

static ssize_t read_bytes(const char *path, char *bytes)
{
    int fd = open(path, O_RDONLY | O_NOFOLLOW);
    assert(fd >= 0);
    ssize_t size = read(fd, bytes, 16384);
    assert(size >= 0 && size < 16384);
    assert(close(fd) == 0);
    return size;
}

static void add(const char *path, const char *value)
{
    int fd = open(path, O_CREAT | O_APPEND | O_WRONLY | O_NOFOLLOW, 0600);
    assert(fd >= 0 && write(fd, value, strlen(value)) == (ssize_t)strlen(value) && close(fd) == 0);
}

static struct fight_file_id id(const char *path)
{
    struct stat st;
    assert(lstat(path, &st) == 0);
    return (struct fight_file_id){(uint64_t)st.st_dev, st.st_ino};
}

static void read_baseline(struct fixture *f)
{
    char bytes[16384];
    f->target.config_before = id(CONFIG);
    struct stat st;
    assert(stat(CONFIG, &st) == 0);
    f->target.config_mode = st.st_mode & 0777;
    f->target.config_group = st.st_gid;
    CC_SHA256(bytes, (CC_LONG)read_bytes(CONFIG, bytes), f->target.config_sha256);
    ssize_t provenance = getxattr(CONFIG, "com.apple.provenance", bytes, sizeof(bytes), 0, XATTR_NOFOLLOW);
    assert(provenance >= 0 || errno == ENOATTR);
    CC_SHA256(bytes, provenance < 0 ? 0 : (CC_LONG)provenance, f->target.provenance_sha256);
}

static void locked(void)
{
    int fd = open(HOST_LOCK, O_RDWR | O_NOFOLLOW);
    assert(fd >= 0 && flock(fd, LOCK_EX | LOCK_NB) == -1 && errno == EWOULDBLOCK && close(fd) == 0);
}

static bool admit(void *session)
{
    struct fixture *f = session;
    locked();
    ++f->admitted;
    if (f->move) {
        assert(rename(COMMON, "repo/.git-moved") == 0);
        assert(mkdir(COMMON, 0700) == 0);
    }
    if (f->change_admin_file) {
        add(f->change_admin_file, "changed-after-admission\n");
    }
    return f->allow;
}

static bool finalize(void *session, struct fight_file_id after)
{
    struct fixture *f = session;
    locked();
    assert(after.inode == id(CONFIG).inode);
    assert(after.inode != f->target.config_before.inode);
    f->after = after;
    ++f->finalized;
    return f->acknowledge;
}

static enum fight_marker_result run(struct fixture *f)
{
    return fight_publish_marker(&f->target, admit, finalize, f);
}

static void observe_primary(const char *root)
{
    struct fight_primary_observation before, after;
    char remotes[512];
    static const char source[] = "origin\0url\0https://example.invalid/project.git";
    assert(fight_observe_primary_checkout(root, "repo", &before, remotes, sizeof(remotes)));
    assert(!before.detached && before.inode == id(".").inode && before.device == id(".").device);
    assert(before.remote_bytes == sizeof(source) && !memcmp(remotes, source, sizeof(source)));
    assert(!fight_observe_primary_checkout(root, "Repo", &after, remotes, sizeof(remotes)));
    assert(symlink("repo", "alias") == 0 &&
        !fight_observe_primary_checkout(root, "alias", &after, remotes, sizeof(remotes)) && unlink("alias") == 0);
    size_t size = (size_t)read_bytes(CONFIG, (char[16384]){0});
    add(CONFIG, "\n[core]\nworktree = /outside\n");
    assert(!fight_observe_primary_checkout(root, "repo", &after, remotes, sizeof(remotes)) &&
        truncate(CONFIG, (off_t)size) == 0);
    add(CONFIG, "\n# in-place change\n");
    assert(fight_observe_primary_checkout(root, "repo", &after, remotes, sizeof(remotes)) &&
        !strcmp(before.objects, after.objects) && strcmp(before.preimage, after.preimage) &&
        truncate(CONFIG, (off_t)size) == 0);
    assert(access(GIT_LOCK, F_OK) == -1 && errno == ENOENT && access(HOST_LOCK, F_OK) == -1 && errno == ENOENT);
    puts("primary observation retains the pinned facts and safe source; aliases and layout overrides are refused");
}

int main(int argc, char **argv)
{
    assert((argc == 2 || argc == 3) && chdir(argv[1]) == 0);
    if (argc == 3 && !strcmp(argv[2], "observe-primary")) {
        observe_primary(argv[1]);
        return 0;
    }
    struct fight_primary_observation primary;
    char remotes[512];
    assert(!fight_observe_primary_checkout(argv[1], argc == 2 ? "copy" : "repo", &primary, remotes, sizeof(remotes)));
    struct fight_marker_target observed = {.root = argv[1], .common_relative = argc == 2 ? "copy/.git" : COMMON,
        .root_id = id(".")};
    if (argc == 2) {
        assert(!fight_observe_marker_preimage(&observed));
        assert(access("copy/.git/config.lock", F_OK) == -1 && errno == ENOENT);
        assert(access("copy/.git/fightagentos-checkoutlink.lock", F_OK) == -1 && errno == ENOENT);
        puts("copied marker refuses native preimage without creating locks");
        return 0;
    }
    puts("read-only native preimage and grant/target identity checks");
    struct fixture f = {.target = {.root = argv[1], .common_relative = COMMON, .root_id = id("."),
        .common_id = id(COMMON), .marker = argv[2]}};
    read_baseline(&f);
    assert(fight_observe_marker_preimage(&observed));
    assert(observed.common_id.inode == f.target.common_id.inode && observed.common_id.device == f.target.common_id.device);
    assert(observed.config_before.inode == f.target.config_before.inode &&
        observed.config_before.device == f.target.config_before.device && observed.config_group == f.target.config_group &&
        observed.config_mode == f.target.config_mode);
    assert(!memcmp(observed.config_sha256, f.target.config_sha256, sizeof(observed.config_sha256)) &&
        !memcmp(observed.provenance_sha256, f.target.provenance_sha256, sizeof(observed.provenance_sha256)));
    assert(access(GIT_LOCK, F_OK) == -1 && errno == ENOENT && access(HOST_LOCK, F_OK) == -1 && errno == ENOENT);
    observed.marker = argv[2];
    f.target = observed;
    ++observed.root_id.inode;
    assert(!fight_observe_marker_preimage(&observed));
    observed = f.target;
    observed.common_relative = "repo/../repo/.git";
    assert(!fight_observe_marker_preimage(&observed));
    struct fight_marker_target original = f.target;
    assert(run(&f) == FIGHT_MARKER_HELD && f.admitted == 1 && f.finalized == 0);
    assert(id(CONFIG).inode == original.config_before.inode);

    puts("admission denial and deterministic Host/Git contention");
    f.allow = true;
    int competing = open(HOST_LOCK, O_RDWR | O_NOFOLLOW);
    assert(competing >= 0 && flock(competing, LOCK_EX | LOCK_NB) == 0);
    assert(run(&f) == FIGHT_MARKER_BUSY && f.admitted == 1);
    assert(close(competing) == 0);
    add(GIT_LOCK, "foreign lock\n");
    ino_t foreign_lock = id(GIT_LOCK).inode;
    assert(run(&f) == FIGHT_MARKER_BUSY && id(GIT_LOCK).inode == foreign_lock && unlink(GIT_LOCK) == 0);

    puts("root/common drift, pinned config identity and unreadable profile refusal");
    ++f.target.root_id.inode;
    assert(run(&f) == FIGHT_MARKER_HELD);
    f.target = original;
    f.move = true;
    assert(run(&f) == FIGHT_MARKER_HELD);
    assert(rmdir(COMMON) == 0 && rename("repo/.git-moved", COMMON) == 0);
    f.move = false;
    puts("main and linked HEAD or backlink drift during admission must not publish");
    const char *admin_paths[] = {COMMON "/HEAD", COMMON "/worktrees/linked/HEAD",
        COMMON "/worktrees/linked/gitdir", COMMON "/worktrees/linked/commondir"};
    for (unsigned i = 0; i < sizeof(admin_paths) / sizeof(admin_paths[0]); ++i) {
        f.change_admin_file = admin_paths[i];
        struct stat before, after;
        assert(lstat(f.change_admin_file, &before) == 0);
        assert(run(&f) == FIGHT_MARKER_HELD && f.finalized == 0);
        assert(id(CONFIG).inode == original.config_before.inode && access(GIT_LOCK, F_OK) == -1 && errno == ENOENT);
        assert(lstat(f.change_admin_file, &after) == 0 && after.st_ino == before.st_ino && after.st_size > before.st_size);
        assert(truncate(f.change_admin_file, before.st_size) == 0);
    }
    f.change_admin_file = NULL;
    assert(rename(CONFIG, SAVED) == 0 && symlink("config.saved", CONFIG) == 0);
    observed = original;
    assert(!fight_observe_marker_preimage(&observed));
    assert(run(&f) == FIGHT_MARKER_HELD && unlink(CONFIG) == 0);
    char replacement[16385];
    replacement[read_bytes(SAVED, replacement)] = '\0';
    add(CONFIG, replacement);
    assert(chmod(CONFIG, original.config_mode) == 0 && fight_observe_marker_preimage(&observed));
    assert(observed.config_before.inode != original.config_before.inode &&
        !memcmp(observed.config_sha256, original.config_sha256, sizeof(observed.config_sha256)));
    assert(run(&f) == FIGHT_MARKER_HELD && f.finalized == 0);
    assert(unlink(CONFIG) == 0 && rename(SAVED, CONFIG) == 0);
    assert(chmod(CONFIG, 0664) == 0 && run(&f) == FIGHT_MARKER_HELD);
    assert(chmod(CONFIG, original.config_mode) == 0);
    add(COMMON "/worktrees/linked/config.worktree", "[fightagentos]\ncheckoutlink=unknown\n");
    assert(run(&f) == FIGHT_MARKER_HELD && unlink(COMMON "/worktrees/linked/config.worktree") == 0);

    puts("config semantic drift, includes, unknown values and duplicates refuse");
    const char *cases[] = {
        "[remote \"origin\"]\nurl = https://example.com/new.git\n",
        "[include]\npath = /never/read/this\n",
        "[FightAgentOS]\nCheckoutLink = unknown\n",
        "[fightagentos]\ncheckoutlink\ncheckoutlink = unknown\n",
    };
    char before[16384], after[16384];
    ssize_t baseline_size = read_bytes(CONFIG, before);
    for (unsigned i = 0; i < sizeof(cases) / sizeof(cases[0]); ++i) {
        add(CONFIG, cases[i]);
        if (i != 0) {
            assert(!fight_observe_marker_preimage(&observed));
            read_baseline(&f);
        }
        assert(run(&f) == FIGHT_MARKER_HELD && truncate(CONFIG, baseline_size) == 0);
        f.target = original;
    }

    puts("publish, pending B, readback, exact retry without replacement, retained byte/metadata preservation");
    assert(run(&f) == FIGHT_MARKER_PENDING && f.finalized == 1);
    ino_t published = f.after.inode;
    ssize_t published_size = read_bytes(CONFIG, after);
    assert(published_size > baseline_size && !memcmp(before, after, (size_t)baseline_size));
    struct stat st;
    assert(stat(CONFIG, &st) == 0 && st.st_mode == (S_IFREG | original.config_mode) &&
        st.st_uid == getuid() && st.st_gid == original.config_group);
    f.acknowledge = true;
    assert(run(&f) == FIGHT_MARKER_ACKNOWLEDGED && f.finalized == 2 && f.after.inode == published);
    assert(chmod(CONFIG, 0640) == 0 && run(&f) == FIGHT_MARKER_HELD && f.finalized == 2);
    assert(chmod(CONFIG, original.config_mode) == 0);
    assert(setxattr(CONFIG, "org.fight.fixture", "x", 1, 0, XATTR_NOFOLLOW) == 0);
    assert(run(&f) == FIGHT_MARKER_HELD && f.finalized == 2);
    assert(removexattr(CONFIG, "org.fight.fixture", XATTR_NOFOLLOW) == 0);
    add(CONFIG, "# changed after publication\n");
    assert(run(&f) == FIGHT_MARKER_HELD && f.finalized == 2 && truncate(CONFIG, published_size) == 0);
    assert(access(GIT_LOCK, F_OK) == -1 && errno == ENOENT);
    puts("native publisher fixture checks passed");
}
