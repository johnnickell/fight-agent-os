# Framework preview request path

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
