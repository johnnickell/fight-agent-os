# Driving subagents from a trusted Pi extension

The `subagents:rpc:*` events and `globalThis[Symbol.for("pi-subagents:manager")]` registry are
in-process interfaces. The registry is registered by the main session's engine activation. RPC
handlers bind to their session's event bus. Do not use parent metadata or registry access as authority
to assign Fight stages.

## Trusted setup and settlement

Check the registry capability flags for `beforeSessionStart` and `boundRootSession`. Pass
`beforeSessionStart(session, signal)` when you need to check the actual child model or attach
session-specific state. The engine awaits this after constructing the session, but before binding
extensions and before prompting. The extension factories have already loaded. Setup is neither an
extension-admission hook nor an OS sandbox. Do not bind, prompt or dispose the session in the callback.

A throw makes the record fail before binding or prompting. Cancellation stops waiting for setup and
prevents a late callback from starting the worker; the callback itself must cooperate with its signal
to stop its own I/O. The spawn ID acknowledges intake, not setup or success. Read the record and await
its completion to distinguish a result, failure or cancellation. `onSessionCreated` is for post-bind
activity, not for establishing trust.

Programmatic spawns derive their parent from the active session, not from a caller-supplied root ID
or context object. A queued or suspended startup cannot attach to a replacement parent session.
With `requiredAgentFile`, callers can insist on one exact agent definition. With `evidenceOnly`,
they can request a fresh in-memory child with its own role text, no inherited history or memory,
and no tools, extensions, skills, retries or compaction. The caller still owns routing, request limits
and interpretation of settled results.
