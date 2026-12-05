# Release the shared React package

The first destination is `@fight-systems/react-foundation@0.1.0` on `https://registry.npmjs.org/`, with public access. This is separate from Agent OS and Composer releases. [Consumer setup and scope](../../../packages/react/README.md) and the [changelog](../../../packages/react/CHANGELOG.md) ship in the archive.

## Prepare exact bytes without uploading

From the selected Agent OS checkout, prepare the locked tools with `./bin/client setup` if needed. Run `./bin/client package-build` then `./bin/client pack-check` for a focused candidate, or use the same pack check in the normal selected frontend gate. It compiles a consumer against the extracted JavaScript, TypeScript declarations, and CSS, not the workspace link. Retain the resulting `fight-systems-react-foundation-<version>.tgz` and `fight-react-pack.json` from `.runs/build/reports/client/` before another build replaces them. Review the manifest, exact archive members, npm SHA-512 integrity and SHA-256 of the archive. Limit the contents to the intended distribution, license, and consumer docs; never include configuration, credentials, or private API specs.

Record the source commit, package name/version, registry/access, archive digest, and the two consumer results. A changed digest, export, dependency or other meaningful metadata needs an explicit comparison and recheck of affected claims before approval. `@fight/react` was an unpublished working name, not a previous registry release.

## Publisher and first upload

The intended ongoing publisher is this repository's GitHub Actions using [npm Trusted Publishing](https://docs.npmjs.com/trusted-publishers/), which uses a short-lived OpenID Connect identity instead of a stored npm token. Before any release, the npm organization owner must verify namespace/package access and whether the first publish can use a trusted publisher. A public `404` does not establish name control or publish permissions. If npm requires an existing package to configure trust, the authorized organization owner must bootstrap with the **same approved tarball** under their own account and npm's required authentication. Never put credentials in the repository, commands, logs, or handoff.

For ongoing releases, configure npm for the exact GitHub owner, repository, workflow filename and, if used, protected environment; match that identity in the release job. Use a GitHub-hosted runner with supported Node/npm for Trusted Publishing (npm 11.5.1+ and Node 22.14.0+ at the time of preparation), and `id-token: write` on the publish job, not on general CI. Use manual dispatch from a trusted ref with appropriate human approval, never automatic publication on pushes, tags, or pull requests. Verify the actual settings, publisher access and candidate before any upload. The preparation does not configure or invoke a publishing workflow.

## After separate upload approval

The release owner publishes only the approved `.tgz`, not a working directory, after confirming the name/version is not already recorded. After a publish or an uncertain result, use read-only `npm view @fight-systems/react-foundation@0.1.0 dist --json --registry=https://registry.npmjs.org/` and retrieve it with `npm pack @fight-systems/react-foundation@0.1.0 --ignore-scripts --registry=https://registry.npmjs.org/` in an empty directory. Compare name/version, registry integrity, archive SHA-256 and the packaged files against the approved artifact. If unavailable or inconsistent, the owner resolves the registry outcome; do not replay an uncertain upload or overwrite a version. If a version exists with different bytes, stop and resolve with the owner rather than treating it as the approved release.

Install the exact registry version in authorized Agent OS and Symfony consumer checkouts. Compare the lockfile identity and build through the public exports, then exercise affected real browser/API behavior. Keep these results separate from local archive qualification. Do not report release completion before retrieval and the consumer checks.

## Later versions

Choose versions independently of the hosts and Composer. Use a patch for compatible fixes, a minor for compatible features and for clearly documented breaking changes while the API remains pre-1.0, and a major for breaking changes after 1.0. List affected imports, CSS tokens or wire/API changes, supported versions, and migration steps in the changelog. Consumers choose the upgrade and verify it in their own project; no automatic rollout. Use a new version for a correction after publication.
