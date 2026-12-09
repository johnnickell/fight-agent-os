# Local Mailpit gateway contract

[Operator runbook](../LOCAL_INGRESS.md#mailpit-inboxes) · [Binding preview and removal](../LOCAL_DOMAINS.md#opt-in-to-a-mailpit-inbox)

For a Compose consumer that offers a Mailpit inbox:

1. Use the canonical primary checkout and its real Compose project name in `etc/local-tooling.json` (`project`).
   Read the current binding through `bin/local-domain ensure --project-root /absolute/canonical/app` from the
   supplier. For a TASK, also pass `--worktree /absolute/checkout --task TASK-NNNNN`. Expect the app `host`,
   checkout `id` and a `mailpit` value equal to the checkout's native Compose project when enabled. Worktree
   projects use `fight-wt-` plus the first twelve hex characters of SHA-256 over the canonical project root,
   a NUL byte and the exact checkout path. An absent or false setting cannot authorize a route.
2. Only during explicit inbox startup, set `FIGHT_MAILPIT_CHECKOUT` to that binding ID on the project's `https`
   service. Preserve the ordinary shared-ingress metadata: `FIGHT_LOCAL_INGRESS=1`, `VIRTUAL_HOST` equal to the
   **app** host, `VIRTUAL_PROTO=https`, and `VIRTUAL_PORT=8443`. Compose's project and working-directory labels
   must identify the exact selected project and checkout. Do not add a second gateway or set `VIRTUAL_HOST` to the
   mail name. Ordinary startup must omit the offer and the inbox server.
3. The supplier can route to another project's gateway if it meets this contract; it does not configure or
   qualify that gateway. For Nginx, size the server-name hash in the **consumer's** `http` context for exact
   DNS names up to 253 bytes. [Agent OS sets `server_names_hash_bucket_size 512`](../../../etc/docker/https/default.conf)
   in its gateway; the supplier's own setting has no effect there. Run the consumer's `nginx -t` with both
   app and inbox names rendered before offering the inbox.
4. Use [the gateway server template](../../../etc/docker/https/mailpit.conf.tmpl) and the
   [closed proxy header list](../../../etc/docker/ingress/proxy-headers.conf) (`proxy-headers.inc` in the gateway
   configuration directory). Set `@HOST@` to the hostname from `mailpit_url` in the exact checkout's binding
   plan, without `https://`. Use the printed name, not a name derived from `VIRTUAL_HOST`. The zone owner's
   primary inbox uses `mail.` before the app host. An assigned primary or any TASK inbox uses `mail-` before
   the full app host. For example, `jobs.local.nickell.example` has inbox URL `https://mail-jobs.local.nickell.example`.
   Share the existing project leaf/key with the app server. Keep `mailcatcher` on the checkout's private Compose network
   only, without any port mappings. The gateway joins both networks and uses only the fixed private
   `mailcatcher:8025` HTTP service; Mailpit's SMTP stays private at 1025. Do not use that alias for any other
   service or attach a Mailpit container to shared ingress.

The worktree uses the same verified gateway hop as the primary inbox, but the supplier selects a different
registry row. The primary path still looks up the canonical primary checkout's `.` binding.

![TASK worktree Mailpit authorization and request flow](mailpit-route.png)

[Editable Python](mailpit-route.py). Existing implementation at `1db5e44d4cd7da139476e77ef2bdc2a4833a9640`.
Dotted arrows show runtime operations traced from source; request arrows are numbered. DNS, certificate
preparation, primary admission, app routes and private SMTP are omitted. This is not runtime or acceptance evidence.

| Step or boundary | Implementation |
| --- | --- |
| Operator selects the exact checkout and choice | [`DomainCommand::plan/apply`](../../../scripts/Runtime/DomainCommand.php) binds the fresh plan to the checkout and registry. [`DomainBinding::desired/persist`](../../../scripts/Runtime/DomainBinding.php) stores the exact app host, checkout UUID, TASK and opted-in Compose project after checking the stopped-gateway requirement. |
| Gateway offers the inbox | [`Startup::up`](../../../scripts/Runtime/Startup.php) requires both the explicit startup flag and the saved choice for the same Compose project. [`Ingress::prepare`](../../../scripts/Runtime/Ingress.php) sets `FIGHT_MAILPIT_CHECKOUT` on the `https` service and adds the exact inbox server. The offer alone cannot authorize a route. |
| Supplier admits one exact worktree | The worktree branch of [`routes.tmpl`](../../../etc/docker/ingress/routes.tmpl) requires one running gateway claim for the app host and resolves the exact enrolled checkout, including in a shared zone. It requires a unique matching `worktrees/<git-admin-dir>` row by app host and checkout UUID, and checks the TASK-derived app hostname. The saved opt-in must equal the gateway's Compose project label; that label must also match the project derived from the canonical root and the gateway's checkout-path label. If admission fails, no inbox route is generated. |
| 1–2. Browser and verified gateway hop | [`routes.tmpl`](../../../etc/docker/ingress/routes.tmpl) requires the exact original inbox Host and TLS server name, then verifies TLS to that same name on the owning gateway using the existing CA. |
| 3. Private inbox only | [`mailpit.conf.tmpl`](../../../etc/docker/https/mailpit.conf.tmpl) checks Host, TLS server name and browser Origin; it sends HTTP only to that checkout's Mailpit. No app or peer fallback exists. |
