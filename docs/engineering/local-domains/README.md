# Shared-zone enrollment and routing

![Shared-zone enrollment and routing](registration-flow.png)

[Editable Python](registration-flow.py) · [Owning feature](../LOCAL_DOMAINS.md)

The diagram traces the implementation at `f4f3285db4e998b78b49a5b1d615fc31697d5cf4`.
Dotted arrows are runtime operations, not static dependencies. Steps 1–2 change enrollment; steps 3–5 bind
and route a checkout separately. Both inputs to step 5 must agree. Use `git show <revision>:<path>` to retrieve
the exact source; the links below navigate the maintained files.

| Arrow | Supplier source | Inspected meaning |
| --- | --- | --- |
| 1 | [`bin/local-domain`](../../../bin/local-domain); [`LocalNetworkCommand.php`](../../../scripts/LocalNetworkCommand.php); [`DomainCommand::planApp`](../../../scripts/Runtime/DomainCommand.php) | The operator selects the exact enrolled owner and either an assignee repo or a reservation. Preview writes a plan, not an enrollment. |
| 2 | [`DomainCommand::apply`](../../../scripts/Runtime/DomainCommand.php); [`DomainBinding::withApp`](../../../scripts/Runtime/DomainBinding.php) | Apply rechecks the plan and preserves the owner and assignee identities in v2. It reserves or assigns a slug without binding a hostname or starting a service. |
| 3–4 | [`DomainCommand::plan` / `apply`](../../../scripts/Runtime/DomainCommand.php); [`DomainBinding::ensure` / `current` / `persist`](../../../scripts/Runtime/DomainBinding.php) | Bind the primary explicitly or select an actual TASK worktree. The saved repository identity must still match; only an assignee adds its app slug. |
| 5a | [`Ingress.php`](../../../scripts/Runtime/Ingress.php); [`routes.tmpl`](../../../etc/docker/ingress/routes.tmpl) | The supplier reads the registry to qualify the exact host, checkout and expected runtime. A reservation supplies no binding. |
| 5b | [`Startup.php`](../../../scripts/Runtime/Startup.php); [`IngressPreview::up`](../../../scripts/Runtime/IngressPreview.php); [`routes.tmpl`](../../../etc/docker/ingress/routes.tmpl) | The selected gateway offers its host and binding ID; Compose records its checkout path and project. The template matches those inputs before rendering a route. |

This view omits optional supplier discovery, ordinary startup without enrollment, legacy routing, Mailpit,
retirement, DNS, leaf preparation, trust and front-door passthrough. It traces source, not a deployment or a
trusted-browser result.

## Named browser tool routing

![Named browser tool authorization and HTTPS request flow](named-tool-routing.png)

[Editable Python](named-tool-routing.py) · [Owning gateway contract](../LOCAL_INGRESS.md#named-browser-tools)

Existing implementation at `01a977ca9c70b7170631b28751e8e3b25af713e7`. Steps 1–2 admit the exact name;
steps 3–5 serve a request only if that name has a route. Dotted arrows show operations and data flow.
Host is the HTTP authority; Server Name Indication (SNI) is the hostname sent in the TLS handshake.
Use `git show 01a977ca9c70b7170631b28751e8e3b25af713e7:<path>` for the exact revision; the links
below navigate the maintained files.

| Arrow | Source or contract | What the step does |
| --- | --- | --- |
| 1 | [`DomainCommand::plan`, `apply`, `withTools`](../../../scripts/Runtime/DomainCommand.php); [`DomainTool::declaration`, `host`, `inventory`](../../../scripts/Runtime/DomainTool.php); [`DomainBinding::persist`](../../../scripts/Runtime/DomainBinding.php) | Enablement requires a declaration in the selected checkout's `etc/local-tooling.json` and the exact approved plan. Apply rechecks Git identity, registry and declaration; it refuses collisions or a binding change under a running gateway. The saved choice is a label mapped to that checkout's Compose project, not an upstream address. |
| 2a–2b | [`routes.tmpl`](../../../etc/docker/ingress/routes.tmpl#L1-L103), registry and tool route blocks | The supplier requires a unique matching, running gateway on `fight-local-ingress`, a saved choice for its binding and Compose project, and the same label in `FIGHT_LOCAL_TOOLS`. It derives the exact tool hostname from the bound app name. Absent or conflicting inputs do not create a tool route. |
| 3 | [`routes.tmpl`](../../../etc/docker/ingress/routes.tmpl#L105-L139), `https`; [`nginx.conf`](../../../etc/docker/ingress/nginx.conf#L16-L19), default server | Nginx checks the raw Host and TLS SNI against the exact tool name and requires an origin-form request target. A missing route has no fallback; the TLS default rejects unknown names. |
| 4 | [`routes.tmpl`](../../../etc/docker/ingress/routes.tmpl#L117-L125), upstream TLS settings | The supplier connects to the matched gateway at its ingress IP on port 8443, sends the exact tool name as Host and SNI, and verifies the gateway certificate against the configured public CA and name. |
| 5 | [Named browser tool gateway contract](../LOCAL_INGRESS.md#named-browser-tools), step 3 | The cooperating project owns the exact-name server and fixed UI backend on its private network, with no host port for the tool. This hop is the gateway contract, not a generic proxy or built-in tool in Agent OS. |

This view traces the supplier source and the required cooperating-gateway contract. It omits DNS, trust
enrollment, front-door configuration, app and Mailpit routing, and the retirement procedure. It is not evidence
that the installed supplier or an ordinary workstation browser can reach the route.

## Worktree binding retirement

![Exact binding retirement and guarded cleanup](retirement-flow.png)

[Editable Python](retirement-flow.py) · [Commands and result contract](../LOCAL_DOMAINS.md#retire-a-worktree-binding)

Existing implementation at `e071423d6bd9cb11382c8c801e6a970d49340594`. The view covers one enrolled binding,
from its removal plan to the consumer's guarded cleanup. Use `git show e071423d6bd9cb11382c8c801e6a970d49340594:<path>`
for the exact source; the links below navigate the maintained files.

| Arrow | Source | What the step does |
| --- | --- | --- |
| 1a–1b | [`LocalNetworkCommand.php`](../../../scripts/LocalNetworkCommand.php); [`DomainCommand::plan` and `apply`](../../../scripts/Runtime/DomainCommand.php); [`DomainRetirement::proof`](../../../scripts/Runtime/DomainRetirement.php) | Preview emits exact proof to save before apply. Apply rechecks the plan, binding, registry and checkout. Preview does not commit a retirement. |
| 2 | [`DomainBinding::persist` and `write`](../../../scripts/Runtime/DomainBinding.php); [`DomainCommand::apply`](../../../scripts/Runtime/DomainCommand.php) | With the selected gateway stopped, the same registry rename removes the binding and stores the result. The plan is consumed after the rename. |
| 3a–3b | [`DomainRetirement::result`, `checkoutState` and `guard`](../../../scripts/Runtime/DomainRetirement.php); [`DomainBinding::locked`](../../../scripts/Runtime/DomainBinding.php) | Under the writer lock, verify the saved proof, check for supersession and check the exact native checkout phase. The Git common directory identity does not depend on a primary hostname assignment. A standalone query is only a snapshot. |
| 4 | [`DomainRetirement::guard`](../../../scripts/Runtime/DomainRetirement.php); [consumer cleanup contract](../LOCAL_DOMAINS.md#retire-a-worktree-binding) | The supplier runs the synchronous consumer command with the inherited lock descriptor; the consumer enforces its own guards and owns the effect. |

This source trace omits DNS, ingress rendering, certificates and independent consumer guard internals. It
shows the supplier contract, not automatic adoption by Agent OS or Yii. It does not establish power-loss
durability or protect against out-of-band registry edits, Git changes or older writers.
