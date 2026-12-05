# Private native checkout marker publisher

This component implements first-link Git publication on non-root macOS/APFS. It is **not installed or callable by the application**. There is no executable writer, PHP binding, or fallback. The application still uses `UnavailableCheckoutLinkWriter`. Do not expose the fixture check as a Console command.

The [ADR 0005 contract](../../docs/engineering/REPOSITORY_LINK_CONSISTENCY_PROPOSAL.md) owns the protocol. The read-only preimage function walks the exact approved native root and supplied common-directory locator, pins the directory and config handles, and decodes config without includes. It returns the observed identities, metadata and digest only for an acceptable absent-marker config. It also fingerprints the primary `HEAD` file, bounded linked-worktree registrations and their `HEAD`, `gitdir` and `commondir` files without opening backlink targets. It creates neither lock. This is not proof of the selected working tree, resolved refs, source matching, enrollment or human confirmation. Publication uses the retained preimage:

1. Walk the approved root and relative common directory using directory descriptors and no-follow opens. Require the supplied directory identities, one writable local APFS volume and the existing non-root owner. Keep both directory descriptors and the per-common-directory `fightagentos-checkoutlink.lock` open until the phase exchange returns.
2. Recheck the worktree-admin fingerprint before and after the admission callback. After the entry confirms current permission and pending intent under the Host lock, acquire Git's exclusive `config.lock`. Refuse a pre-existing lock without touching it. Verify raw config and metadata against the retained pre-publication evidence. Use the fixed Command Line Tools Git decoder with a clean environment and no repository discovery or includes. This first profile refuses includes, extensions, worktree-local config even if dormant, unexpected ownership/mode, ACLs, file flags, hardlinks and extended attributes other than unchanged system provenance.
3. Preserve the original file bytes and append exactly one owned key, then decode the staged bytes to verify the original keys and values have not changed. Recheck paths, file identity, bytes and the worktree-admin fingerprint before atomic descriptor-relative replacement. Reopen `config` and match the new inode, original bytes, exact suffix and worktree-admin fingerprint; sync the file and directory, requesting a device flush on macOS, before offering transaction B the new config identity. A retry accepts an exact expected suffix on a replacement inode only with the original prefix digest, metadata and approved directories. This does not defeat exact copying by a hostile owner.
4. Treat failure after replacement as pending. The phase owner must keep the Host lock until B acknowledges or the original request is known to have stopped; a disconnected Console child might still commit. Recover the retained operation rather than replaying a lost acknowledgement. Never remove an unknown lock, release a reservation, or adopt an unknown marker.

## Prepare a proposal on macOS

From the trusted installation checkout, build the read-only client with macOS Command Line Tools:

```sh
mkdir -p var/native-checkout-link
xcrun clang -std=c17 -D_DARWIN_C_SOURCE -Wall -Wextra -Werror \
  -c scripts/native-checkout-link/publisher.c -o var/native-checkout-link/publisher.o
xcrun swiftc -warnings-as-errors -import-objc-header scripts/native-checkout-link/publisher.h \
  scripts/native-checkout-link/observe.swift var/native-checkout-link/publisher.o \
  -o var/native-checkout-link/observe
```

Enroll the executor and approve the native root using the [Console runbook](../../docs/engineering/checkout-link/README.md#enroll-or-withdraw-the-executor).
Run `var/native-checkout-link/observe WORKSPACE_ID PROJECT_ID HOST_ID ROOT_LOCATOR GRANT_REVISION EXECUTOR_REVISION CANONICAL_ROOT RELATIVE_CHECKOUT`
from that same installation checkout. Use a protected stdin pipe from a trusted credential source: exactly one
newline-terminated JSON array `[access_token, base64_ed25519_seed]`. The seed is the private key's raw 32-byte
representation, not a PEM file or public key. Do not type secrets into the command line, save the frame or put
it in logs. The installer/runtime does not create or store this seed.

The client opens the selected root, checkout, `.git` and common config without following symlinks. It observes
owner and object identity, `HEAD` type, marker absence and safe network remotes without running Git in the
repository. It supports ordinary non-bare, version-zero Git only, under an owned APFS directory; registered
linked worktrees, alternates, `core.worktree` and other unqualified config shapes refuse. It signs the bounded
facts with the installed Console's challenge. It prints the original operation ID before submission, so a
lost preparation reply can be checked over HTTPS without preparing again. `prepared` means only that the
server retained a proposal. Use the separate [HTTPS confirmation](../../docs/engineering/checkout-link/README.md#submit-and-confirm-native-observations)
for the original human's explicit consent. Neither command accesses the writer or creates a link.

## Verify the native slice

Run `sh scripts/native-checkout-link/check.sh` with the existing macOS Command Line Tools on local APFS. It compiles with strict warnings and address/undefined-behavior sanitizers, then runs only in its own disposable Git repository, linked worktree and one copy. It checks primary observation and alias/layout refusal, that a same-byte config replacement changes native identity, that in-place `HEAD` and pointer edits during admission prevent publication, and that a copied marker refuses first-link observation. The check removes both repositories, the linked worktree and the temporary binary on exit. It uses an in-process fixture exchange, not Docker, a real credential, or a transaction B. The ordinary application build does not exercise this native component. The source intentionally does not compile for Linux; direct fixed ext4/XFS must be qualified separately. A durability syscall returning success is not evidence of a power-loss test.

## Before wiring the production Console exchange

Authenticate the native executor for the exact enrollment, grant revision and operation **before invoking this component**. In the synchronous `admit` and `finalize` phases, independently authenticate the original human and check current link permission and Project scope. The phase owner must match the retained Project/source/Worktree facts and the native pre-publication identities, digests and metadata. Mount evidence belongs to Dashboard availability, not this physical phase. Do not pass a human credential in argv, persist it, or treat the approved root, a process launch, Docker access or an attribution UUID as authentication. The callback boundary does not implement those checks. The remaining physical integration must re-observe the original pinned facts under the Host lock, commit A for the exact confirmed operation and provide a loss protocol that keeps exclusion through a possibly still-running B.
