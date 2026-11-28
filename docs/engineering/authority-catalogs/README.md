# Role membership: read and confirmed-write reread

![Role membership request and the fresh read after a confirmed change](role-membership-flow.png)

Existing runtime flow at `ece5ed326745d87fc7ef33bc7f30ecb30a59adf6` (full source commit).
[Editable Python](role-membership-flow.py) · [Owning feature documentation](../AUTHORITY_CATALOGS.md)

Operators open a read-only inspection for a managed or custom role. The HTTP adapter authorizes the separate
membership read and maps safe fields from the configured Access Control queries. A confirmed grant or revoke
starts a new inspection only if the original Roles visit and actor still apply and fresh access permits it.
The original write is not replayed.

| Arrow | Source and meaning |
|---|---|
| 1 | [`RolesPage` and `useMembership`](../../../packages/react/src/pages/AuthorityCatalogPages.tsx) start a read for the selected role under a current authority scope. Closing the inspection or retiring the request scope fences any late result. |
| 2 | [`CatalogService.membership`](../../../packages/react/src/features/authority/CatalogService.ts) uses `ApiClient` for the role ID's membership GET. |
| 3 | [`01-api-v1.php`](../../../config/routes/01-api-v1.php) registers the GET. [`ApiActionSecurity`](../../../src/Adapter/Http/Middleware/Api/Auth/ApiActionSecurity.php) enforces the Action's authenticated permission metadata before dispatch. [`GetRoleMembershipAction::handle`](../../../src/Adapter/Http/Action/Api/V1/Authority/GetRoleMembershipAction.php) then checks both installation permissions and validates `RoleId` before querying. |
| 4 | `GetRoleMembershipAction::handle` asks the configured `QueryBus` for `GetRoleById`, then `GetPermissionById` for each assigned ID in the returned Role View. These are indirect calls to Access Control handlers, not direct Action-to-handler dependencies. |
| 5–6 | [`CatalogResponder::respondMembership`](../../../src/Adapter/Http/Responder/Api/V1/Authority/CatalogResponder.php) serializes [`RoleMembershipData`](../../../src/Adapter/Http/Responder/Api/V1/Authority/RoleMembershipData.php) as a private no-store response. |
| 7 | `CatalogService.membership` validates the returned role identity and definitions before the inspection can display verified assignments. Failures do not stand in for an empty membership. |
| M1 | [`CustomRoleService::changePermission` and `refreshAfter`](../../../packages/react/src/features/authority/CustomRoleService.ts) send one explicit write and notify the session graph after its result. The installed [`AccountSession`](../../../packages/react/src/features/auth/AccountSession.ts) invalidates dependent state and calls `authorityChanged()` after success. |
| M2 | [`ApplicationJourney`](../../../client/src/routes/ApplicationJourney.tsx) records the confirmed outcome for the current visit/actor and passes the role back to `RolesPage`. Its reinspection effect checks current scope, query and both read permissions before returning to step 1. |

Scope: the membership read and successful-write continuation only. The diagram omits the mutation Action and
package command/audit internals, transport failures, and the routine foreground path that can retain already
verified display. These are source traces, not measured request timings or independent acceptance.
