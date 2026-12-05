#ifndef FIGHT_CHECKOUT_LINK_PUBLISHER_H
#define FIGHT_CHECKOUT_LINK_PUBLISHER_H

#include <stdbool.h>
#include <stdint.h>

struct fight_file_id {
    uint64_t device;
    uint64_t inode;
};

/* Supplied by the trusted phase owner from the retained operation, never from argv or a client. */
struct fight_marker_target {
    const char *root;
    const char *common_relative;
    struct fight_file_id root_id, common_id, config_before;
    unsigned config_mode, config_group;
    unsigned char config_sha256[32], provenance_sha256[32], worktree_admin_sha256[32];
    const char *marker;
};

/* Reads the absent-marker preimage without creating a lock or changing Git. The trusted caller
 * supplies the approved root path/ID and contained common-directory locator; success fills the
 * common/config identities, config preimage and Git worktree-admin fingerprint. This does not
 * discover working trees, open backlink targets, or admit a grant. Raw config stays here. */
bool fight_observe_marker_preimage(struct fight_marker_target *target);

/* First supported client profile: a primary checkout with no registered linked worktrees.
 * The caller supplies a canonical approved root and a nonempty root-relative checkout path.
 * Source tuples are NUL-terminated name/kind/locator strings, never full config contents. */
struct fight_primary_observation {
    uint64_t device, inode, birth;
    char objects[65], preimage[65];
    bool detached;
    unsigned remote_bytes;
};

bool fight_observe_primary_checkout(const char *root, const char *relative,
    struct fight_primary_observation *observation, char *remotes, unsigned capacity);

enum fight_marker_result {
    FIGHT_MARKER_HELD,
    FIGHT_MARKER_BUSY,
    FIGHT_MARKER_PENDING,
    FIGHT_MARKER_ACKNOWLEDGED
};

/* No executable or application binding is provided. The owner must authenticate both parties,
 * prove the active native grant and current phase authority in admit, and keep finalize synchronous
 * until B is acknowledged or known quiescent. A lost transport is not proof of quiescence. */
enum fight_marker_result fight_publish_marker(const struct fight_marker_target *target,
    bool (*admit)(void *session),
    bool (*finalize)(void *session, struct fight_file_id config_after), void *session);

#endif
