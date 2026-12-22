# Fight's bundled Pi subagent engine

This is a maintained copy of [tintinweb/pi-subagents](https://github.com/tintinweb/pi-subagents),
version `0.23.1`, upstream commit `50460b5df6934c4237983a504808a04ee0f8a0a0`, under its original
[MIT license](LICENSE). Fight loads it once through `harness/pi/src/subagents-extension.ts`.

The engine runs ordinary and SDK-started agents, owns their sessions and results, and provides the
fleet view and live conversation viewer. See [Fight's subagent guide](../../SUBAGENTS.md) for the
supported profile and stream controls, [package agents](docs/packages.md) for agent discovery, and
the [SDK integration notes](docs/rpc.md) for the in-process contract.

## Maintained differences

- Fight supplies startup defaults and packaged agent definitions. File admission and trust checks
  still govern where agent definitions and extensions can load from.
- Fight adds trusted SDK setup before a worker prompts, session-scoped manager ownership, and
  settlement and shutdown hooks. Fight's coordinator owns Build, Sync and their checkout selection.
- The generic upstream workflow runner, scheduler, worktree allocator and recursive delegation are
  not included. Their old settings and agent options cannot restore them. Schema output and live
  progress remain part of the worker engine.
