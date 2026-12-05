# Browser foundation

The [authoritative application frame](../docs/engineering/APPLICATION_FRAME.md) mounts the permission-aware
Dashboard at `/` and registered root-level protected destinations (TASK-00051 implementation; independent Review/QA pending). One route manifest and the existing sole
principal/session graph drive bounded root/restoration, exact protected guards, responsive navigation, current-user/
theme/logout controls and truthful future account/admin destinations. TASK-00052 adds the honest permission-aware
Dashboard with safe cache identity, independently allowed account/admin links and explicit unavailable-product
copy (independent Review/QA pending). Later operations are not implemented. Canonical login `/login` and public invitation activation `/activate` retain their existing
feature owners. See [login](../docs/engineering/LOGIN.md), [activation](../docs/engineering/ACTIVATION.md) and
[session continuity](../docs/engineering/SESSION_CONTINUITY.md). `/api/v1` retains its independent API contract.
Eligible unknown browser GET paths render generic client Not Found (HTTP 200), not an API response.
Explicit server routes and assets take precedence. API/MCP namespace misses, missing assets, legacy `/app`
locations and unsupported server methods do not receive a successful shell. `/mcp/v1` is reserved only;
MCP is not implemented. There are no legacy redirects or aliases, including `/dashboard`.

## Shared React package

Agent OS gets the existing human account screens, shared controls, styles, and sole session/principal owner from
[`@fight-systems/react-foundation`](../packages/react/README.md). This application retains route and outlet admission, navigation,
Dashboard and Swagger. The backend still authorizes every protected operation. Shared behavior tests and stories
live with the package; host route and real backend checks stay here. Maintainers use the [release procedure](../docs/engineering/shared-react/RELEASE.md) for exact-archive qualification and authorized publishing.

## Toolchain and commands

Use Docker and the repository wrapper; no host Node installation or global frontend tools are required:

```sh
./bin/client setup        # Explicit pinned image pull and clean npm ci; requires registry access
./bin/client storybook-setup # Explicit pinned browser image build for the selected checkout
./bin/client versions
./bin/client package-build # Compile the shared package for focused checks
./bin/client pack-check    # Qualify the npm artifact in a separate consumer fixture
./bin/client check        # Complete focused frontend checks; no network or dependency changes
./bin/client build        # Publish inspected assets for the local application (check uses scratch output)
./bin/client coverage     # Scoped client unit/component coverage under .runs/build/reports/client/coverage/
./bin/client audit        # Optional live registry vulnerability report
./bin/up
# Open the verified HTTPS URL from startup; HTTP always uses the existing Nginx/FPM path
./bin/build              # Complete canonical gate, including this frontend sequence
```

Individual read-only acceptance commands: `typecheck`, `lint`, `format-check`, `test`, `coverage`,
`build-check`, `storybook-build`, `storybook-test`, `storybook-capture`. `build` additionally publishes assets
under ignored `var/client/build/`, preserving old hashes.
`format` explicitly rewrites formatting; `lint-fix` explicitly applies semantic/import autofixes. `lock` deliberately regenerates the lock after an authorized dependency change; routine checks
never install or update packages. Commit `package.json` and `package-lock.json` together. Installation disables
package lifecycle scripts; ESBuild uses its locked platform binary dependency. Caches live under ignored
`.runs/cache/client/`, reports under `.runs/build/reports/client/`, dependencies under `client/node_modules/`,
and application-generated assets under `var/client/build/`. Application runtime never reads `.runs/`.
Setup records hashes of the manifest, committed lock and npm's installed lock in
`node_modules/.fight-install.json`. Every tooling invocation verifies this receipt and exact Node/npm versions;
a missing/stale receipt fails with an explicit setup instruction, never an automatic install. The receipt
is local provenance/staleness evidence, not a tamper-proof integrity check of every installed byte.
Acceptance containers mount source and dependencies read-only. Vite and Storybook caches live outside
`node_modules`. Package compilation writes `var/client/shared-react/`, mounted at the library's ignored
`dist/` path. Fix/install/lock commands are the explicit source or dependency write exceptions.

Selected from registry engine/peer contracts. The October security candidate passes focused typing with
the catalog-only declaration-check exception described below; see the
[runtime security qualification](../docs/engineering/SECURITY_RUNTIME_UPDATES.md) for acceptance status:

- Node **24.22.1**, npm **11.19.1**, official Bookworm-slim image pinned by digest in `bin/client`.
  Node 24 is the [LTS line](https://github.com/nodejs/Release#release-schedule); npm is its bundled manager,
  avoiding a second bootstrap dependency. The manifest enforces exact engines and manager version.
- React/React DOM **19.3.0**, TypeScript **6.0.3**, ESBuild **0.28.2**, Bootstrap **5.3.8**,
  React-Bootstrap **2.10.10** (see [control qualification](#standard-controls)) and Formik **2.4.9**.
  Formik declares React >=16.8; the exact locked combination was clean-installed and checked without peer overrides.
- Vitest/coverage-v8 **4.1.11**, RTL **16.3.3**, jest-dom **6.9.1**, jsdom **30.1.1**.
- Storybook/react-vite/a11y/Vitest addon **10.6.3**, browser-playwright **4.1.11**,
  Playwright **1.61.0**, axe-core **4.13.0**. See [catalog qualification](#component-catalog).
- ESLint **9.39.5**, typescript-eslint **8.71.0**, accessibility/hooks plugins, Prettier **3.9.9**.
- eslint-plugin-simple-import-sort **14.0.0** (ESLint >=5 peer), Dart Sass **1.105.1** (Node >=20.19).
  Existing dependency versions are unchanged. Sass uses ESBuild's native `onLoad` API in production and
  Vite's built-in Sass support in the catalog; no additional resolver or Sass-loader package is needed.

TypeScript 7 is outside typescript-eslint's current peer range; Vitest 5 conflicts with jest-dom's assertion
type declarations. Neither is forced through with ignored peer dependencies or `skipLibCheck`. ESLint 9 is
compatible with the accessibility plugin's declared peer range but emits an unsupported-version deprecation
at installation. Retain this disclosed limitation until a compatible lint-stack upgrade; a clean audit does
not establish ongoing upstream support. Exact remaining direct pins and transitive integrity hashes are in
the manifest/lock. The [canonical repository gate](../docs/engineering/BUILD.md) runs these checks directly
from its PHP orchestrator in the prepared web service, using the same Node/browser binary pins and installed lock.
Both the full gate and `./bin/client check` delegate once to `npm run check` from `client/`.

### Focused frontend quality gate

`./bin/client check` validates the installed dependencies and reports runtime versions, then checks formatting
before compiling and qualifying the shared React package. Both strict TypeScript projects and type-aware lint
use the generated package declarations. The pass continues with V8-instrumented Vitest/RTL, a clean ESBuild
production build with artifact inspection, static Storybook build/inspection, Chromium story interactions/a11y, and static
catalog captures/resource checks. Each stage fails fast. Only explicit setup/maintenance/dev commands have
external networking in Docker; checks do not install, update or audit. `./bin/client check` runs the pass in
one Node/Chromium container without starting the application or PostgreSQL. On a native runner, prepare the
locked Node 24.22.1/npm 11.19.1 installation and Playwright Chromium as in the
[native client action](../.github/actions/native-client/action.yml), then run `npm run check` from `client/`. Static captures run at most two isolated browser contexts at a time (the two widths
of one story), retaining every story/width, axe scan, screenshot and resource check. Each context closes
before another story starts; failure stops scheduling and signals close the owned browser before exit.
There is no percentage-only frontend gate or seeded-failure/product test of these tools.

Production check output is `var/client/check/production/`, rebuilt clean without pruning live `var/client/build/`.
The full gate's isolated browser smoke uses that checked output directly.
`production-metafile.json` and `production-artifacts.json` record the actual ESBuild/Sass input graph and
output sizes/SHA-256 hashes. `build` applies the same inspection before publishing assets/manifest and writes
`build-*` reports. The three-field manifest is published last; no extra private configuration is serialized.
The current allowlist admits production `src` TypeScript, `styles` SCSS, checksummed `assets/fonts` WOFF2 and locked non-dev runtime packages;
it rejects test/story/fixture/prototype/cache inputs, development modules, external module imports and
unexpected output types. Only hashed JS/CSS/qualified WOFF2 and external license notices are emitted. Source maps and
source-map/sourceURL references are forbidden. The stylesheet may reference that build's emitted, pinned fonts
and embed self-contained Bootstrap SVG controls plus the exactly qualified Swagger images, not remote resources or unbundled imports. See
[font provenance and delivery](assets/fonts/README.md). New asset types or third-party resource contracts require a deliberate policy change.

Artifact content inspection rejects known private environment names, process/import-meta environment access,
private-key/JWT/AWS/GitHub credential signatures, literal credential properties, embedded UUID identities and
unapproved remote JavaScript URL literals. The [qualified Swagger distribution](../docs/engineering/SWAGGER.md#presentation-and-dependency-qualification)
requires exact vendor byte hashes before its fixed grammar/schema/diagnostic/default URLs and standard upstream
UUID example are admitted. Authored source receives no vendor literal exception; secret/map/graph controls remain.
Its four exact embedded raster resources and self-contained SVG are qualified, not arbitrary data or network URLs. XML namespace identifiers and React's diagnostic URL are narrowly
allowed; they are not runtime resource loads. These are bounded graph/content checks, **not a general secret
scanner or a proof against obfuscated/dynamically constructed values**. Human source review must still establish
that credentials/private config/authority snapshots are not bundled. Production never receives host application
secrets through the wrapper. Catalog tooling legitimately contains help URLs and example authority fixtures;
it is isolated from production, has no source maps, and its static captures fail on external requests, render
errors, accessibility violations or horizontal overflow. First production Formik use retains one static PropTypes
runtime diagnostic URL; artifact inspection permits only that exact diagnostic text, not arbitrary remote URLs.
It is not a resource request. The live activation probe observes no external requests or console output. `storybook-artifacts.json` inventories its files/hashes.

Coverage includes **all** `src/**/*.{ts,tsx}`, including unimported source. Exact exclusions are
`src/**/*.d.ts` (declarations) and `src/main.tsx` (browser root/CSS/boot composition). Type-only modules have no
executable denominator. Tests, stories, configuration, scripts, SCSS and dependencies are outside this owned
TypeScript behavior measure, not secretly counted as covered. Reports (`text`, JSON summary, HTML) are under
`.runs/build/reports/client/coverage/`; read uncovered branches alongside their contracts. Unit/component coverage is not
browser-story, backend or end-to-end coverage. Narrow checks remain available for iteration; the full repository
`./bin/build` remains mandatory for final implementation acceptance and already includes this sequence;
[qualify receipt reuse](../docs/engineering/EXECUTION.md#gate-evidence-reuse) rather than repeating it for later
roles or administrative metadata. Screenshot evidence is not visual approval or universal accessibility certification.

## Frontend conventions

- `src/` contains production TypeScript, `tests/` contains all behavior tests and test-only support, and
  `stories/` contains production-backed catalog examples. Mirror each source-relative path under `tests/`
  using `.test.ts`/`.test.tsx`; shared setup and fixtures live directly under `tests/`. Do not colocate tests
  or fixtures with production modules, create test barrels, or rename the production tree.
- Use `@/` for application imports/re-exports, lazy imports and mock targets in production, tests and
  stories: `import { Button } from '@/components/Button'`. `tsconfig.json` maps `@/*` to `src/*` for
  TypeScript and ESBuild; `vite.resolve.ts` supplies the same single root to Vitest and Storybook dev,
  static and browser-test builds. Relative paths remain for test-only support, tooling and assets/styles.
  Tooling imports use explicit `.ts` extensions where native ESM requires them; no-emit TypeScript allows
  these without relaxing type strictness.
- ESLint enforces deterministic alphabetized groups: React-family (`react`, `react-*`) runtime imports, other built-in and
  external imports, internal `@/` imports, permitted relative imports, then type-only imports. Side-effect
  imports form a separate first group **in original order**, never alphabetized; keep production styles
  before catalog-only styles. Existing inline `type` specifiers remain type-only. ESLint also enforces
  application-root paths for static imports/re-exports and literal dynamic/mock targets; TypeScript and
  builds validate actual resolution. Do not construct application module paths dynamically.
- The same lint command applies type-aware rules, React Hooks, JSX accessibility and import sorting to the host
  and the real package source, tests and stories. The package uses relative imports for its own modules, not
  the host's `@/` alias. `tsconfig.lint.json` lets ESLint resolve types from the one client installation without
  linting through the installed package link. The application and catalog keep their separate type checks.
- Prettier owns formatting: 100 columns, single quotes, semicolons, two spaces, no tabs or trailing commas.
  `./bin/client lint` and `format-check` do not fix or install anything; use `lint-fix` and `format` explicitly,
  review their diff and run affected focused checks before the final complete gate. Dependency changes use
  explicit `lock`/`setup`, never acceptance checks.

### Standard controls

Prefer React-Bootstrap directly for standard buttons/forms, alerts/spinners, accordions/collapse,
modals/offcanvas, dropdowns, tabs/navigation and tooltips/popovers. Import the supported component at its
point of use, e.g. `import Accordion from 'react-bootstrap/Accordion'`; do not create a local library barrel,
registry or a wrapper that merely renames/forwards its API. Use supported React props and controlled/uncontrolled
state contracts, never Bootstrap's imperative JavaScript plugins or `data-bs-toggle` wiring. Bootstrap SCSS owns
appearance; React-Bootstrap owns standard React UI mechanics. Add catalog examples and relevant keyboard,
focus and state checks when an actual scoped use case adopts a control; do not build unused galleries.

Keep an owned component when it adds application meaning, a repeated composition or additional behavior.
The [catalog responsibility table](#component-catalog) describes the five retained contracts:
`Button` adds focus-preserving busy labels and activation/submission suppression to the library button;
`TextField` connects labels/help/errors and caller refs using FormLabel/FormControl/FormText/Feedback;
`Notice` uses Alert without its transition so explicit status/alert/no-role and atomicity reach the native div;
`ContentState` composes Notice/Button and a decorative library Spinner with caller-owned states/retry.
`ContentPanel` retains its named section/header semantics unchanged: a Card/Container wrapper would add no
useful mechanics. Shell recovery remains a native navigation link, not a library Button: the latter's anchor
mode supplies button role/Space-key behavior, which would change the accepted link contract. Decorative spinners
are hidden from accessibility APIs; adjacent text owns the meaning.
Button and Notice select an empty library variant so the existing semantic custom-property styling remains
in control, rather than layering an unrelated default primary variant. TASK-00050 now supplies the accepted
semantic light/dark palette without changing that library-control contract.

Qualified exact **2.10.10** against the locked stack above and Storybook **10.4.6**, using strict TypeScript
and actual owned unit/browser interactions. Its [published peer contract](https://registry.npmjs.org/react-bootstrap/2.10.10)
accepts React/React DOM >=16.14.0 and @types/react >=16.14.8; its
[release-source compatibility table](https://github.com/react-bootstrap/react-bootstrap/blob/8b1cb721001cb1a47b068002d1bed12d12b8d88b/README.md#bootstrap-compatibility)
pairs 2.x with Bootstrap 5.x. TypeScript and Storybook have no declared peer constraint in this package; strict
compilation and production/catalog builds qualify our usage, not every library export. FormControl's optional
props/value declarations are narrower than native input props: the adapter omits absent values, copies readonly
array values and maps native numeric `size` to `htmlSize` without widening or casting the public contract.
That original qualification used no forced peers, `skipLibCheck`, unrelated upgrades or new form/state
libraries. The current catalog-only exception is documented below. Future control adoption
still needs its own interaction qualification, especially overlay focus and transition behavior on React 19.

### Styles and customization boundary

Production and Storybook import `@fight-systems/react-foundation/styles.css` before the host's `styles/app.scss`. The package
compiles Bootstrap 5.3.8, semantic tokens, layout and component defaults, then focus and reduced-motion rules.
Its `settings/_bootstrap.scss` is the only legacy Sass import. Host styles add the local fonts and product
screens; no consumer Sass recompilation or Bootstrap JavaScript plugin is required.

Keep styles in small responsibility-named partials under the owning package or host `styles/` tree. Shared
spinner sizing has one owner; Bootstrap provides its border and animation through `--bs-spinner-*` properties.
Reusable styling uses shallow class selectors; the shared public shell owns `.ui-shell`. Never couple styling to React-generated
accessibility IDs or add broad ID-descendant overrides. Reduced-motion `!important` rules are deliberate
accessibility overrides. `.storybook/preview.scss` contains catalog-only layout and is loaded **after** the
production foundation; it never enters the production bundle. No CSS Modules, mixin framework or empty taxonomy
is required. Production emits one hashed default CSS asset; the catalog emits its own locally compiled preview.

Sass 1.105.1 compiles Bootstrap 5.3.8 but reports `import`, `if-function`, `global-builtin` and `color-functions`
deprecations (20 displayed plus 311 repetitive warnings summarized per foundation compilation). No warnings are
silenced. Bootstrap's legacy Sass is not compatible indefinitely: qualify a separately authorized upgrade before
adopting a compiler that removes these features. Keep the exact installed versions rather than forcing peers.

Runtime semantic CSS custom properties remain the customization surface; Sass settings are build-time only.
`base/_tokens.scss` defines colors at both `:root` and explicit `[data-bs-theme='light']`/`'dark'` regions, and
font/spacing/radius/motion plus Bootstrap mappings at `:root, [data-bs-theme]`. A root-only override does **not**
replace values redeclared in an explicit themed region. Theme authors should target the intended root and/or
mode scopes and may override component classes directly, not just a palette. Preserve low specificity and the
cascade: default foundation first, a deliberate theme stylesheet later, without modifying React components or
rebuilding application Sass. Plain CSS is a valid future theme distribution format even though defaults use SCSS.

This is an extension direction, **not an implemented theme loader**. A future single CSS file after the default
in base HTML, or a deliberate theme style block, needs its own delivery design. Current `style-src 'self'` forbids
inline style blocks; do not add `unsafe-inline`. Font-family overrides do not authorize remote fonts: assets need
provenance, serving and font/CSP support. No loader, HTML hook, upload, selector, storage or policy change is added.

Database-driven theme management remains a future Wayfinder topic: authoring/import, trusted versus untrusted
CSS, assets/fonts, installation/user selection, preview, versioning/rollback, fallback, caching, pre-paint delivery
and accessibility. Decide whether to store tokens, source CSS, asset references or a combination then; no schema
or map is introduced here. Custom theme identity remains separate from TASK-00050's system/light/dark preference.

## Serving and deployment boundary

`build` emits minified, content-hashed ESM/CSS and external license notices, plus a three-field asset manifest and a small classic, content-hashed prepaint JS entry.
ESBuild, not Vite, builds production; Vite serves tests and the development/static catalog. No source maps, dev server,
environment serialization, CDN, or service worker is enabled. The target is modern ES2022 browsers with ESM.
Bootstrap CSS and the accepted C/round-4 semantic mappings are included; no Bootstrap JavaScript plugins,
custom-theme loader or complete product UI are introduced.

Slim's `ClientShellAction` serves base HTML through `ClientShellResponder` and autoescaped file-backed Twig
in project-root `templates/client/`. The responder depends on Fight Common's application `TemplateEngine`, backed
by the shared `TwigEngine`, environment and filesystem loader registered in `config/common/templating.php`.
`config/parameters/templating.php` owns namespaced search paths and Twig options (including cache, reload,
strict variables and filename-based escaping). The inherited `profile` name now resolves to a file under the
same root. See [shared templating and parameter defaults](../docs/engineering/TEMPLATING.md).
`ClientAssetManifest` still accepts only existing hashed entry assets. Absent/invalid manifest or entry files,
missing templates and render errors produce generic no-store HTTP 503 without broken asset references or traces.
If even the asset-free unavailable template fails, a minimal plain-text 503 remains readable. Only fixed public
config is passed to Twig; its inert JSON uses HTML-significant character hex encoding before bypassing HTML
escaping. There is no principal, credential, environment hydration or server-rendered React page.
The manifest is an internal build artifact, not a public API. Rebuild to repair an incomplete local deployment.
HTTP development routing and the HTTPS gateway allow only hashed JS/CSS/qualified WOFF2/license files under
`/build/`. Font responses use `font/woff2`, immutable caching and nosniff. API and unrelated routing misses remain
server-owned, including dotted paths.

For production-like local HTTPS, follow [local HTTPS setup](../docs/engineering/LOCAL_HTTPS.md), then run
`./bin/up` after building assets to refresh the complete HTTP/HTTPS stack and gateway configuration. Open **https://localhost:18443/**.
The gateway mounts only `var/client/build/` for static delivery, with immutable caching of hashed assets. HTML is
no-store with a restrictive self-only script/style/font CSP, no inline executable code/eval, no-referrer and nosniff.
The inert config JSON is not executable. A blocking, self-hosted prepaint script runs before the stylesheet
and deferred React ESM, sharing its preference mapping source with the runtime. This shell policy is not the
integrated production security certification.

Deploy the PHP release, `templates/` and complete `var/client/build/` output, including both hashed font license
notices. Generated build output is **not committed**; the pinned source font files and licenses are committed.
The build publishes the manifest last by rename and retains old hashes for already-open documents. A real
deployment should atomically switch complete release directories and retain old assets for its supported
client lifetime; deployment/pruning automation is not implemented here. Do not delete live chunks during a
build. Local static output and PHP must belong to the same release.

## Runtime responsibilities

- `src/main.tsx`: one production React root, CSS and inert boot-config intake, safe last-resort failure.
- `src/runtimeConfiguration.ts`: strictly decode version 2 with fixed `api_base_path: "/api/v1"` and exactly
  `app_debug`/`swagger_available` booleans to immutable camelCase properties. Version 1 is not accepted; deploy
  the PHP producer and browser consumers atomically. Reject absent/malformed/extra fields or any other API location, with no raw-value echo.
- `src/routes/`: one complete application manifest; bounded root/public/protected decisions, the existing guarded
  lazy outlets and volatile intended-route owner. Native same-origin links and null-state browser history keep
  the sole session graph alive; direct load/reload restores a fresh context, not a persisted authority snapshot.
- `src/layouts/`: public layout and responsive 264px grouped application rail, inert narrow drawer, skip link,
  current-user/theme/logout controls, focusable named main outlet and footer.
- `src/pages/`: truthful landing seams, not-found, pending page import, and generic boot/render/module failure.
- `src/components/`: reusable presentation, native controls/forms and the shared render-error boundary. Recovery reloads the
  fixed `/` path; it never reconstructs a destination from caller input.

Loading/errors are actual boot/import states, not pretend product routes or a permanent debug gallery.
Malformed config never mounts routes; failed page imports show generic recovery. Initial entry-script/network
failure cannot execute React recovery; the base document retains its loading/noscript fallback. Not-found,
activation and sign-in help do not restore a session. Activation loads its real schema and typed feature service.
The application session composition now lifts the login-owned bounded restoration and sole principal owner into
root/Login/protected routing; landing operations remain unavailable. The transport, CSRF service and authority
foundation below remain shared; no browser authority persistence or synthetic production principal is introduced.

## Typed API and CSRF boundary

- `src/api/ApiClient.ts` owns shared GET and explicit CSRF-protected JSON POST transport. Construct it with validated runtime configuration; inject
  `fetch` for deterministic tests and an `AccessTokenProvider` from the memory-only credential owner
  when protected operations exist. A provider is read on every explicitly `access: 'required'` call, never on
  public bootstrap. Missing/unsafe credentials fail before dispatch; this is transport validation, not JWT authority.
- Feature services own fixed paths and `ResponseDecoder<T>` codecs. Paths are root-relative **below** `/api/v1`,
  restricted to nonempty alphanumeric/underscore/hyphen segments and 2,048 characters. Query, fragment, encoded,
  dot, backslash and external-origin forms are unsupported. A closed `pagination: { page, perPage }` GET option
  generates only numeric `page` (1–1000) and `per_page` (1–100) query fields; raw query paths remain rejected.
  No arbitrary header/body pass-through is exposed.
- Requests send `Accept: application/json` and a fresh 32-hex correlation ID, no GET body or `Content-Type`.
  Fetch uses `same-origin` mode/credentials, `no-store`, `no-referrer` and redirect rejection. Browser-managed
  cookies are neither read nor constructed. Production-like bootstrap requires the existing trusted HTTPS origin.
- Shared decoding requires the documented exact `application/json` and `no-store` response headers, HTTP 200
  with an exact success envelope, or recognized HTTP/JSend fail/error combinations. Unknown fields, inconsistent
  status/message pairs and malformed values become `protocol`. Validation field/message lists are bounded and
  retained only for explicit feature-level mapping against approved public schema messages; generic failures
  still expose no server prose. Correlation is taken only from a single canonical 32-hex response header; absent or
  invalid values become null. No raw Response, URL, headers, body, exception, cause or server message is returned
  as diagnostics. `ApiResult` failures expose category/correlation, bounded fields for approved form mapping,
  and only the declared secretless partial-invitation facts when that 503 contract is received.
- `src/features/auth/CsrfProofService.ts` calls the actual `/auth/csrf` operation. Its exact codec maps `expires_at`
  to UTC-second `expiresAt`, checks the proof format and matching expiry, and rejects extra fields including cookie
  material. One instance per tab's future authentication coordinator owns the proof in private volatile state.
  `bootstrap(signal?)` replaces pending work and clears the old proof; `current()` removes expired proof;
  `clear()` invalidates pending work and memory on teardown or nonce changes. Local expiry is conservative and
  depends on the browser clock; it never verifies the MAC or grants authority. The server still validates every
  future mutation. No expiry timer, automatic bootstrap retry or refresh is introduced.
- Abort resolves promptly as `cancelled`, including while reading a body or when fetch ignores its signal.
  The CSRF service additionally fences generations so old success **and** failure cannot overwrite newer state.
  Consumers must ignore cancelled outcomes rather than render them as errors; render only current feature-owned
  state. The authority owner's scope below fences future protected-data results; transport interceptors do not
  restore sessions, authorize operations or replay mutations.

The [private Swagger viewer](../docs/engineering/SWAGGER.md) adds a fixed raw-document GET through that same
ApiClient and memory-token owner, not a second transport/refresh/CSRF store. Its qualified distribution is
`swagger-ui-dist` 5.34.0 (Apache-2.0), with a separate internal renderer and supported bounded embedding plugins.
Both server reads require current READ_SWAGGER and configured environment eligibility. Supported live operations,
credential-free state/snippets, teardown ordering and source/asset-byte qualification are documented in the runbook.
Scoped default styles reuse the sole theme preference; no CSP exception or arbitrary remote explorer is added.

The [shared safe-error contract](../docs/engineering/SAFE_HTTP_ERRORS.md) distinguishes structured validation
(400/422 fail), fixed expected-4xx fail categories, explicit current-session intent, declared unavailable and
uncertain outcomes (503 error), generic system errors, protocol, network and cancellation. Retired 4xx error
shapes and diagnostic-code coupling are rejected, not supported as a second mode. Client-owned copy and all
no-automatic-mutation-retry rules remain. Activation now consumes these seams through `ActivationService`, which owns its fixed path/codec, accepts the
returned access token only into `MemoryAccessToken` and never retries mutations. POST sends JSON plus the explicit
CSRF proof, keeps all transport privacy controls and deliberately does not abort an observed server mutation
success. Login consumes the same response codec and memory-token seam through `LoginService`; activation does not mount restoration or a principal cache. `SessionService` now supplies explicit single-tab refresh/logout using that shared memory seam; it never retries conflicts, persists authority or invents a principal. Login success mounts current-session logout and truthful uncertain-server outcomes. TASK-00048’s `SessionCoordinator`
now owns bounded lock/channel restoration, one conflict recovery, monotonic scheduling, generation barriers and
accessible state presentation at `/login`; see the [exact protocol and timeout contract](../docs/engineering/SESSION_CONTINUITY.md#bounded-multi-tab-coordinator-task-00048).
It emits existing AuthorityCache signals, never constructs a second authority cache,
and leaves activation/confirmation landings inert. `LoginJourney` supplies its sole production `/me` owner. TASK-00049 supplies the production `/me` service/cache integration; see [current authority](../docs/engineering/CURRENT_PRINCIPAL.md).

Client tests use deterministic fetch/controlled-promise doubles, synthetic non-live values and the published
CSRF shape. They prove strict decoding, safe outcomes, memory-token policy, abort and independent generation
fences, expiry and absence of cookie/storage/history/console interactions; they do not prove browser HttpOnly
behavior or a live client/server journey. Existing PHP functional contract tests separately exercise issuance,
cookie attributes/reuse, server guards and OpenAPI response validation. No test-only endpoint is needed.

`features/sessions/OwnedSessionsService` supplies the real protected owned-session page at
`/account/sessions`, using the sole credential/principal graph. It strictly maps only safe session fields,
fences volatile rows with AuthorityCache scopes and clears them on retirement. Server 401 uses existing bounded
restoration; 403 revalidates current authority. Only a safe refusal category is retained until explicit retry,
so guard remount cannot replay a denied read. The responsive semantic cards explain coarse device hints,
refresh activity, UTC deadlines, current and remembered state. There is no row persistence, second authority
store. TASK-00058 adds explicit other-owned confirmation, bounded single-dispatch revocation, safe outcome
announcements and authoritative list refetch. The existing coordinator receives versioned list invalidation and
observed target-revocation messages, retains a safely learned current ID only in memory, and terminally clears
only matching target tabs. Current-session cards use the existing Logout operation. Six production-backed
revocation catalog examples cover confirmation/dark/pending/success/conflict/failure; independent Review/QA
remain pending. See [owned-session contracts and retention](../docs/engineering/OWNED_SESSIONS.md).

`features/users/UserDirectoryService` and `pages/UsersPage` replace the Users landing with the
[permission-controlled directory](../docs/engineering/USER_DIRECTORY.md), using the same sole session/principal
owners. Exact-key safe codecs, volatile authority-scoped rows, server pagination, reflowing table/cards and
explicit denial recovery introduce no authority persistence or filtering. TASK-00123 extends the same directory to
`/admin/users/{user_id}` with a protected, fresh detail read and same-page return. URLs carry only the target UUID
and bounded table options, not email, reasons, session identifiers or credentials. The host owns navigation; the
shared Users page owns rendering and reads. Lifecycle, role and other-user session actions check their exact
permissions and target eligibility independently and open cancel-first confirmations. The API remains authoritative.
Outcomes clear affected views and refetch current authority; uncertain changes are never replayed. Self-session
management stays separate. Pending-user links still reach `/admin/invitations/{user_id}`.
`InvitationService` combines deliberate safe user-detail and nullable delivery GETs under READ_USERS.
Page management needs READ_USERS plus MANAGE_USER_INVITATIONS; the mutation transport needs only management
and returns an empty acknowledgement, never user/status data. Outcomes trigger authoritative reads and retire
local directory/detail generations without adopting form/response identity. Cancel-first confirmations,
volatile correction values, stale-response fences and no automatic mutation replay remain. No new endpoint
or command is introduced. `InvitationIssuanceService.submit()` and `/admin/invite` now issue only canonical email plus fixed
`mode: ordinary` through the existing API, using exact INVITE_USERS and the same sole graph. Strict issuance
validation projects only a safe target ID; partial/system/network/protocol outcomes remain unconfirmed and
are never automatically retried. Every completion retires directory/status generations, including late work.
Status links additionally require exact READ_USERS. See [ordinary invitations](../docs/engineering/ORDINARY_INVITATIONS.md).
TASK-00062 mounts the separate [confirmed elevated invitation](../docs/engineering/ELEVATED_INVITATIONS.md)
route at `/admin/invite-super-admin`, requiring both exact INVITE_USERS and ASSIGN_SUPER_ADMIN.
The shared issuance service's explicit `submitElevated()` requires canonical-target confirmation, sends
only fixed elevated mode/boolean confirmation and retains the same bounded uncertainty/invalidation contract.
Cancel-first warning/confirmation, terminal operator investigation and READ_USERS-only continuation add no
browser assignment repair or standalone promotion. Independent technical Review and behavioral QA
accepted the ordinary journey; TASK-00061 records its evidence and remaining platform limits.

`features/authority/CatalogService` supplies protected role/permission page and get reads with exact safe
snake_case-to-camelCase codecs, bounded pagination, current Bearer transport and no retained catalog cache.
It adds no UI, mutation, restoration or permission bypass. See [catalog contracts](../docs/engineering/AUTHORITY_CATALOGS.md).

## Shared form validation boundary

`features/validation/PublicSchemaService` reads only the anonymous named validation metadata through the
existing GET transport. It strictly decodes schema version 1, the 64-hex whole-catalog revision, explicit
snake_case → camelCase field mappings, and the currently published `Required`, `Type[string]`,
`MinLength`, `MaxLength`, `Same` rules. Unknown or malformed rules fail closed; missing/unavailable schemas
must be shown and retried explicitly by the owning form, never treated as valid. The service caches at most
eight safe schemas in memory, invalidates its cache on a changed revision and can be cleared at teardown or
deployment change. Later-started reads that establish a different revision fence earlier outstanding responses;
`clear()` also invalidates pending results. Callers abort pending reads on unmount/supersession. No form values or credentials are cached.

`validatePublicSchema` reproduces the published PHP rule subset on source-compatible primitive values:
`Required` checks presence (not nonempty); `Type[string]` checks string type; length counts Unicode codepoints
(`mb_strlen` equivalent for the published subset), with PHP-compatible primitive casting; and `Same` compares
two present values strictly. This is usability feedback, never server validation or credential policy.
`usePublicForm` is a narrow Formik adapter: form components bind registered field props, present multiple
plain-text messages with the production `TextField`, and submit through a feature-owned function. Blur marks a
field touched; when focus moves to that form's submit control, feedback is left to submission so layout changes
cannot move the control between pointer press and release. Other blur targets retain local feedback, and submission
still validates the whole form and focuses its first invalid field. Typed/pasted
and adapter-mediated programmatic changes increment field and dependency generations; local/server errors for
affected fields are invalidated without erasing unrelated errors. Reset, schema replacement and unmount fence
late failures. A current successful submission resets owned values when unchanged; an edit after dispatch is
left intact. A real server success still reaches the owning callback even after an edit/reset, since a client
cancel cannot undo a mutation. Independent unchanged fields may receive current errors from a late response;
unknown server field/dependency provenance is discarded after any intervening edit. A rejection containing only
superseded field feedback does not become a generic form error; current unclassified failures retain generic
feedback. Locally invalid resubmission preserves current server feedback on unchanged, unrelated fields. Only
published safe messages on explicit `body.<wire_field>` paths are shown; mixed published/private failures show approved field messages and generic
form-level feedback without rendering private text. No arbitrary server path
is used as a Formik setter. The owning journey controls loading/retry, form-level status, completion/cleanup and
server success; it must not persist or log credential values. The real `invitation_activation` registration and form now consume this boundary; the `login` form now consumes it too. TASK-00054 now supplies the real `password_reset_request` form at `/reset-password` (no legacy alias), using the same shared adapter, generic success and explicit schema recovery;
see [reset request contracts](../docs/engineering/PASSWORD_RESET_REQUEST.md). TASK-00055 adds the real `password_reset_completion` form at `/reset-password/complete`, with transient fragment intake and target-scoped session retirement; see [completion contracts](../docs/engineering/PASSWORD_RESET_COMPLETION.md). TASK-00056 adds the authenticated `password_change` form at `/account/password`, using the sole session graph and terminal all-tab fresh-login transition; see [password change](../docs/engineering/PASSWORD_CHANGE.md). Independent Review/QA accepted the implementation; [PR #159](https://github.com/johnnickell/fight-agent-os/pull/159) awaits human review and merge. The real PHP wire uses zero/one-element string-list rule arguments; the client
strictly checks that shape before mapping it into its internal rule representation. The catalog examples are synthetic local
interactions, not endpoints or authentication E2E evidence.

## Client authority foundation

TASK-00125's unmounted `CustomRoleService` sends Bearer-authorized definition mutations only, using the exact
`CatalogRole.revision` displayed to the caller and explicit removal confirmation. It never substitutes a token or
retries; all attempted network outcomes retire/refetch authority, including conflicts and uncertain failures.
`ApiClient.mutate()` requires a current access credential and an explicit expected success status (201 for creation,
200 otherwise). No Role UI, membership grant or new shell route is introduced. See the [server contract](../docs/engineering/CUSTOM_ROLES.md).

TASK-00028 implements [ADR 0004](../planning/adr/0004-client-authority-and-runtime-state.md) as reusable
in-process capabilities. The application session graph now constructs one production `AuthorityCache` with `CurrentPrincipalService`,
using TASK-00117's existing server projection, for root/Login/protected routes. Activation, recovery and unknown
routes remain inert. Tests and the Authority
catalog use synthetic inputs, not production grants. See [current authority ownership and transitions](../docs/engineering/CURRENT_PRINCIPAL.md).

- `features/authority/CurrentPrincipal.ts` accepts exactly `userId`, canonical lowercase `email`, `roles` and
  `permissions`; it atomically rejects malformed/incomplete/extra fields, duplicate names and sparse arrays.
  UUID identity, bounded display email and bounded exact name lists are copied and frozen. The client model
  is camelCase; `CurrentPrincipalService` strictly maps the existing snake_case HTTP View and package name grammar. No token,
  session identifier, lifecycle state or credential belongs in this model.
- `AuthorityCache` owns one immutable snapshot and subscriptions per tab context. `load()` coalesces demand;
  decoded success alone authenticates. Network/protocol errors are distinct non-authoritative outcomes.
  Neither reads nor errors extend the 60-second monotonic request-start budget. TASK-00505's authorized ADR
  amendment makes foreground expiry a coalesced background `/me` trigger, pausing routine timers while hidden.
  `observeAuthorityResume` attaches once per owner and coalesces return/focus demand. Each read is bounded to
  8 seconds; failures stop automatic attempts until explicit retry. Render/action reads fail closed at expiry.
  `getPresentationSnapshot()` exposes only the sole cache's last-verified same-context display, never dispatch
  authority; already admitted outlets may remain mounted without admitting new protected loaders/actions.
  Genuine invalidation/session end clears affected display. The guard never retries a denied operation.
- The credential coordinator calls `signal('refresh-started')` before refresh, `credentials-changed`
  after accepting current credentials, and `refresh-failed` on recoverable failure. `authority-changed` retires
  and refetches when loading is permitted. Logout/terminal signals clear authority immediately and establish a
  context barrier. `beginAuthentication()` returns a single-use, context-fenced attempt; only its
  `acceptCredentials()` can cross that barrier. Its `fail()` reports recoverable failure. These notifications
  carry no credentials or principal; the credential owner must also clear its memory, fence its own login/refresh
  results and implement ADR 0003's bounded restoration. `LoginJourney` now supplies these integrations through the production service and existing coordinator.
- Request and context generations reject old successes **and** failures even if the injected loader ignores
  abort. `captureScope()` supplies an abort signal and `isCurrent()` fence for protected data/actions. A future
  private-data owner must clear retained data on abort and check this fence before adopting either success or
  error, including after identity replacement. This is a tested seam, not an implemented private-data cache.
  Dispose owners and detach lifecycle listeners at context teardown; no cache or snapshot is persisted.
- `evaluateAccess` is the only permission evaluator. Route metadata is an explicit complete ordered list of
  ancestor requirements followed by the leaf: `public`, `authenticated`, or nonempty `permissions.all`.
  Every requirement must pass; even a public leaf cannot weaken its protected parent. Missing/malformed metadata
  is unavailable, never implicitly public. Exact names grant; displayed role names never do. Forbidden is derived
  presentation for a valid principal, not another stored principal state or a login/refresh loop.
- `GuardedRoute` admits a new component outlet only after fresh evaluation succeeds, so a denied lazy outlet is
  not imported and its loaders do not run. An admitted same-context route can retain presentation during routine
  verification; it cannot admit a different outlet. Put protected loaders inside the outlet, check current scope
  before dispatch and honor its completion fence; do not prefetch
  above the guard. `PermissionButton` has explicit hide/disable policy and re-evaluates at activation, suppressing
  handlers if authority expired after render. `AuthorityStatus` renders safe pending/recovery/denial outcomes.
  **Server authorization remains authoritative.** A server 403 remains the operation's forbidden result even after
  a fresh projection; signal authority invalidation when appropriate, but never replay the operation automatically.
- `routes/IntendedRoute` owns at most one in-memory intent, for 10 minutes and 2,048 input characters. Only exact
  registered protected static root paths can opt in via `intendedRoute` query metadata. Initially only
  `page`, `sort` and `view` keys with enumerated non-sensitive 1–64-character alphanumeric/underscore/hyphen values
  are supported; even those keys are rejected unless explicitly listed by that route. Duplicate/unknown keys,
  credentials, auth/grant paths, external/scheme/relative targets, controls, backslashes, ambiguous paths/encoding
  and oversized input are rejected. Fragments are discarded. Parameterized paths need a later classified contract.
  The guard captures eligible confirmed-anonymous navigation when given this owner and the current location.
  Logout clears intent through `AuthorityCache.subscribeLogout`, independently of snapshot subscriptions. TASK-00051's application coordinator also clears intent on terminal
  established-session end; only cold-anonymous cookie rejection retains the classified destination.
  Cleanup recipients are captured at logout intake and notified after authority retirement even if an abort or
  earlier subscriber replaces the logout snapshot with terminal; the reusable intent primitive alone does not subscribe to terminal events (the application coordinator now clears it).
  Dispose the navigation owner to unsubscribe. Repeated redirects do not replace intent or renew its deadline.
  After fresh authentication, `consume()` re-resolves current route requirements and consumes once. A null result
  leaves landing selection to the application navigation owner: choose an authorized landing route or forbidden,
  never invent a Dashboard grant.
  No login return URL, history-state payload, form data, browser storage or cross-tab transfer is used.

Authority tests cover controlled/out-of-order promises, context barriers, invalidation, freshness, loader
rejection, safe navigation, exact nested permissions, protected mount/import and action suppression. Catalog
examples exercise the actual components with injected fixtures, including session-end removal. They are not
server integration, live authentication, cross-tab consistency, final visual design or independent QA evidence.

## Presentation foundation

A blocking CSP-compatible same-origin script applies root `data-bs-theme` and `color-scheme` before styles and
ordinary React rendering. The browser reads only `fight-agent-os.theme.v1`: absent, malformed or unreadable
values mean System; Light/Dark persist exact enum values; System removes the key. React follows OS changes in
System mode, listens for cross-tab storage updates, and releases listeners on unmount. Denied storage or media
does not prevent rendering. This is presentation, not authority or an account preference; no remote sync or
custom-theme loader exists. `styles/base/_tokens.scss` recreates TASK-00035's C/round-4 colors and Bootstrap
mappings without prototype code or assets. Self-hosted Ubuntu Medium 500 supplies headings and Open Sans
400/600/700 supplies body/forms/controls, with system fallback and `font-display: swap`. Shared SCSS loads the
same pinned faces in production and Storybook; no remote font provider is used. See
[exact subsets, licenses and coverage limits](assets/fonts/README.md). Official brand assets remain separate.
Semantic landmarks, visible
focus, reduced-motion overrides and wrapping do not establish universal accessibility certification.

Tests prove observable route/landmark/title/keyboard behavior, controlled pending/failed imports, render failures
and strict config decoding. V8 coverage measures client unit/component behavior, excludes declarations and the
browser-only root composition, and is not backend or end-to-end coverage. Verify build/install/manifest/static
wiring directly rather than testing tooling in the product suite. Builder browser captures are retained under ignored
`.runs/archive/20261014T220249Z-root-consolidation/original/notes/TASK-00026/`; independent technical review
and interactive QA remain separate acceptance steps.

## Component catalog

The catalog's presentation core imports five reusable production components, rather than embedding
implementations or promoting prototype code. Authority examples additionally compose the production cache,
guard, status and permission-action components above. None adds product routes.

| Component         | Responsibility                                                                                                                                                                                                                                |
| ----------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `Button`          | Native keyboard/pointer control; defaults to `type="button"`. `disabled` uses native unavailable semantics. `busy` preserves focus/tab order, changes the visible label, sets `aria-busy`/`aria-disabled`, and cancels activation/submission. |
| `forms/TextField` | Native labelled text-like input with required text, unique IDs, help/error association and caller focus ref. The feature owns validation, value, submission and focus movement.                                                               |
| `Notice`          | Visible title/content plus polite status (default), explicitly urgent alert, or static presentation. Select urgency deliberately; mount/update a status in response to a meaningful change, not every render.                                 |
| `ContentState`    | Loading/empty/error/success presentation. Retry is explicit and only offered when supplied; no fetching, automatic retries or retained data.                                                                                                  |
| `ContentPanel`    | Named section with wrapping header/actions and unbounded content reflow.                                                                                                                                                                      |

`stories/` holds **227** named examples across twenty-four story files, including nine shared public/error-shell,
seven user-detail, fifteen pending-invitation status/recovery and twelve ordinary plus fifteen confirmed elevated invitation examples: 4 Button, 9 TextField, 4 Notice, 4 ContentState,
7 Composition states, 11 Authority states/interactions, 10 production-backed Activation states and 12 production-backed Login states, 5 production-backed current-session states, 6 production-backed continuity states and 17 production-backed Frame examples, plus 11 production-backed Dashboard examples, eight bounded Swagger states/interactions and nine production-backed reset-request examples, twelve reset-completion examples and twelve authenticated password-change examples, plus eight owned-session list/state/retirement examples, seven confirmed-revocation examples and thirteen production-backed Users directory/state/permission/pagination examples. The form composition demonstrates rejection,
focus correction and local success; the shared Formik examples use synthetic local responses to exercise
multiple messages, correction, unavailable metadata and late-response suppression;
it never sends or saves data. Fields and callbacks use invented local text only, with no assets, credentials,
provider records or mutable external content. React `useId` associates fields/regions. Authority fixtures
use a factory-generated UUID and deterministic injected outcomes; only the real cache freshness clock runs.
Stories confer no runtime authority, real authentication or server-side permission semantics.

`styles/base/_tokens.scss` owns background/surface/text/muted/border/action/on-action/focus and info/success/warning/danger
colors, Open Sans body and Ubuntu heading stacks with system fallbacks, a spacing unit, radius and motion duration. It maps body/link/border/form and
component-local button/alert Bootstrap variables deliberately. Components use text labels as well as borders,
not color alone. Native button/field controls and selector labels have 44 CSS-pixel minimum targets, headers wrap, long text breaks, focus uses
an offset 3px outline, and reduced motion removes animation/transitions while retaining loading/busy text.
No external fonts or imagery are used. Accepted C/round-4 tokens supply a production visual baseline, not
an acceptance of unbuilt authentication/dashboard journeys.
TASK-00050 supplies the public local appearance selector; this does not authorize arbitrary themes.
TASK-00588 gives every shared public/error shell a compact wrapping brand/appearance row, with icon-supported
44px radio labels, an accessible Appearance legend and described effective mode. Desktop uses the frame's
approximately 61px scale without a fixed height; narrow/enlarged text wraps. Configuration failures and
missing optional theme state retain safe recovery. Public pages do not gain authenticated account controls.

Composition's SystemPreview, ThemeLight and ThemeDark render the production selector and components with
isolated in-memory storage. SystemPreview follows live OS changes and releases listeners on unmount. Stories
do not write real browser preferences or perform production prepaint. The interactive Frame examples also
use isolated preferences; their selected-mode host applies the catalog's background and inherited foreground,
not only its tokens, so held Light/Dark and OS-following System remain coherent inside the outer decorator.

```sh
./bin/client setup              # Clean locked frontend install
./bin/client storybook-setup    # Explicit pinned Playwright + Node image build for this checkout
./bin/client storybook-dev      # Interactive catalog at http://localhost:16006; Ctrl-C stops it
./bin/client storybook-build    # Offline static output: .runs/build/reports/client/storybook/
./bin/client storybook-test     # Chromium story interactions + Storybook a11y addon; violations fail
./bin/client storybook-capture  # Built artifact: all 227 stories at 320x900/1280x900, selected 640px reflow, axe + PNG evidence
./bin/client check
./bin/client coverage
./bin/build                    # Sole canonical gate; includes frontend and backend phases
```

Build/test/capture containers have no external network. The development server alone publishes a loopback port;
its middleware-server HMR client uses the wrapper's host port 16006, not container port 6006. Browser story tests
keep their own server/port. Check port ownership before starting the development server and stop only your instance.
Serve it only for local engineering, never as a public product endpoint. The static build requires no CDN or
runtime network. Tooling ships documentation/help/license URL strings; their presence is not a runtime fetch.
Telemetry/crash reporting are disabled. Storybook emits `project.json.generatedAt` despite that setting;
`finalize-catalog-build.mjs` removes only that non-runtime timestamp. Compare repeated output hashes directly,
not through product-suite tests. Static artifacts are ignored and are not deployed with the application.

`storybook-capture` starts/closes its own loopback static server and Chromium inside the network-disabled
container. It renders every story, blocks/records external requests, runs axe-core on the production preview,
and sets the addon to manual only in each capture URL to prevent overlapping axe scans (browser story tests
retain automatic addon checks),
records violations/incomplete checks, geometry, native target/label sizes, field/landmark/status semantics,
focus outline, motion and actual heading font. TASK-00065 adds whole-body WCAG-tagged scans (including
portaled dialogs), 19 intermediate 640px reflow samples, 32 native keyboard cases (16 paths at two widths) and 84 measured
light/dark contrast pairs. See the [integrated route/state matrix and evidence limits](../docs/engineering/ACCESSIBILITY_BASELINE.md).
It writes screenshots/`receipt.json` to `.runs/build/reports/client/catalog-evidence/`. Captures use Linux Chromium,
DPR 1, en-US/UTC, light OS preference and reduced motion; explicit dark stories override the OS. The receipt also
observes the system preview switching light/dark with normal motion. Four additional captures record a native
Tab walk through the narrow dark composition, and one captures the static Storybook manager. These are evidence, not golden-image tests
or broad end-to-end automation. Render failures, axe violations, overflow and external requests fail this command.
Check receipt limitations and visually inspect captures; no tool certifies universal WCAG conformance or actual
screen-reader announcements. Independent interactive QA remains separate.

### Catalog dependency qualification

Storybook 10.4.6 was previously selected after 10.6.1 failed strict TypeScript 6/exact-optional checks.
10.4.6 is affected by CVE-2026-114125 and is no longer selected. Patched 10.6.2 and 10.6.3 fail internal
React CSF declaration validation; ordinary catalog typing also exhausted Node's default heap. TASK-00509's
human amendment authorizes `skipLibCheck` in **`tsconfig.catalog.json` only**. Both TypeScript projects now
pass focused typing at the unchanged default heap and 2 GiB container limit, retaining Storybook 10.6.3.
This skips internal validation of **all `.d.ts` files in the catalog project**, not just Storybook's faulty
file. Imported declarations still type-check application/story/configuration source usage; `strict`,
`exactOptionalPropertyTypes` and `noUncheckedIndexedAccess` remain enabled. The application/test project
(`tsconfig.json`) still validates declarations without `skipLibCheck`. No vendor patch, force install,
ignored peer dependency or unsafe Storybook security flag is used. This is a disclosed verification
tradeoff, not proof the upstream declarations are valid; browser/static success alone is not acceptance.
The catalog has its own strict TypeScript scope because Storybook and Vitest expose separate assertion
environments. jest-dom 6.9.1 aligns with Storybook's matcher implementation. The jsdom setup manually
registers its matchers and augments only `Assertion`: its convenience Vitest adapter also augments asymmetric
matchers, which conflicts with Vitest 4 browser declarations. Existing application assertions remain exercised.

The browser base is Playwright **1.61.0 Noble**, pinned by digest in `bin/client`, with Chromium **149.0.7827.0**.
`storybook-setup` builds `etc/docker/client-browser/Dockerfile`, copying `/usr/local/` from the same pinned Node
image used for installation/build: **24.22.1** / npm **11.19.1**, replacing the base's older Node runtime.
The Dockerfile defaults retain the same digest pins for direct builds; update both locations deliberately.
It runs only explicitly installed tooling. Browser binaries and system libraries come from the pinned
Playwright base, never an install script or on-demand download.
Explicit browser image setup also refreshes the base's Ubuntu CA package from its vendor repositories;
acceptance remains offline and does not update trust stores. Rebuild the image to adopt that change.
Builds disclose Storybook's >500 kB tool-chunk warnings (not production application chunks), React-Bootstrap
`use client` directive-preservation warnings in the browser-only catalog, and Rolldown plugin-timing warnings
when emitted. None is suppressed. The inherited ESLint 9 installation deprecation remains. Caches, static output, coverage, browser failure screenshots and captures are
ignored under `.runs/`: reports use `.runs/build/reports/client/` and tool caches use `.runs/cache/client/`.
Storybook commands set `CACHE_DIR` to that cache location. Vitest and Storybook's Vite builder use the pinned
Node runtime's native TypeScript config loading, so no temporary config is written under `node_modules`.
Installed dependencies stay read-only during checks, with no nested cache mounts or host cache placeholders.
