# How fight-theme saves defaults

[One-time setup](../../../harness/pi/README.md#set-matching-gruvbox-defaults-on-macos)

![Existing fight-theme runtime sequence](save-defaults.png)

Existing implementation at `d5093d39a09c548db45b03a1d7f18ff2a2844bd4`.
[Editable diagram](save-defaults.py).

| Step | Source and responsibility |
|---|---|
| 1 | [`fight-theme.zsh`](https://github.com/johnnickell/fight-agent-os/blob/d5093d39a09c548db45b03a1d7f18ff2a2844bd4/harness/pi/agnoster/fight-theme.zsh#L1-L11) passes the active shell context and agnoster path through the installed launcher. |
| 2 | [`main` and `local_settings`](https://github.com/johnnickell/fight-agent-os/blob/d5093d39a09c548db45b03a1d7f18ff2a2844bd4/harness/pi/bin/fight-theme#L277-L322) prepare the local writes. [`apply`](https://github.com/johnnickell/fight-agent-os/blob/d5093d39a09c548db45b03a1d7f18ff2a2844bd4/harness/pi/bin/fight-theme#L223-L261) checks the preset and uses the iTerm2 SDK to verify and update the intended saved default profile. |
| 3–4 | [`apply` and `main`](https://github.com/johnnickell/fight-agent-os/blob/d5093d39a09c548db45b03a1d7f18ff2a2844bd4/harness/pi/bin/fight-theme#L263-L322) save and verify each local setting in order, then report the actual results without claiming rollback. |

The diagram shows the command path, not independent startup or override behavior. QA tested the profile
write and readback offline. Live iTerm2 evidence shows session rendering, not saved-profile changes,
inheritance by a new session, or persistence after relaunch.
