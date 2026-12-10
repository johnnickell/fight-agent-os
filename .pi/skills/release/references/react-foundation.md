# React Foundation release

Use `/skill:release react-foundation <version> [status|resume]` only in the repository that owns
`packages/react/package.json`: Fight Agent OS. Confirm the Git repository and exact selected checkout, the
manifest name `@fight-systems/react-foundation`, and the public registry and access in the
[package runbook](../../../../docs/engineering/shared-react/RELEASE.md). Never substitute a consumer, Composer
package, Git tag, or hosted release for the npm subject. The version alone grants no upload or publisher changes.

## Identify the current stage before acting

Use the [release acceptance protocol](acceptance.md) and the canonical base's ignored
`.runs/handoffs/release-<version>/` paths, not the disposable checkout. Check packet and ledger identity
against the selected package, normalized version, registry and source revision. A packet for a different
package or registry is not a match; do not overwrite it. Recompute the retained archive's SHA-256 and
npm SHA-512 integrity, and check its manifest and the retained pack report against the packet. Verify
current independent reports and their packet/report digests, not merely the last stage label.

Report the subject, archive/digest if available, what is accepted, the current stage and the next permitted
step: preparation needed, Review needed, QA needed, **ready for upload**, registry outcome unresolved,
registry verification needed, or complete. If bytes/evidence are missing, changed, stale or unreadable,
report exactly what is blocked. Do not fall back to an older approval or re-create an approved archive.
`status` performs only read-only checks: no fetch of Git refs, packing, writes, dispatch or publishing.
`resume` skips completed stages. It does not replace a missing or changed archive; recover the identical
bytes or have the release owner explicitly select a new candidate and obtain fresh affected acceptance.

## Prepare and assess the archive

If no candidate has been selected, prepare the requested version and changelog on the authorized source,
then run `./bin/client package-build` and `./bin/client pack-check` as the package runbook directs. Copy the
exact tarball and unmodified pack report into a unique run directory before later checks can overwrite the
outputs. Freeze `candidate.md` with source identity, preparation base, package/version, public registry/access,
archive and pack report paths, archive SHA-256 and npm integrity, and inspection of the packed manifest and
files. Record the pack report digest too. Use the ledger for subsequent stage observations. An existing Work
handoff may supply retained bytes and preparation evidence; verify them before adopting the packet and do not
pack again merely to produce a release-owned copy.

If dispatch is unavailable, give exact standalone commands in the selected checkout using the actual version:
`/skill:review release react-foundation <version>` then `/skill:qa release react-foundation <version>` after
acceptance. Only their independent owners publish `review.md` and `qa.md`. Review matches the name, version,
registry, digest, manifest, member list and release scope to the frozen packet, and checks that publication
constraints match the runbook. QA installs the exact retained tarball in the authorized disposable Agent OS
consumer, checks the lockfile's resolved archive and integrity and builds the host through the public exports.
A workspace link or the pack check's extracted sample consumer is not the Agent OS install. Keep temporary
consumer inputs and install evidence separate from release source, restore the ordinary checkout/install and
record the host checkout, runtime, artifact and actual results.

For the 0.2.0 exercise, [TASK-00688](../../../../planning/tasks/00688-TASK.md) supplies the activation contract. Use the
installed artifact in Agent OS with synthetic inputs. Intercept the sent request so no activation credential
reaches PHP. Lose the response, verify the uncertainty and sign-in path, that the invitation/password form
is cleared and retired, and that Enter does not cause another POST. Also check confirmed success, correctable
rejection and failed preparation as distinct outcomes. Do not infer backend mutation or real session from
interception. Record limitations and never capture secrets. The reports must assess the same packet and bytes.

## Stop at the upload decision or verify authorized publication

After both current independent reports accept the retained bytes, report **ready for upload**, including
package, version, public registry, archive path, SHA-256 and evidence paths. For the 0.2.0 exercise, in a fresh
native session run `/skill:release react-foundation 0.2.0 status` and then
`/skill:release react-foundation 0.2.0 resume` before upload. Both must identify the same archive and acceptance
at this stop. Record the actual session and observations, not an instruction walkthrough. Neither command
authorizes upload.

For separate publication, require explicit upload approval for the exact package, version, registry and
SHA-256. Recheck bytes, approval, publisher identity and live version state before the authorized publisher
uploads only that retained archive under the package runbook. Unknown registry state is not absence. After
success or uncertainty, inspect the registry before considering any retry. Retrieve the registry archive and
verify it against the approved bytes and file list; a conflict cannot be overwritten or treated as success.
Install and qualify the exact registry version in Agent OS as specified in the package runbook. Only then
report release completion. Publisher setup, tags and downstream upgrades are not implicit effects.

Give a concrete next prerequisite and `Next: /skill:release react-foundation <version> resume` with the
actual version at the release handoff. Keep local qualification, independent acceptance, upload approval
and registry verification separate.
