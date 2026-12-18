# Save Fight theme defaults

![The theme command saves separate Pi and agnoster defaults for new sessions](save-defaults.png)

**Existing implementation source: `17838e1e818b99fedbb8e3c2935c11526f6abadb`.** The repair does not change
these runtime paths. [Editable Python](save-defaults.py); render with
`./bin/diagrams render docs/engineering/fight-theme/save-defaults.py`.

**Legend:** dotted arrows show runtime reads or writes. 1–2 is the save order; the two reads occur separately
when new sessions start.

| Arrow | Source at the revision above | What happens |
|---|---|---|
| Before either save | [`local_settings` and `main`](../../../harness/pi/bin/fight-theme) | Validate the choice, matching Pi theme, both destinations and both snapshots. A failed preflight writes neither setting. |
| 1. Save agnoster | [`local_settings` and `FileChange.save`](../../../harness/pi/bin/fight-theme) | Save and verify the palette name first. If this step fails, the command does not start the Pi save. |
| 2. Save Pi | [`main` and `pi_theme`](../../../harness/pi/bin/fight-theme) | Save and verify the Pi theme setting without changing other JSON values. The command stops on the first failure and does not roll back a completed write. |
| Read at startup | [Pi settings and palette setup](../../../harness/pi/README.md#save-matching-pi-and-agnoster-themes), [agnoster startup hook](../../../harness/pi/agnoster/fight-theme.zsh) | Pi reads the saved theme name; a new interactive agnoster shell reads its selection as data and loads the matching palette asset. |

The view covers saving defaults and reading them in new sessions. It omits temporary-file mechanics and does
not imply the two saves are atomic together. It does not depict changes to running sessions, terminal profiles
or multiplexer settings. The source trace is not a runtime result. Retrieve exact files with `git show REVISION:PATH`.
See [TASK-00792](../../../planning/tasks/00792-TASK.md) for the scope and recorded checks. The earlier four-target flow
is [historical evidence](https://github.com/johnnickell/fight-agent-os/blob/1039cb9b71be27378d9a020bb8a2799cfb6ce1d2/docs/engineering/fight-theme/README.md).
