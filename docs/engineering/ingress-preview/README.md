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
request path twice in the same Compose project. The supplier matches the named hostname to the zone owner's
existing binding and the dedicated `fight-https-preview-app` service. The two gateways have different sockets,
and each relay connects to its own inspected backend. The diagram shows one request path, not registry assignment
or the two-pair startup order.

![HTTPS passes through shared ingress and the TLS gateway; only the private relay connects to the backend](preview-flow.png)

[Editable diagram](preview-flow.py). The diagram shows the implementation at
`7d01545c1bca3f1fe258e650b36f6a0e78448aa6`, not startup or certificate provisioning. The front-door supplier
is compressed into step 1. Local curl and Docker inspections exercised this path with OrbStack Docker 29.8.2,
Compose 5.5.0 and Nginx 1.30.7; other suppliers and frameworks were not qualified here.

| Step | Source | What it does |
|---|---|---|
| 1–2 | [Shared ingress runbook](../LOCAL_INGRESS.md#start-applications-not-infrastructure), [`Ingress`](../../../scripts/Runtime/Ingress.php) | Routes the exact hostname and verifies TLS to the selected gateway. |
| 3 | [`IngressPreview::up()`](../../../scripts/Runtime/IngressPreview.php), `nginx.conf` and `compose.json` templates | Checks TLS server name and HTTP Host. The only HTTP upstream is a checkout-local Unix socket, mounted read-only in the shared gateway. |
| 4 | Same method, `relay.conf` and `compose.json` templates | The relay joins only the validated Compose bridge and resolves the selected container's Docker ID alias. Unresolved names have no working external resolver, and there is no alternate upstream. |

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
