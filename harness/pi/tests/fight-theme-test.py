"""Run with the fight-theme venv: python -B harness/pi/tests/fight-theme-test.py."""

import asyncio
from contextlib import redirect_stderr, redirect_stdout
import hashlib
import io
import json
from pathlib import Path
import runpy
import shutil
from types import SimpleNamespace
import unittest
from unittest.mock import patch
from tempfile import TemporaryDirectory
from uuid import uuid4

import iterm2


ROOT = Path(__file__).resolve().parents[1]
COMMAND = runpy.run_path(str(ROOT / "bin/fight-theme"))


class Profile:
    def __init__(self):
        self.guid = str(uuid4())
        self.dynamic_profile_file_name = self.dynamic_profile_parent_name = None
        self.use_separate_colors_for_light_and_dark_mode = False
        self.colors = {}
        self.writes = 0
        self.partial = False

    async def async_set_color_preset(self, preset):
        self.writes += 1
        for color in preset.values:
            self.colors[color.key] = color
            if self.partial:
                raise OSError("disconnected during write")

    def get_color_with_key(self, key):
        return self.colors.get(key)


class FightThemeTest(unittest.TestCase):
    def setUp(self):
        home = Path(self.enterContext(TemporaryDirectory()))
        cfg = home / "cfg"
        (cfg / "fight-theme").mkdir(parents=True)
        self.herdr = home / "herdr.toml"
        self.herdr.write_text('[theme]\nname = "nord" # keep\n[ui]\nonboarding = false\n')
        self.agnoster = cfg / "fight-theme/agnoster"
        agent = home / "pi"
        (agent / "themes").mkdir(parents=True)
        for choice in COMMAND["PALETTES"]:
            shutil.copy(ROOT / "themes" / f"fight-{choice}.json", agent / "themes")
        self.pi = agent / "settings.json"
        self.pi.write_text('{"theme":"dark","quietStartup":true}\n')
        self.zshrc = home / ".zshrc"
        self.zshrc.write_text(f"source '{ROOT / 'agnoster/fight-theme.zsh'}' # fight-theme\n")
        self.profile = Profile()
        self.env = dict(HOME=str(home), ZDOTDIR=str(home), XDG_CONFIG_HOME=str(cfg),
                        HERDR_CONFIG_PATH=str(self.herdr), PI_CODING_AGENT_DIR=str(agent),
                        FIGHT_THEME_ITERM_PROFILE_GUID=self.profile.guid)
        self.enterContext(patch.dict("os.environ", self.env, clear=True))
        self.present = True
        self.presets = {}
        fingerprints = {}
        for palette, (herdr, _) in COMMAND["PALETTES"].items():
            rgb = 35 if palette.endswith("dark") else 230
            values = [iterm2.ColorPreset.Color(rgb, rgb, rgb, 255, iterm2.ColorSpace.SRGB, key)
                      for key in ("Background Color", "Ansi 0 Color")]
            self.presets[palette] = SimpleNamespace(values=values)
            colors = {v.key: COMMAND["components"](v) for v in values}
            fingerprints[palette] = herdr, hashlib.sha256(json.dumps(colors, sort_keys=True).encode()).hexdigest()
        self.enterContext(patch.dict(COMMAND["PALETTES"], fingerprints))
        self.enterContext(patch.object(iterm2.Profile, "async_get_default", self.get_profile))
        self.enterContext(patch.object(iterm2.ColorPreset, "async_get_list", self.preset_list))
        self.enterContext(patch.object(iterm2.ColorPreset, "async_get", self.get_preset))
        self.enterContext(patch.object(iterm2.preferences, "async_get_preference", return_value=False))
        self.enterContext(patch.object(iterm2, "Connection", return_value=self))

    async def get_profile(self, _connection):
        return self.profile

    async def preset_list(self, _connection):
        return list(self.presets) if self.present else []

    async def get_preset(self, _connection, name):
        return self.presets[name]

    def run_until_complete(self, run, retry):
        return asyncio.run(run(self))

    def command(self, palette, socket=True):
        output = io.StringIO()
        with (patch.object(Path, "is_socket", return_value=socket), patch("sys.platform", "darwin"),
              patch("sys.argv", ["fight-theme", palette]), redirect_stdout(output), redirect_stderr(output)):
            try:
                status = COMMAND["main"]()
            except SystemExit as error:
                status = error.code
        return status, output.getvalue()

    def settings(self):
        return tuple(COMMAND["read_file"](p) for p in (self.herdr, self.agnoster, self.pi))

    def test_switch_and_repeat_preserve_unrelated_settings(self):
        dark = self.command("gruvbox-dark")
        self.assertEqual(0, dark[0], dark[1])
        dark_state = self.settings()
        light = self.command("gruvbox-light")
        self.assertEqual(0, light[0], light[1])
        self.assertEqual((b'[theme]\nname = "gruvbox-light" # keep\n[ui]\nonboarding = false\n',
                          b"gruvbox-light\n", {"theme": "fight-gruvbox-light", "quietStartup": True}),
                         (*self.settings()[:2], json.loads(self.pi.read_bytes())))
        self.assertEqual(0, self.command("gruvbox-dark")[0])
        self.assertEqual(dark_state, self.settings())
        self.assertEqual(0, self.command("gruvbox-dark")[0])
        self.assertEqual(dark_state, self.settings())
        self.assertEqual(3, self.profile.writes)

    def test_preflight_never_writes(self):
        initial = self.settings()
        for case, message in (("invalid", "invalid choice"), ("no socket", "enable its Python API"),
                              ("wrong profile", "not the default"), ("no preset", "import the matching"),
                              ("separate slots", "separate light/dark"), ("no hook", "install the Fight startup hook")):
            with self.subTest(case=case):
                if case == "no hook":
                    self.zshrc.unlink()
                self.profile.use_separate_colors_for_light_and_dark_mode = case == "separate slots"
                self.present = case != "no preset"
                guid = str(uuid4()) if case == "wrong profile" else self.profile.guid
                with patch.dict("os.environ", FIGHT_THEME_ITERM_PROFILE_GUID=guid):
                    status, output = self.command("invalid" if case == "invalid" else "gruvbox-light", case != "no socket")
                self.assertNotEqual(0, status)
                self.assertIn(message, output)
                self.assertEqual(initial, self.settings())
                self.assertEqual(0, self.profile.writes)

    def test_ambiguous_and_automatic_settings_are_not_overwritten(self):
        for path, contents, message in (
            (self.herdr, '[theme]\nname = "nord"\nname = "gruvbox"\n', "invalid TOML"),
            (self.herdr, '[theme]\nauto_switch = true\n', "turn off auto_switch"),
            (self.pi, '{"theme":"dark","theme":"light"}', "duplicate settings.json"),
            (self.pi, '{"theme":"light/dark"}', "not System or Automatic"),
        ):
            with self.subTest(contents=contents):
                previous = path.read_text()
                path.write_text(contents)
                initial = self.settings()
                status, output = self.command("gruvbox-light")
                self.assertNotEqual(0, status)
                self.assertIn(message, output)
                self.assertEqual(initial, self.settings())
                self.assertEqual(0, self.profile.writes)
                path.write_text(previous)

    def test_failed_preset_reports_partial_readback_and_stops(self):
        initial = self.settings()
        self.profile.partial = True
        status, output = self.command("gruvbox-dark")
        self.assertNotEqual(0, status)
        self.assertIn("iTerm2: did not match the selected or previous value on readback", output)
        self.assertIn("Herdr: not attempted", output)
        self.assertEqual(initial, self.settings())

    def test_file_failure_reports_preceding_success_and_stops(self):
        save = COMMAND["FileChange"].save

        def fail_on_agnoster(change):
            if change.name == "agnoster":
                raise PermissionError("write denied")
            return save(change)

        with patch.object(COMMAND["FileChange"], "save", fail_on_agnoster):
            status, output = self.command("gruvbox-dark")
        self.assertNotEqual(0, status)
        for text in ("iTerm2: verified (updated)", "Herdr: verified (updated)",
                     "agnoster: unchanged on readback", "Pi: not attempted", "No rollback"):
            self.assertIn(text, output)


if __name__ == "__main__":
    unittest.main()
