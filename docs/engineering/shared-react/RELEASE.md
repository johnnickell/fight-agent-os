# Release the shared React package

Publish `@fight-systems/react-foundation` to `https://registry.npmjs.org/` with public access. This is separate from Agent OS and Composer releases. Use `/skill:release react-foundation <version>` in Pi to coordinate [preparation and independent acceptance](../../../.pi/skills/release/references/react-foundation.md). [Consumer setup and scope](../../../packages/react/README.md) and the [changelog](../../../packages/react/CHANGELOG.md) ship in the archive.

## Prepare exact bytes without uploading

From the selected Agent OS checkout, prepare the locked tools with `./bin/client setup` if needed. Run `./bin/client package-build` then `./bin/client pack-check` for a focused candidate, or use the same pack check in the normal selected frontend gate. It compiles a consumer against the extracted JavaScript, TypeScript declarations, and CSS, not the workspace link.

Retain both `fight-systems-react-foundation-<version>.tgz` and `fight-react-pack.json` before another build replaces them:

- **Main checkout:** `.runs/build/reports/client/` in the main checkout.
- **Isolated worktree:** Run `./bin/runtime project-name` from the selected worktree. Use the printed name as `<project>` in `.runs/compose/<project>/build/reports/client/` under the canonical base (main) checkout, not under the worktree.

Review the manifest, exact archive members, npm SHA-512 integrity and SHA-256 of the archive. Limit the contents to the intended distribution, license, and consumer docs; never include configuration, credentials, or private API specs.

Install the exact tarball in an authorized Fight Agent OS checkout. Check the lockfile identity, build through the public exports and exercise affected browser/API behavior. Record the source commit, package name/version, registry/access, archive digest and Agent OS results for independent acceptance. Agent OS is the only required validation host for this release. TASK-00598's Symfony results apply to an earlier packed candidate; the operator will plan a separate `project-symfony` TASK to install the published version.

A changed digest, export, dependency or other meaningful metadata needs an explicit comparison and recheck of affected claims before approval. `@fight/react` was an unpublished working name, not a previous registry release.

## Publisher access

The intended ongoing publisher is this repository's GitHub Actions using [npm Trusted Publishing](https://docs.npmjs.com/trusted-publishers/), which uses a short-lived OpenID Connect identity instead of a stored npm token. The package is already on public npm, including exact version `0.2.0`. That does not establish who can upload another version or whether Trusted Publishing is configured. Before any upload, the npm organization owner must verify namespace and package access. A public `404` for a version does not establish publish permissions. For a first publish where npm requires an existing package to configure trust, the authorized organization owner bootstraps with the **same approved tarball** under their own account and npm's required authentication. Never put credentials in the repository, commands, logs, or handoff.

For ongoing releases, configure npm for the exact GitHub owner, repository, workflow filename and, if used, protected environment; match that identity in the release job. Use a GitHub-hosted runner with supported Node/npm for Trusted Publishing (npm 11.5.1+ and Node 22.14.0+ at the time of preparation), and `id-token: write` on the publish job, not on general CI. Use manual dispatch from a trusted ref with appropriate human approval, never automatic publication on pushes, tags, or pull requests. Verify the actual settings, publisher access and candidate before any upload. The preparation does not configure or invoke a publishing workflow.

## After separate upload approval

The release owner publishes only the approved `.tgz`, not a working directory, after confirming the name/version is not already recorded. After a publish or an uncertain result, use read-only `npm view "@fight-systems/react-foundation@$version" dist --json --registry=https://registry.npmjs.org/` and retrieve it with `npm pack "@fight-systems/react-foundation@$version" --ignore-scripts --registry=https://registry.npmjs.org/` in an empty directory. Set `version` to the approved exact version, not a range or dist-tag. For a read-only check of the published `0.2.0` release, use `version=0.2.0`. Compare name/version, registry integrity, archive SHA-256 and the packaged files against the approved artifact. If unavailable or inconsistent, the owner resolves the registry outcome; do not replay an uncertain upload or overwrite a version. If a version exists with different bytes, stop and resolve with the owner rather than treating it as the approved release.

Install the exact registry version in an authorized Fight Agent OS checkout. Compare the lockfile identity and build through the public exports, then exercise affected real browser/API behavior. Keep these results separate from local archive qualification. Do not report release completion before retrieval, content comparison and Agent OS checks. A Symfony install is not required for release completion.

## Later versions

Choose versions independently of the hosts and Composer. Use a patch for compatible fixes, a minor for compatible features and for clearly documented breaking changes while the API remains pre-1.0, and a major for breaking changes after 1.0. List affected imports, CSS tokens or wire/API changes, supported versions, and migration steps in the changelog. Consumers choose the upgrade and verify it in their own project; no automatic rollout. Use a new version for a correction after publication.
