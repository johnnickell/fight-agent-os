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
