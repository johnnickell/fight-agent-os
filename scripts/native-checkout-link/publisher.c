#include "publisher.h"

#if !defined(__APPLE__) || !defined(__MACH__)
#error Native checkout marker publication has not been qualified on this platform
#endif

#include <CommonCrypto/CommonDigest.h>
#include <dirent.h>
#include <errno.h>
#include <fcntl.h>
#include <limits.h>
#include <regex.h>
#include <spawn.h>
#include <stdio.h>
#include <stdlib.h>
#include <string.h>
#include <sys/acl.h>
#include <sys/file.h>
#include <sys/mount.h>
#include <sys/stat.h>
#include <sys/wait.h>
#include <sys/xattr.h>
#include <unistd.h>

#define DIR_FLAGS (O_RDONLY | O_DIRECTORY | O_NOFOLLOW | O_CLOEXEC)
#define FILE_FLAGS (O_NOFOLLOW | O_NONBLOCK | O_CLOEXEC)
#define HOST_LOCK "fightagentos-checkoutlink.lock"
#define GIT_LOCK "config.lock"
#define GIT "/Library/Developer/CommandLineTools/usr/bin/git"
#define MARKER_KEY "fightagentos.checkoutlink"
#define CONFIG_LIMIT 16384
#define DECODED_LIMIT 65536

static struct fight_file_id identity(struct stat st)
{
    return (struct fight_file_id){(uint64_t)st.st_dev, st.st_ino};
}

static bool has_id(struct stat st, struct fight_file_id id)
{
    struct fight_file_id actual = identity(st);
    return actual.device == id.device && actual.inode == id.inode;
}

static bool named(int dir, const char *name, int fd)
{
    struct stat pinned, current;
    return fstat(fd, &pinned) == 0 && fstatat(dir, name, &current, AT_SYMLINK_NOFOLLOW) == 0 &&
        has_id(current, identity(pinned));
}

static int walk(int base, const char *relative)
{
    int dir = dup(base);
    for (const char *p = relative; dir >= 0;) {
        size_t length = strcspn(p, "/");
        if (length == 0 || length > NAME_MAX || (length == 1 && p[0] == '.') ||
            (length == 2 && p[0] == '.' && p[1] == '.')) {
            close(dir);
            return -1;
        }
        char name[NAME_MAX + 1];
        memcpy(name, p, length);
        name[length] = '\0';
        int next = openat(dir, name, DIR_FLAGS);
        close(dir);
        if (!p[length]) {
            return next;
        }
        dir = next;
        p += length + 1;
    }
    return -1;
}

static bool owned_directory(int fd, struct stat *st, struct statfs *fs)
{
    return fstat(fd, st) == 0 && st->st_uid == geteuid() && !(st->st_mode & 0022) &&
        fstatfs(fd, fs) == 0 && !strcmp(fs->f_fstypename, "apfs") && (fs->f_flags & MNT_LOCAL) &&
        !(fs->f_flags & MNT_RDONLY);
}

/* Only preimage observation may discover a common-directory identity. Writers compare a retained one. */
static int open_common(const struct fight_marker_target *target, int *pinned_root, struct fight_file_id *observed)
{
    struct statfs root_fs, common_fs;
    struct stat st;
    int volume = open("/", DIR_FLAGS);
    if (volume < 0) {
        return -1;
    }
    int root = walk(volume, target->root + 1);
    close(volume);
    if (root < 0) {
        return -1;
    }
    int common = owned_directory(root, &st, &root_fs) && has_id(st, target->root_id)
        ? walk(root, target->common_relative) : -1;
    if (common >= 0) {
        if (!owned_directory(common, &st, &common_fs) || (!observed && !has_id(st, target->common_id)) ||
            memcmp(&root_fs.f_fsid, &common_fs.f_fsid, sizeof(root_fs.f_fsid))) {
            close(common);
            common = -1;
        } else if (observed) {
            *observed = identity(st);
        }
    }
    if (common >= 0 && pinned_root) {
        *pinned_root = root;
    } else {
        close(root);
    }
    return common;
}

static bool current_location(const struct fight_marker_target *target, int dir, int lock)
{
    int reopened = open_common(target, NULL, NULL);
    if (reopened < 0) {
        return false;
    }
    close(reopened);
    return named(dir, HOST_LOCK, lock);
}

#define PROVENANCE "com.apple.provenance"

/* macOS may attach provenance to newly created files. Never remove or synthesize it. */
static ssize_t provenance(int fd, char *bytes, size_t capacity)
{
    char name[sizeof(PROVENANCE)];
    ssize_t size = flistxattr(fd, name, sizeof(name), 0);
    if (size == 0) {
        return 0;
    }
    if (size != sizeof(name) || memcmp(name, PROVENANCE, sizeof(name))) {
        return -1;
    }
    size = fgetxattr(fd, PROVENANCE, bytes, capacity, 0, 0);
    return size > 0 ? size : -1;
}

static bool observed_provenance(int fd, const struct fight_marker_target *target)
{
    char bytes[128];
    unsigned char digest[CC_SHA256_DIGEST_LENGTH];
    ssize_t size = provenance(fd, bytes, sizeof(bytes));
    return size >= 0 && CC_SHA256(bytes, (CC_LONG)size, digest) &&
        !memcmp(digest, target->provenance_sha256, sizeof(digest));
}

static bool plain_file(int fd, struct stat *st)
{
    char bytes[128];
    if (fstat(fd, st) || !S_ISREG(st->st_mode) || st->st_nlink != 1 || st->st_uid != geteuid() ||
        (st->st_mode & 07022) || st->st_flags || provenance(fd, bytes, sizeof(bytes)) < 0) {
        return false;
    }
    acl_t acl = acl_get_fd_np(fd, ACL_TYPE_EXTENDED);
    if (!acl) {
        return errno == ENOENT;
    }
    acl_entry_t entry;
    bool empty = acl_get_entry(acl, ACL_FIRST_ENTRY, &entry) < 0 && errno == EINVAL;
    acl_free(acl);
    return empty;
}

static bool missing(int dir, const char *name)
{
    struct stat st;
    return fstatat(dir, name, &st, AT_SYMLINK_NOFOLLOW) < 0 && errno == ENOENT;
}

static ssize_t read_bounded(int fd, char *bytes, size_t capacity)
{
    size_t size = 0;
    while (size < capacity) {
        ssize_t n = pread(fd, bytes + size, capacity - size, (off_t)size);
        if (n < 0 && errno == EINTR) {
            continue;
        }
        if (n <= 0) {
            return n == 0 && !memchr(bytes, '\0', size) ? (ssize_t)size : -1;
        }
        size += (size_t)n;
    }
    return -1;
}

static ssize_t read_config(int fd, char *bytes)
{
    return read_bounded(fd, bytes, CONFIG_LIMIT + 1);
}

struct admin_file {
    struct fight_file_id id;
    unsigned char digest[CC_SHA256_DIGEST_LENGTH];
};

static bool admin_file(int dir, const char *name, struct admin_file *fact)
{
    int fd = openat(dir, name, FILE_FLAGS | O_RDONLY);
    if (fd < 0) {
        return false;
    }
    char bytes[PATH_MAX + 1];
    struct stat st;
    ssize_t size;
    bool ok = plain_file(fd, &st) && (size = read_bounded(fd, bytes, sizeof(bytes))) > 0 &&
        bytes[size - 1] == '\n' && named(dir, name, fd);
    if (ok) {
        fact->id = identity(st);
        CC_SHA256(bytes, (CC_LONG)size, fact->digest);
    }
    close(fd);
    return ok;
}

static int compare_digest(const void *left, const void *right)
{
    return memcmp(left, right, CC_SHA256_DIGEST_LENGTH);
}

/* Record Git's administrative facts, without following any registered backlink. */
static bool observe_worktree_admin(int dir, unsigned char *digest)
{
    struct {
        struct admin_file head;
        struct fight_file_id list_id;
        unsigned char entries[32][CC_SHA256_DIGEST_LENGTH];
    } snapshot = {0};
    if (!missing(dir, "config.worktree") || !admin_file(dir, "HEAD", &snapshot.head)) {
        return false;
    }
    int fd = openat(dir, "worktrees", DIR_FLAGS);
    if (fd < 0) {
        return errno == ENOENT && CC_SHA256(&snapshot, sizeof(snapshot), digest);
    }
    DIR *entries = fdopendir(fd);
    if (!entries) {
        close(fd);
        return false;
    }
    struct stat st;
    struct statfs fs;
    bool ok = false;
    size_t count = 0;
    if (owned_directory(fd, &st, &fs)) {
        snapshot.list_id = identity(st);
        for (;;) {
            errno = 0;
            struct dirent *entry = readdir(entries);
            if (!entry) {
                ok = errno == 0 && named(dir, "worktrees", fd);
                break;
            }
            if (!strcmp(entry->d_name, ".") || !strcmp(entry->d_name, "..")) {
                continue;
            }
            if (count == sizeof(snapshot.entries) / sizeof(*snapshot.entries) || entry->d_namlen > NAME_MAX) {
                break;
            }
            int admin = openat(fd, entry->d_name, DIR_FLAGS);
            if (admin < 0) {
                break;
            }
            struct {
                struct fight_file_id id;
                struct admin_file head, backlink, common;
                char name[NAME_MAX + 1];
            } link = {0};
            bool observed = owned_directory(admin, &st, &fs) && missing(admin, "config.worktree") &&
                admin_file(admin, "HEAD", &link.head) && admin_file(admin, "gitdir", &link.backlink) &&
                admin_file(admin, "commondir", &link.common) && named(fd, entry->d_name, admin);
            close(admin);
            if (!observed) {
                break;
            }
            link.id = identity(st);
            memcpy(link.name, entry->d_name, (size_t)entry->d_namlen + 1);
            CC_SHA256(&link, sizeof(link), snapshot.entries[count++]);
        }
    }
    closedir(entries);
    qsort(snapshot.entries, count, sizeof(*snapshot.entries), compare_digest);
    return ok && CC_SHA256(&snapshot, sizeof(snapshot), digest);
}

static bool same_worktree_admin(int dir, const struct fight_marker_target *target)
{
    unsigned char digest[CC_SHA256_DIGEST_LENGTH];
    return observe_worktree_admin(dir, digest) && !memcmp(digest, target->worktree_admin_sha256, sizeof(digest));
}

/* Use Git's grammar, but give the decoder only the pinned file on stdin and no repository context. */
static ssize_t decode(int fd, char *output)
{
    int channel[2];
    if (lseek(fd, 0, SEEK_SET) < 0 || pipe(channel)) {
        return -1;
    }
    posix_spawn_file_actions_t actions;
    posix_spawnattr_t attrs;
    bool initialized = posix_spawn_file_actions_init(&actions) == 0;
    bool attributes = posix_spawnattr_init(&attrs) == 0;
    char *argv[] = {GIT, "--git-dir=/dev/null", "--no-pager", "config", "--no-includes",
        "--file", "-", "--null", "--list", NULL};
    char *env[] = {"LC_ALL=C", NULL};
    pid_t child;
    bool started = initialized && attributes &&
        posix_spawnattr_setflags(&attrs, POSIX_SPAWN_CLOEXEC_DEFAULT) == 0 &&
        posix_spawn_file_actions_adddup2(&actions, fd, STDIN_FILENO) == 0 &&
        posix_spawn_file_actions_adddup2(&actions, channel[1], STDOUT_FILENO) == 0 &&
        posix_spawn_file_actions_addopen(&actions, STDERR_FILENO, "/dev/null", O_WRONLY, 0) == 0 &&
        posix_spawn(&child, GIT, &actions, &attrs, argv, env) == 0;
    if (initialized) {
        posix_spawn_file_actions_destroy(&actions);
    }
    if (attributes) {
        posix_spawnattr_destroy(&attrs);
    }
    close(channel[1]);
    size_t size = 0;
    ssize_t n = -1;
    if (started) {
        while (size < DECODED_LIMIT) {
            n = read(channel[0], output + size, DECODED_LIMIT - size);
            if (n < 0 && errno == EINTR) {
                continue;
            }
            if (n <= 0) {
                break;
            }
            size += (size_t)n;
        }
    }
    close(channel[0]);
    if (!started) {
        return -1;
    }
    int status;
    pid_t waited;
    do {
        waited = waitpid(child, &status, 0);
    } while (waited < 0 && errno == EINTR);
    return waited == child && WIFEXITED(status) && WEXITSTATUS(status) == 0 && n == 0 ? (ssize_t)size : -1;
}

static bool exact_keys(const char *output, ssize_t size, const char *expected)
{
    unsigned markers = 0;
    if (size < 0 || (size && output[size - 1] != '\0')) {
        return false;
    }
    for (const char *entry = output; entry < output + size; entry += strlen(entry) + 1) {
        size_t key_size = strcspn(entry, "\n");
        if (!strncmp(entry, "include.", 8) || !strncmp(entry, "includeif.", 10) ||
            !strncmp(entry, "extensions.", 11)) {
            return false;
        }
        if (key_size == sizeof(MARKER_KEY) - 1 && !strncmp(entry, MARKER_KEY, key_size)) {
            if (++markers != 1 || !expected || entry[key_size] != '\n' || strcmp(entry + key_size + 1, expected)) {
                return false;
            }
        }
    }
    return markers == (expected != NULL);
}

#define UUID "([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})"

static size_t marker_suffix(const char *marker, char *suffix, size_t capacity)
{
    regex_t canonical;
    if (!marker || strlen(marker) > 320 || regcomp(&canonical,
        "^\\{\"version\":1,\"workspace_id\":\"" UUID "\",\"repository_id\":\"" UUID
        "\",\"host_id\":\"" UUID "\",\"checkout_id\":\"" UUID "\",\"link_generation\":1,\"operation_id\":\""
        UUID "\"\\}$", REG_EXTENDED)) {
        return 0;
    }
    bool valid = regexec(&canonical, marker, 0, NULL, 0) == 0 &&
        !strstr(marker, "00000000-0000-0000-0000-000000000000");
    regfree(&canonical);
    if (!valid) {
        return 0;
    }
    size_t size = (size_t)snprintf(suffix, capacity, "\n[fightagentos]\n\tcheckoutlink = \"");
    if (size >= capacity || 2 * strlen(marker) + 2 > capacity - size) {
        return 0;
    }
    for (const char *p = marker; *p; ++p) {
        if (*p == '"') {
            suffix[size++] = '\\';
        }
        suffix[size++] = *p;
    }
    suffix[size++] = '"';
    suffix[size++] = '\n';
    return size;
}

static bool write_all(int fd, const char *bytes, size_t size)
{
    while (size) {
        ssize_t written = write(fd, bytes, size);
        if (written < 0 && errno == EINTR) {
            continue;
        }
        if (written <= 0) {
            return false;
        }
        size -= (size_t)written;
        bytes += written;
    }
    return true;
}

static bool sync_config(int dir, int config)
{
    return fsync(config) == 0 && fsync(dir) == 0 && fcntl(config, F_FULLFSYNC) == 0;
}

static bool unchanged(int dir, int config, const struct stat *before, const char *bytes, ssize_t size)
{
    struct stat current;
    char actual[CONFIG_LIMIT + 1];
    return named(dir, "config", config) && plain_file(config, &current) && before->st_mode == current.st_mode &&
        before->st_gid == current.st_gid && read_config(config, actual) == size &&
        !memcmp(actual, bytes, (size_t)size);
}

static bool native_target(const struct fight_marker_target *target)
{
    return geteuid() != 0 && geteuid() == getuid() && getegid() == getgid() && target &&
        target->root && target->root[0] == '/' && target->common_relative;
}

bool fight_observe_marker_preimage(struct fight_marker_target *target)
{
    if (!native_target(target)) {
        return false;
    }
    struct fight_marker_target observed = *target;
    int root = -1;
    int dir = open_common(&observed, &root, &observed.common_id);
    if (dir < 0) {
        return false;
    }
    int config = openat(dir, "config", FILE_FLAGS | O_RDONLY);
    char bytes[CONFIG_LIMIT + 1], decoded[DECODED_LIMIT], attribute[128];
    struct stat st;
    ssize_t size, attribute_size;
    bool ok = config >= 0 && plain_file(config, &st) &&
        (size = read_config(config, bytes)) >= 0 &&
        (attribute_size = provenance(config, attribute, sizeof(attribute))) >= 0 &&
        exact_keys(decoded, decode(config, decoded), NULL) && observe_worktree_admin(dir, observed.worktree_admin_sha256) &&
        unchanged(dir, config, &st, bytes, size);
    if (ok) {
        observed.config_before = identity(st);
        observed.config_mode = st.st_mode & 0777;
        observed.config_group = st.st_gid;
        CC_SHA256(bytes, (CC_LONG)size, observed.config_sha256);
        CC_SHA256(attribute, (CC_LONG)attribute_size, observed.provenance_sha256);
        int reopened = open_common(&observed, NULL, NULL);
        ok = reopened >= 0 && observed_provenance(config, &observed) && named(dir, "config", config) &&
            same_worktree_admin(reopened, &observed);
        if (reopened >= 0) {
            close(reopened);
        }
    }
    if (config >= 0) {
        close(config);
    }
    close(dir);
    close(root);
    if (ok) {
        *target = observed;
    }
    return ok;
}

static bool canonical_directory(int fd, const char *path, struct stat *st, struct statfs *fs)
{
    char actual[PATH_MAX];
    return owned_directory(fd, st, fs) && fcntl(fd, F_GETPATH, actual) == 0 && !strcmp(path, actual);
}

/* Match HostRoots' existing Darwin grant representation; the precise birth components are still
 * retained in private native evidence so rounding does not weaken comparison between observations. */
static uint64_t grant_birth(struct timespec stamp)
{
    char decimal[48];
    snprintf(decimal, sizeof(decimal), "%lld.%09ld", (long long)stamp.tv_sec, stamp.tv_nsec);
    return (uint64_t)(strtod(decimal, NULL) * 1e9);
}

static void hex_digest(const unsigned char *digest, char output[65])
{
    for (size_t i = 0; i < CC_SHA256_DIGEST_LENGTH; ++i) {
        snprintf(output + 2 * i, 3, "%02x", (unsigned)digest[i]);
    }
}

static bool primary_config(const char *output, ssize_t size, char *source_bytes, unsigned capacity, unsigned *used)
{
    bool nonbare = false, format_zero = false;
    unsigned remotes = 0;
    if (!exact_keys(output, size, NULL)) {
        return false;
    }
    for (const char *entry = output; entry < output + size; entry += strlen(entry) + 1) {
        size_t key = strcspn(entry, "\n");
        if (key == sizeof("core.bare") - 1 && !strncmp(entry, "core.bare", key)) {
            if (nonbare || strcmp(entry, "core.bare\nfalse")) {
                return false;
            }
            nonbare = true;
        } else if (key == sizeof("core.repositoryformatversion") - 1 &&
                !strncmp(entry, "core.repositoryformatversion", key)) {
            if (format_zero || strcmp(entry, "core.repositoryformatversion\n0")) {
                return false;
            }
            format_zero = true;
        } else if (key == sizeof("core.worktree") - 1 && !strncmp(entry, "core.worktree", key)) {
            return false;
        }
        if (key <= sizeof("remote.") - 1 || strncmp(entry, "remote.", sizeof("remote.") - 1)) {
            continue;
        }
        const char *name = entry + sizeof("remote.") - 1;
        const char *property = entry + key;
        while (property > name && *property != '.') {
            --property;
        }
        size_t kind = (size_t)(entry + key - property);
        if (!((kind == 4 && !strncmp(property, ".url", kind)) ||
                (kind == 8 && !strncmp(property, ".pushurl", kind)))) {
            continue;
        }
        size_t name_size = (size_t)(property - name);
        size_t value_size = entry[key] == '\n' ? strlen(entry + key + 1) : 0;
        size_t required = name_size + kind + value_size + 2;
        if (++remotes > 32 || !name_size || name_size > 128 || !value_size ||
                required > capacity - *used) {
            return false;
        }
        char *destination = source_bytes + *used;
        memcpy(destination, name, name_size);
        destination[name_size] = '\0';
        destination += name_size + 1;
        memcpy(destination, property + 1, kind - 1);
        destination[kind - 1] = '\0';
        memcpy(destination + kind, entry + key + 1, value_size + 1);
        *used += (unsigned)required;
    }
    return nonbare && format_zero;
}

/* Refuse profile overrides and layouts we cannot qualify without following additional Git metadata. */
static bool primary_layout(int dir)
{
    int info = walk(dir, "objects/info");
    if (info < 0) {
        return false;
    }
    bool ok = missing(info, "alternates") && missing(info, "http-alternates") &&
        missing(dir, "worktrees") && missing(dir, "commondir") && missing(dir, "gitdir") &&
        missing(dir, "config.worktree");
    close(info);
    return ok;
}

static bool primary_head(int dir, struct admin_file *head, bool *detached)
{
    int fd = openat(dir, "HEAD", FILE_FLAGS | O_RDONLY);
    if (fd < 0) {
        return false;
    }
    struct stat st;
    char bytes[PATH_MAX];
    ssize_t size;
    static const char symbolic[] = "ref: refs/heads/";
    bool ok = plain_file(fd, &st) && (size = read_bounded(fd, bytes, sizeof(bytes))) > 1 &&
        bytes[size - 1] == '\n' && named(dir, "HEAD", fd);
    if (ok) {
        bytes[size - 1] = '\0';
        *detached = size == 41 && strspn(bytes, "0123456789abcdef") == 40;
        ok = *detached || ((size_t)size > sizeof(symbolic) && !strncmp(bytes, symbolic, sizeof(symbolic) - 1) &&
            strspn(bytes + sizeof(symbolic) - 1, "abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789/_.-")
                == (size_t)size - sizeof(symbolic));
        head->id = identity(st);
        bytes[size - 1] = '\n';
        CC_SHA256(bytes, (CC_LONG)size, head->digest);
    }
    close(fd);
    return ok;
}

bool fight_observe_primary_checkout(const char *root, const char *relative,
    struct fight_primary_observation *observation, char *remotes, unsigned capacity)
{
    struct fight_marker_target target = {.root = root, .common_relative = relative};
    char worktree[PATH_MAX], common[PATH_MAX];
    if (!native_target(&target) || !observation || !remotes ||
        snprintf(worktree, sizeof(worktree), "%s/%s", root, relative) >= (int)sizeof(worktree) ||
        snprintf(common, sizeof(common), "%s/.git", worktree) >= (int)sizeof(common)) {
        return false;
    }
    int volume = open("/", DIR_FLAGS);
    int approved = volume >= 0 ? walk(volume, root + 1) : -1;
    int selected = approved >= 0 ? walk(approved, relative) : -1;
    int dir = selected >= 0 ? openat(selected, ".git", DIR_FLAGS) : -1;
    int config = dir >= 0 ? openat(dir, "config", FILE_FLAGS | O_RDONLY) : -1;
    struct stat grant, tree, admin, before;
    struct statfs volume_info, tree_fs, admin_fs;
    char bytes[CONFIG_LIMIT + 1], decoded[DECODED_LIMIT], attribute[128];
    ssize_t size, attribute_size;
    struct admin_file head = {0}, head_again = {0};
    bool ignored;
    struct fight_primary_observation observed = {0};
    bool ok = config >= 0 && canonical_directory(approved, root, &grant, &volume_info) &&
        canonical_directory(selected, worktree, &tree, &tree_fs) &&
        canonical_directory(dir, common, &admin, &admin_fs) &&
        !memcmp(&volume_info.f_fsid, &tree_fs.f_fsid, sizeof(volume_info.f_fsid)) &&
        !memcmp(&volume_info.f_fsid, &admin_fs.f_fsid, sizeof(volume_info.f_fsid)) &&
        grant.st_birthtimespec.tv_sec > 0 && primary_layout(dir) && primary_head(dir, &head, &observed.detached) &&
        plain_file(config, &before) && (size = read_config(config, bytes)) >= 0 &&
        (attribute_size = provenance(config, attribute, sizeof(attribute))) >= 0 &&
        primary_config(decoded, decode(config, decoded), remotes, capacity, &observed.remote_bytes) &&
        unchanged(dir, config, &before, bytes, size) &&
        primary_layout(dir) && primary_head(dir, &head_again, &ignored) && !memcmp(&head, &head_again, sizeof(head));
    if (ok) {
        int root_again = walk(volume, root + 1);
        int reopened = root_again >= 0 ? walk(root_again, relative) : -1;
        struct stat current;
        ok = reopened >= 0 && canonical_directory(root_again, root, &current, &volume_info) &&
            has_id(current, identity(grant)) && current.st_birthtimespec.tv_sec == grant.st_birthtimespec.tv_sec &&
            current.st_birthtimespec.tv_nsec == grant.st_birthtimespec.tv_nsec &&
            canonical_directory(reopened, worktree, &current, &tree_fs) && has_id(current, identity(tree)) &&
            named(reopened, ".git", dir);
        if (reopened >= 0) close(reopened);
        if (root_again >= 0) close(root_again);
    }
    if (ok) {
        unsigned char digest[CC_SHA256_DIGEST_LENGTH];
        uint64_t filesystem[] = {(uint64_t)grant.st_dev, grant.st_ino, (uint64_t)grant.st_birthtimespec.tv_sec,
            (uint64_t)grant.st_birthtimespec.tv_nsec, grant.st_mode, grant.st_uid, grant.st_gid,
            tree.st_ino, (uint64_t)tree.st_birthtimespec.tv_sec, (uint64_t)tree.st_birthtimespec.tv_nsec,
            tree.st_mode, tree.st_uid, tree.st_gid,
            admin.st_ino, (uint64_t)admin.st_birthtimespec.tv_sec, (uint64_t)admin.st_birthtimespec.tv_nsec,
            admin.st_mode, admin.st_uid, admin.st_gid,
            before.st_ino, (uint64_t)before.st_birthtimespec.tv_sec, (uint64_t)before.st_birthtimespec.tv_nsec,
            before.st_mode, before.st_uid, before.st_gid};
        struct {
            uint64_t identity[sizeof(filesystem) / sizeof(*filesystem)];
            struct admin_file head;
            unsigned char provenance[CC_SHA256_DIGEST_LENGTH];
        } facts = {0};
        memcpy(facts.identity, filesystem, sizeof(filesystem));
        facts.head = head;
        CC_SHA256(attribute, (CC_LONG)attribute_size, facts.provenance);
        CC_SHA256(&facts, sizeof(facts), digest);
        hex_digest(digest, observed.objects);
        CC_SHA256(bytes, (CC_LONG)size, digest);
        hex_digest(digest, observed.preimage);
        observed.device = filesystem[0];
        observed.inode = filesystem[1];
        observed.birth = grant_birth(grant.st_birthtimespec);
        *observation = observed;
    }
    if (config >= 0) close(config);
    if (dir >= 0) close(dir);
    if (selected >= 0) close(selected);
    if (approved >= 0) close(approved);
    if (volume >= 0) close(volume);
    return ok;
}

enum fight_marker_result fight_publish_marker(const struct fight_marker_target *target,
    bool (*admit)(void *session),
    bool (*finalize)(void *session, struct fight_file_id config_after), void *session)
{
    char suffix[704];
    if (!native_target(target) || !admit || !finalize) {
        return FIGHT_MARKER_HELD;
    }
    size_t extra = marker_suffix(target->marker, suffix, sizeof(suffix));
    int root = -1;
    int dir = extra ? open_common(target, &root, NULL) : -1;
    if (dir < 0) {
        return FIGHT_MARKER_HELD;
    }
    enum fight_marker_result result = FIGHT_MARKER_HELD;
    int host = openat(dir, HOST_LOCK, FILE_FLAGS | O_RDWR | O_CREAT, 0600);
    int lock = -1, config = -1, readback = -1;
    bool published = false;
    struct stat before, st;
    if (host < 0 || !plain_file(host, &st) || (st.st_mode & 0777) != 0600 || st.st_size != 0) {
        goto done;
    }
    if (flock(host, LOCK_EX | LOCK_NB)) {
        result = errno == EWOULDBLOCK ? FIGHT_MARKER_BUSY : FIGHT_MARKER_HELD;
        goto done;
    }
    if (!current_location(target, dir, host) || !same_worktree_admin(dir, target) ||
        !admit(session) || !current_location(target, dir, host) || !same_worktree_admin(dir, target)) {
        goto done;
    }
    lock = openat(dir, GIT_LOCK, FILE_FLAGS | O_RDWR | O_CREAT | O_EXCL, 0600);
    if (lock < 0) {
        result = errno == EEXIST ? FIGHT_MARKER_BUSY : FIGHT_MARKER_HELD;
        goto done;
    }
    config = openat(dir, "config", FILE_FLAGS | O_RDONLY);
    if (config < 0 || !plain_file(config, &before) || (before.st_mode & 0777) != target->config_mode ||
        before.st_gid != target->config_group || !observed_provenance(config, target)) {
        goto done;
    }
    char bytes[CONFIG_LIMIT + 1], prior[DECODED_LIMIT], decoded[DECODED_LIMIT];
    ssize_t size = read_config(config, bytes);
    if (size < 0) {
        goto done;
    }
    bool retry = (size_t)size >= extra && !memcmp(bytes + (size_t)size - extra, suffix, extra);
    unsigned char digest[CC_SHA256_DIGEST_LENGTH];
    CC_SHA256(bytes, (CC_LONG)((size_t)size - (retry ? extra : 0)), digest);
    bool original_inode = has_id(before, target->config_before);
    if ((retry ? original_inode : !original_inode) || memcmp(digest, target->config_sha256, sizeof(digest))) {
        goto done;
    }
    ssize_t prior_size = decode(config, prior);
    if (!exact_keys(prior, prior_size, retry ? target->marker : NULL)) {
        goto done;
    }
    int expected = config;
    if (!retry) {
        if ((size_t)size + extra > CONFIG_LIMIT ||
            !write_all(lock, bytes, (size_t)size) || !write_all(lock, suffix, extra) ||
            fchown(lock, (uid_t)-1, before.st_gid) || fchmod(lock, before.st_mode & 0777) ||
            !plain_file(lock, &st) || st.st_mode != before.st_mode || st.st_gid != before.st_gid) {
            goto done;
        }
        ssize_t decoded_size = decode(lock, decoded);
        if (decoded_size <= prior_size || memcmp(prior, decoded, (size_t)prior_size) ||
            !exact_keys(decoded + prior_size, decoded_size - prior_size, target->marker) ||
            (size_t)(decoded_size - prior_size) != sizeof(MARKER_KEY) + 1 + strlen(target->marker) ||
            fcntl(lock, F_FULLFSYNC) || !current_location(target, dir, host) || !same_worktree_admin(dir, target) ||
            !named(dir, GIT_LOCK, lock) || !unchanged(dir, config, &before, bytes, size) ||
            !observed_provenance(config, target) || !observed_provenance(lock, target) ||
            renameat(dir, GIT_LOCK, dir, "config")) {
            goto done;
        }
        published = true;
        expected = lock;
        memcpy(bytes + size, suffix, extra);
        size += (ssize_t)extra;
    }
    /* Do not infer rollback after replacement. Reopen the name and prove the new inode and exact bytes. */
    result = FIGHT_MARKER_PENDING;
    readback = openat(dir, "config", FILE_FLAGS | O_RDONLY);
    struct stat after;
    if (readback >= 0 && fstat(expected, &st) == 0 && fstat(readback, &after) == 0 &&
        has_id(after, identity(st)) && sync_config(dir, readback) && current_location(target, dir, host) &&
        same_worktree_admin(dir, target) && unchanged(dir, readback, &before, bytes, size) &&
        observed_provenance(readback, target) &&
        finalize(session, identity(after))) {
        result = FIGHT_MARKER_ACKNOWLEDGED;
    }

done:
    if (readback >= 0) {
        close(readback);
    }
    if (config >= 0) {
        close(config);
    }
    if (lock >= 0) {
        if (!published && named(dir, GIT_LOCK, lock)) {
            unlinkat(dir, GIT_LOCK, 0);
        }
        close(lock);
    }
    if (host >= 0) {
        close(host);
    }
    close(dir);
    close(root);
    return result;
}
