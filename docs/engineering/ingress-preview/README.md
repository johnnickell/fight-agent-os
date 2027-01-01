# Framework HTTPS preview

## Require the enrolled binding

When starter startup uses the JSON from `./bin/local-domain ensure` to configure an enrolled origin,
pass that same result's `id` and `host` to preview. Use the same Fight supplier, canonical project root
and checkout for both commands (`--project-root` for `ensure`, `--consumer-root` for `preview`). For
example, with `binding_id` and `binding_host` read from that non-null JSON result:

```sh
./bin/ingress preview --consumer-root "$project_root" --worktree "$checkout" \
  --expect-binding "$binding_id:$binding_host"
```

For the primary checkout, omit `--worktree` from both commands. Pass the exact `UUID:HOST`, without a
scheme, port or normalization. Preview checks both fields against the current binding for the selected
native checkout. The expectation cannot claim a hostname. A match uses the registered `https://HOST`
and prints a ready URL only after the normal HTTPS probe succeeds.

If the current binding is missing or its `UUID:HOST` does not match the supplied value, preview exits
nonzero with `Enrolled preview binding mismatch` on stderr. Invalid arguments or errors resolving the
checkout or registry also stop preview. Preview does not write configuration, change the gateway, print a
ready URL or fall back to `.localhost` on those errors. Stop startup, resolve the intended binding again with `local-domain ensure`,
and reconcile the app's origin before retrying with the fresh result. Do not automatically retry with a new
origin or without the expectation. When deliberately previewing an unbound linked checkout, omit
`--expect-binding` to keep the existing `<project>.localhost` path. A null `ensure` result is not an enrolled binding.

## Request path

[Same-checkout named apps](../LOCAL_DOMAINS.md#assign-a-named-app-in-the-zone-owners-checkout) use this
request path twice in the same Compose project. One existing checkout binding supplies both names. Each gateway
uses a different socket, and each relay connects to its own inspected backend. There is no alternate upstream.

![Shared ingress sends the website and named-app hostnames through separate gateways, sockets, and relays](preview-flow.png)

[Editable diagram](preview-flow.py). This is the request path at `f007932f856efdce0ae270f3089e6b23cb4cca56`.
Step 1 compresses the front door. The view omits assignment, preview startup order, and certificate provisioning.
[TASK-00775](../../../planning/tasks/archive/00775-TASK.md) records the disposable HTTPS checks; the diagram does not qualify a live rollout.

| Step | Source | What it does |
|---|---|---|
| 1 | [Shared ingress runbook](../LOCAL_INGRESS.md#start-applications-not-infrastructure) | The client reaches the shared ingress through the configured front door. |
| 2 | [`DomainBinding::current()`](../../../scripts/Runtime/DomainBinding.php), [`routes.tmpl`](../../../etc/docker/ingress/routes.tmpl) | The renderer matches the exact hostname, checkout binding, project and permitted gateway service, then verifies TLS to that gateway. The named app requires `fight-https-preview-app`. |
| 3 | [`IngressPreview::up()` and `deploy()`](../../../scripts/Runtime/IngressPreview.php), `nginx.conf` and `compose.json` templates | Each gateway checks TLS server name and HTTP Host and forwards HTTP through its own checkout-local Unix socket. |
| 4 | [`IngressPreview::deploy()`](../../../scripts/Runtime/IngressPreview.php), `relay.conf` and `compose.json` templates | Only the relay joins the validated Compose bridge. It resolves its own inspected backend by Docker ID alias, with no alternate upstream. |

Before writing preview files, [`IngressPreview::up()`](../../../scripts/Runtime/IngressPreview.php) rejects
reserved service keys (including inactive profiles) and any `fight-ingress` key visible in the base Compose
model. Compose can omit unused networks from that model. Before recreating either proxy, the generator
checks that the merged shared network has no inherited settings: it must be exactly the external
`fight-local-ingress` network. The gateway must join only that network and the relay only the selected
checkout's private bridge. This check does not change the request path pictured above.

The Docker operator, the verified checkout's private bridge and its members remain trusted. The ID alias is not
an authentication mechanism within that bridge. This isolates the preview from names advertised by other
projects on shared ingress, not from someone with Docker administration or access to the private bridge.
The relay resolves a fresh address after a brief cache interval. A stop/start keeps the container ID;
recreating the backend creates a new ID and requires rerunning `./bin/ingress preview` for that checkout.
