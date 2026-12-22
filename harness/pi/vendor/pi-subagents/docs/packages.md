# Shipping subagents in a Pi package

Declare agent Markdown in the package's manifest and include the files in the package archive:

```json
{"pi":{"subagents":{"agents":["./agents","!./agents/draft.md"]}}}
```

An entry can be a directory (scanned for `*.md` files, without descending into subdirectories), a
single `.md` file, or a `!` exclusion. Paths must stay inside the package. The top-level
`pi-subagents` key and the array form of either declaration are also accepted.

The engine reads packages selected in Pi's user settings and in trusted project settings. It loads
these definitions before the local agent files, so local files can replace them. Set `packageAgents`
in `subagents.json` to `false` to turn off package agent discovery, or to an allowlist of package
names or sources. The Fight package's own defaults are documented in [the subagent guide](../../../SUBAGENTS.md).
