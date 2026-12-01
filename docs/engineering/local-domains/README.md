# Local registration flow

![Local registration flow](registration-flow.png)

[Editable Python](registration-flow.py) · [Owning feature](../LOCAL_DOMAINS.md)

The diagram shows the flow introduced at `2039880887829f7e7981df7098b17ddb6953ad34`. Its supplier labels
refer to the original Python files; the current PHP implementation follows the same flow. Dotted directed edges are
runtime operations, not static dependencies or verified deployment. Step 4 describes framework
consumers; Fight's own runtime selects its enrolled origin through its native shared HTTPS path.

| Arrow | Current supplier source | Inspected meaning |
| --- | --- | --- |
| 1, 2a, 2b | [IngressClient.php](../../../scripts/Runtime/IngressClient.php), `install`; [`bin/local-domain`](../../../bin/local-domain), `ensure` | Optional user-local pointer; the caller can also select an explicit supplier and fails if that supplier is unavailable |
| 3 | [DomainBinding.php](../../../scripts/Runtime/DomainBinding.php), `ensure` and `persist`; [DomainCommand.php](../../../scripts/Runtime/DomainCommand.php), `apply` | Unenrolled project returns no binding; enrolled checkout validates native identity and TASK before atomic registry update |
| 4 | [`bin/ingress`](../../../bin/ingress), `preview`; [IngressPreview.php](../../../scripts/Runtime/IngressPreview.php), `up` | Consumer starts its own app first; preview requires actual service, supplier and certificate readiness |

The framework copies of `ingress_client.py` use the same interface. Their runtime wrappers call
`ensure` before preparation and `preview` after normal startup; build-only setup does not start a gateway.
No-provider and unenrolled ordinary startup remain available. Registration is distinct from DNS,
certificate issuance/trust, gateway startup, and ordinary browser readiness. Those paths, HTTP request
routing, failure branches within atomic persistence, and future browser Project creation are omitted.
No hosted service writes a workstation registry. This source trace proves no acceptance or deployment.
