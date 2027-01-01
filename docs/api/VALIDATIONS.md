# Public form validation metadata

`GET /api/v1/validations/{form_name}` reads one form without authentication. It does not grant permission to
submit that form or change server validation, CSRF, session controls or CORS. There is no enumeration endpoint.
The published forms are `login`, `invitation_activation`, `password_reset_request`, `password_reset_completion`
and `password_change`.

## Declare rules on the Action

A named `#[Validation(formName: ..., rules: ...)]` on a routed API Action opts in. Use `'serverOnly' => true`
for private fields or unsupported rules. A field can have one public entry and one server-only entry: login
and reset-request email use this to publish string and length rules but enforce email format only in PHP.
Invitation and reset possession inputs, login's `remember` flag, password policy and account permissions
stay server-side.

Fight Common v2.1.0 exports `Required`, `Type[string]`, `MinLength`, `MaxLength` and `Same`. It rejects
unsupported public rules rather than claiming browser parity. `Required` tests presence; length rules use
PHP's UTF-8 character length; `Same` compares two present values with strict equality. The browser rules
are for feedback only. PHP enforces every declared rule and remains authoritative.

## Build and package the private files

With locked Composer packages installed and the web tooling service running:

```sh
./bin/validations export
./bin/validations check
```

The commands pass the existing Slim API Action classes to Fight Common's
[`ValidationExporter`](https://github.com/johnnickell/fight-common/blob/v2.1.0/docs/validation.md#exporting-form-metadata).
They do not start the application or connect to a database. `export` writes one `<form_name>.validations.json`
per form under `var/validations/forms/`; `check` refuses missing, stale or extra files without changing them.
Repeat export and check after changes to routed Actions or installed validation rules.

Ship the entire checked `forms/` directory with the exact source and Composer lock. It is ignored by Git and
must stay outside `public/`. When bind-mounting the files, mount their parent `var/validations` so the reader
sees the replacement directory after a new export. Do not package the retired `catalog.json`. A retained
artifact after a failed export or check is not current build evidence.

## Read contract and submission feedback

The success envelope stays `{"status":"success","data":{"schema_version":1,"revision":"<64 lowercase hex>","form_name":"...","fields":{...}}}`.
The revision identifies the whole export: changing any published form changes every file's revision. Each
snake_case wire field has a camelCase `client_field` and an ordered `rules` list. Each rule has `type`, `args`,
`message` and `depends_on`. For `Same`, `args` names the wire field and `depends_on` names its client field.

The reader checks the requested filename and file shape without reflecting on Actions or regenerating rules.
An absent name in the installed directory returns 404; a missing directory or invalid requested file returns
sanitized JSend 500. The runtime reads only one file, so it cannot tell an omitted form from an unknown name
or verify the whole generation's revision. Build-time `check` owns completeness and freshness. A malformed
name returns 400, and unsupported methods go through the existing router. Successful responses retain
`Cache-Control: no-store`, `X-Correlation-ID` and no session cookie.

On a rejected submission, PHP returns a detailed field message only if it occurs in that form's exported
rules and identifies one server rule on that field. Private or ambiguous errors, or errors when metadata is
unavailable, remain `Invalid value.`. The existing Formik adapter matches field paths and exact public
messages against its loaded form; other failures are shown at form level.

## From routed Actions to HTTP reads

![Account forms: routed Actions feed Common at build time; the HTTP adapter reads a private file for a GET or rejected submission.](validations/route-to-artifact.png)

Existing implementation at `967318f6b1da7070c70e77703f60f3a93aadb3fb`.
[Editable diagram](validations/route-to-artifact.py). Dotted arrows show data direction, not caller direction.

| Step | Source at that revision | What the source shows |
| --- | --- | --- |
| B1 | [API routes](../../config/routes/01-api-v1.php), [export command](../../scripts/validations.php) | The command loads the actual Slim route file and extracts the Action classes from the route collector. |
| B2–B3 | [export command](../../scripts/validations.php), [Common lock](../../composer.lock), [Common v2.1.0 exporter contract](https://github.com/johnnickell/fight-common/blob/v2.1.0/docs/validation.md#exporting-form-metadata) | The CLI passes those classes to `ValidationExporter::export()` or `::check()`. Named declarations supply the public rules; `check()` compares the expected generation with the installed files without rewriting them. |
| Packaging | [Compose](../../compose.yaml), [PostgreSQL pilot](../../bin/backend-postgres-pilot.d/run.php) | PHP-FPM mounts the parent directory read-only. The pilot runs `check` in the selected web service, then copies the per-form files to private runner output. |
| H1 | [controller bindings](../../config/application/controller.php), [`PublicFormFiles::find()` and `readArtifact()`](../../src/Adapter/Validation/PublicFormFiles.php) | The shared reader takes the requested name, checks the private path and reads at most one file. It rejects invalid bytes before returning any fields. |
| H2a | [`ReadValidationAction::handle()`](../../src/Adapter/Http/Action/Api/V1/Validations/ReadValidationAction.php), [`ReadValidationResponder::respond()`](../../src/Adapter/Http/Responder/Api/V1/Validations/ReadValidationResponder.php) | The Action looks up the name from the GET route. The responder wraps a found form in JSend. A malformed name is 400, an unknown name is 404, and the existing error handler sanitizes artifact errors. |
| H2b | [`ApiInputValidation`](../../src/Adapter/Http/Middleware/Api/Validation/ApiInputValidation.php), [Formik adapter](../../packages/react/src/features/validation/usePublicForm.ts) | After server rules reject a submission, the middleware looks up public messages. Private, ambiguous or unavailable messages stay generic. Formik only uses matching published field feedback. |

This source trace omits successful submission and account state changes. It does not establish that the files
were packaged or served in a running deployment.
