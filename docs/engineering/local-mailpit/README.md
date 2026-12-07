# Primary Mailpit gateway contract

[Operator runbook](../LOCAL_INGRESS.md#primary-mailpit-inbox) · [Binding preview and removal](../LOCAL_DOMAINS.md#opt-in-to-the-primary-mailpit-inbox)

For a Compose consumer that offers a Mailpit inbox:

1. Use the canonical primary checkout and its real Compose project name in `etc/local-tooling.json` (`project`).
   Read the current binding through `bin/local-domain ensure --project-root /absolute/canonical/app` from the
   supplier. Expect `task: null`, the base `host`, the checkout `id` and a `mailpit` value equal to the
   project's Compose name when enabled. An absent or false setting cannot authorize a route.
2. Only during explicit inbox startup, set `FIGHT_MAILPIT_CHECKOUT` to that binding ID on the project's `https`
   service. Preserve the ordinary shared-ingress metadata: `FIGHT_LOCAL_INGRESS=1`, `VIRTUAL_HOST` equal to the
   **base** host, `VIRTUAL_PROTO=https`, and `VIRTUAL_PORT=8443`. Compose's project and working-directory labels
   must identify this exact primary project and root. Do not add a second gateway or set `VIRTUAL_HOST` to the
   mail name. Ordinary startup must omit the offer and the inbox server.
3. Use [the gateway server template](../../../etc/docker/https/mailpit.conf.tmpl) and the
   [closed proxy header list](../../../etc/docker/ingress/proxy-headers.conf) (`proxy-headers.inc` in the gateway
   configuration directory). Substitute `@HOST@` only with `mail.` plus the binding's base host. Share the
   existing project leaf/key with the app server. Keep `mailcatcher` on the checkout's private Compose network
   only, without any port mappings. The gateway joins both networks and uses only the fixed private
   `mailcatcher:8025` HTTP service; Mailpit's SMTP stays private at 1025. Do not use that alias for any other
   service or attach a Mailpit container to shared ingress.

![Primary Mailpit authorization and request flow](mailpit-route.png)

[Editable Python](mailpit-route.py). Existing implementation at `96d9895f35fea38e559777133dc0e4ed45583eb4`.
The dotted arrows show runtime operations inferred from source. Request arrows are numbered; DNS, certificate
preparation, application TLS routes and private SMTP are omitted. This trace is not runtime or acceptance evidence.

| Step or boundary | Implementation |
| --- | --- |
| Operator selects the exact checkout and choice | [`DomainCommand::plan/apply`](../../../scripts/Runtime/DomainCommand.php) and [`DomainBinding::persist`](../../../scripts/Runtime/DomainBinding.php) validate the plan, identity and stopped-gateway requirement before writing the existing registry. |
| Gateway offers the inbox; supplier checks authorization | [`Startup::up`](../../../scripts/Runtime/Startup.php) and [`Ingress::prepare`](../../../scripts/Runtime/Ingress.php) prepare the native primary offer. [`routes.tmpl`](../../../etc/docker/ingress/routes.tmpl) matches the running TLS gateway to the primary binding and rejects ambiguous claims. |
| 1–2. Browser and verified gateway hop | [`routes.tmpl`](../../../etc/docker/ingress/routes.tmpl) requires the exact original Host and TLS server name, then verifies TLS to the same name on the owning gateway. |
| 3. Private inbox only | [`mailpit.conf.tmpl`](../../../etc/docker/https/mailpit.conf.tmpl) checks Host, TLS server name and browser Origin; it sends HTTP only to that checkout's Mailpit. No app or peer fallback exists. |
