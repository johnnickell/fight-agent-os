# Disposable enrolled HTTPS for Symfony and Laravel

Use this procedure under each starter's TASK-00040. It qualifies the existing enrolled website path, not a v3 migration, optional tool routes, private browser smoke, or the hosted PHP installer. Do not use a workstation registry, front door, CA, DNS enrollment, or shared checkout.

For Work or QA against changes to current ingress, use the [disposable ingress command](../PROJECT_ENVIRONMENTS.md#test-ingress-in-a-disposable-fixture). The manual preflight below is for the older starter wrappers and their pinned supplier.

## Preflight

- Use clean disposable copies of the starter at its exact candidate and Agent OS at a full, qualified Git revision with [lookup, pinned preview and retirement](../LOCAL_DOMAINS.md#look-up-one-existing-checkout-binding). Merged Agent OS `b0894b3549a7ffb12238ecb785b5943ace813843` supplies those interfaces, but not the native Linux owner fix. For a new non-root Linux pilot, use supplier revision `10ede6027cb8bc6f8816d93cf6d2260b0e846b46` from Agent OS PR #586 once available, or a verified descendant. Prepare its stock CLI separately (`sh scripts/runtime-php --version`, from the supplier). Record the exact supplier commit, front-door mode, registry version and UUID. Separately record the starter's PHP tooling pair, API and CLI/provider digests. Neither the PHP action pin nor its kit selects the ingress supplier.
- On native Linux, run setup, certificates, preview and lifecycle commands as the same ordinary user with access to the local Docker socket. The front door and route generator use that UID/GID to read the private state. Only the generator can mount the socket and inherit the operator's socket group. Do not run the preview with `sudo`, add container privileges or loosen the private modes. When explicitly refreshing an owned supplier, rerun `setup` with its existing mode and port, then `up --bind-ports`. Leave another supplier or an in-flight operation on its original revision and registry.
- Use a prequalified disposable environment with a local Unix Docker socket, its own loopback 80/443 listeners, private fixture name resolution and a fixture CA already trusted by its stock clients. Precheck the socket, exact listeners, and that no foreign Docker project/network owns `fight-local-ingress`. On a shared engine, a fresh Git copy or an unused high port does **not** isolate the fixed supplier network and project. Herd mode still needs a canonical 443 front door; external mode publishes no ports itself. If the private environment is missing, stop before starting ingress or an enrolled application. Do not rename reserved resources, patch the wrappers or change the host resolver or trust store. Symfony's stock readiness uses default trust, ignoring `CURL_CA_BUNDLE`, `SSL_CERT_FILE` and `SSL_CERT_DIR`; an explicit CA curl probe alone cannot qualify that wrapper.
- Point `FIGHT_INGRESS_SUPPLIER` at the absolute physical fixture supplier directory per invocation. Do not install a discovery pointer. Prepare capabilities with `"$supplier/bin/local-domain" --help` and `FIGHT_RUNTIME_PHP_PREPARED_ONLY=1 "$supplier/bin/ingress" --help`; require `lookup`, `retirement`, `with-retirement` and `--expect-binding` for the respective supplier checks. Missing capabilities hold only dependent operations. Restore the exact qualified supplier and its original registry for saved operations; do not substitute a status parser for lookup or infer retirement from absence.
- Use a new registry created by the commands below, with a separate ordinary project namespace; never use assignments or reservations. Verify version **1** before either starter reads it. Symfony's current TASK-00040 existing-binding adapter accepts v1/v2 ordinary enrollment, not v3 or assignments/reservations. Laravel's current stock generic path calls `ensure` and then unpinned `preview` through its existing adapter. The separate supplier command check below qualifies pinned preview, not a change in that adapter. Both v3 changes belong to their own TASK-00042.

The Linux correction was exercised with the independent front door and two synthetic backends on an isolated
arm64 endpoint. Exact trusted routes, selected withdrawal and restart, and live peer continuity passed.
This does not qualify Linux x86-64 or either starter's startup, application readiness or data policy.

## Bind, start and observe

Use `project` for the canonical disposable starter root and `selected` and `peer` for two exact Git-registered sibling worktrees with the real TASK-00040 record. Use a distinct private test zone per starter (for example, `local.symfony-pilot.example` and `local.laravel-pilot.example`). Resolve only the exact returned names to fixture loopback inside the already isolated environment; no public DNS or OS-wide enrollment. Set `CAROOT` only to the existing fixture CA directory and select a capable `FIGHT_INGRESS_OPENSSL` if necessary. The supplier's ordinary project leaf covers the base and one-level wildcard; verify each exact bound name against it. Do not substitute a workstation wildcard or key.

```sh
# In the dedicated supplier, after confirming it owns an empty fixture environment:
"$supplier/bin/local-domain" initialize
plan=$("$supplier/bin/local-domain" plan --namespace "$zone" --primary --project-root "$project")
printf '%s\n' "$plan"
```

Confirm the exact checkout and expected names, then apply that plan and read the registry identity:

```sh
"$supplier/bin/local-domain" apply "$(printf '%s\n' "$plan" | jq -er .plan)"
registry=$("$supplier/bin/local-domain" status | jq -er 'select(.version == 1) | .registry_id')
```

For each worktree, set `path` to its exact path, check that lookup returns `unbound`, and review the plan:

```sh
"$supplier/bin/local-domain" lookup --project-root "$project" --worktree "$path" --expect-registry "$registry"
plan=$("$supplier/bin/local-domain" plan --project-root "$project" --worktree "$path" --task TASK-00040)
printf '%s\n' "$plan"
```

If the plan matches, apply it and record the bound result before preparing the next worktree:

```sh
"$supplier/bin/local-domain" apply "$(printf '%s\n' "$plan" | jq -er .plan)"
"$supplier/bin/local-domain" lookup --project-root "$project" --worktree "$path" --expect-registry "$registry"
```

After both bindings are recorded, start only the isolated front door:

```sh
"$supplier/bin/ingress" setup --front-door independent
"$supplier/bin/ingress" certificate --certificate-action setup --consumer-root "$project"
"$supplier/bin/ingress" up --bind-ports
```

From the disposable project root, `FIGHT_INGRESS_SUPPLIER="$supplier" ./bin/up --worktree "$path" --task TASK-00040` selects each starter's stock enrolled startup. Keep its normal exact-pair recovery and approval checks. On Symfony, observe the owned HTTPS gateway plus the stock CSRF and checked-asset readiness. On Laravel, use the generic path without optional inbox/Horizon flags; observe Compose readiness, its website and the supplier preview gateway. For the separate supplier contract on Laravel's running generic backend, take `binding.id` and `binding.host` from the exact lookup and call:

```sh
"$supplier/bin/ingress" preview --consumer-root "$project" --worktree "$selected" --expect-binding "$id:$host"
curl --disable --noproxy '*' --cacert "$CAROOT/rootCA.pem" \
  --resolve "$host:443:127.0.0.1" --fail --show-error "https://$host/"
```

For each exact host, verify the response and a distinct checkout-owned fixture witness (for example, a synthetic app data record), not just a 200. Repeat the TLS request for the peer and sample its read-only Docker identity, health and data before and after scoped teardown. Verify an unknown single-level fixture name and a mismatched binding do not reach either app; distinguish a TLS handshake rejection from an HTTP denial. Use the normal project probes for application readiness, not a replacement gateway or synthetic supplier. Compare registry bytes and the peer binding for reads and refused effects. A mismatched UUID/host from the peer, unavailable capability, or foreign resource must refuse; never change ownership to make a fixture pass.

## Stop and retire

Use the starter's exact `./bin/down --worktree "$selected"`, preserving its ordinary data policy. Check route withdrawal while the peer is still healthy and its data and binding are unchanged. Save the complete removal proof before applying the exact `plan --remove --project-root "$project" --worktree "$selected"` result. Read `retirement` on the same supplier; keep the proof with the original operation. Only an owning synchronous guard can run `with-retirement` in the documented `registered` or `removed` phase. Where the stock TASK-00040 adapter does not consume that proof, report the supplier result and the separate consumer behavior; do not inject a proof wrapper or claim TASK-00042 coverage.

Stop the peer only after sampling isolation, then retire only its exact binding. The shared project leaf must stay while either worktree or the front door uses it. When every fixture consumer is down and the isolated supplier is unloaded, retire the fixture-owned leaf/store through the owning procedure. Preserve all unknown paths and any recovery state that is still required. Do not stop, reconfigure, or retire a shared supplier. A failed or interrupted command needs current exact-effect readback before another attempt.

A shared refusal (missing lookup, wrong registry, stale binding, or foreign supplier bridge) is reusable as supplier evidence only for unchanged inputs and the same boundary. It does not qualify either starter's own startup, routes, optional capabilities, safe retry, Docker or source cleanup. Record each consumer's native observations and remaining holds separately. Keep hosted installation and independent Review and QA separate.
