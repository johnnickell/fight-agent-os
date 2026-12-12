"""Run with the fight-theme venv: python -B harness/pi/tests/fight-theme-test.py."""

import asyncio
from contextlib import chdir, redirect_stderr, redirect_stdout
import hashlib
import io
import json
import os
from pathlib import Path
import plistlib
import runpy
import shutil
import subprocess
import sys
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
        self.hook_line = f"source '{ROOT / 'agnoster/fight-theme.zsh'}' # fight-theme\n"
        self.zshrc.write_text("ZSH_THEME=agnoster\nbuild_prompt() { :; }\nprompt_dir() { :; }\n"
                              "PROMPT='$(build_prompt) '\n" + self.hook_line)
        self.profile = Profile()
        bin_dir = home / "bin"
        bin_dir.mkdir()
        (bin_dir / "fight-theme").symlink_to("/usr/bin/printenv")
        self.env = dict(HOME=str(home), ZDOTDIR=str(home), XDG_CONFIG_HOME=str(cfg),
                        PATH=f"{bin_dir}:/usr/bin:/bin", TERM="xterm-256color",
                        HERDR_CONFIG_PATH=str(self.herdr), PI_CODING_AGENT_DIR=str(agent),
                        FIGHT_THEME_ITERM_PROFILE_GUID=self.profile.guid)
        self.enterContext(patch.dict("os.environ", self.wrapper_env(), clear=True))
        self.present = True
        self.presets = {}
        fingerprints = {}
        # Only the original Gruvbox save-path tests use small synthetic imports.
        for palette, rgb in (("gruvbox-dark", 35), ("gruvbox-light", 230)):
            herdr, _ = COMMAND["PALETTES"][palette]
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

    def imported_preset(self, palette):
        result = subprocess.run([sys.executable, str(ROOT / "bin/fight-theme"), "--print-iterm-preset", palette],
                                check=True, capture_output=True, timeout=10)
        raw = plistlib.loads(result.stdout)
        self.assertEqual(26, len(raw))
        return SimpleNamespace(values=[iterm2.ColorPreset.Color(
            *(entry[f"{component} Component"] * 255 for component in ("Red", "Green", "Blue", "Alpha")),
            iterm2.ColorSpace(entry["Color Space"]), key) for key, entry in raw.items()])

    def settings(self):
        return tuple(COMMAND["read_file"](p) for p in (self.herdr, self.agnoster, self.pi))

    def test_switch_and_repeat_preserve_unrelated_symlinked_settings(self):
        for path in (self.herdr, self.agnoster, self.pi):
            destination = path.with_suffix(".dotfile")
            if path.exists():
                path.rename(destination)
            path.symlink_to(destination)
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
        self.assertTrue(all(path.is_symlink() for path in (self.herdr, self.agnoster, self.pi)))

    def test_generated_presets_select_all_fifteen_palettes_and_load_the_matching_hook(self):
        names = ("catppuccin", "catppuccin-latte", "tokyo-night", "tokyo-night-day", "dracula", "nord",
                 "one-dark", "one-light", "solarized", "solarized-light", "kanagawa", "kanagawa-lotus",
                 "rose-pine", "rose-pine-dawn", "vesper")
        self.assertEqual(set(names) | {"gruvbox-dark", "gruvbox-light"}, set(COMMAND["PALETTES"]))
        fingerprints = set()
        for palette in names:
            with self.subTest(palette=palette):
                self.presets[palette] = self.imported_preset(palette)
                status, output = self.command(palette)
                self.assertEqual(0, status, output)
                self.assertIn(f'name = "{palette}" # keep'.encode(), self.herdr.read_bytes())
                self.assertEqual(f"{palette}\n", self.agnoster.read_text())
                self.assertEqual(f"fight-{palette}", json.loads(self.pi.read_bytes())["theme"])
                prompt = 'print -r -- "$AGNOSTER_DIR_BG/$AGNOSTER_DIR_FG"'
                loaded = self.zsh(prompt)
                direct = self.zsh(f"source '{ROOT / 'agnoster' / f'fight-{palette}.zsh'}'; {prompt}")
                self.assertEqual(0, loaded.returncode, loaded.stderr)
                self.assertRegex(loaded.stdout, r"^#[0-9a-f]{6}/#[0-9a-f]{6}\n$")
                self.assertEqual(direct.stdout, loaded.stdout)
                colors = self.presets[palette].values
                self.assertEqual({color.key: color for color in colors}, self.profile.colors)
                fingerprints.add(tuple((color.red, color.green, color.blue) for color in colors))
        self.assertEqual(15, self.profile.writes)
        self.assertEqual(15, len(fingerprints))

    def test_saved_dark_and_light_presets_use_distinct_ansi_black(self):
        # Fixed RGB samples from the qualified Fight assets, not calculated by the preset generator.
        for palette, expected in (
            ("tokyo-night", ("a9b1d6", "1a1b26", "c0caf5", "f7768e", "999eb8")),
            ("tokyo-night-day", ("46527f", "e1e2e7", "2e509f", "a21c43", "4d5372")),
        ):
            with self.subTest(palette=palette):
                self.presets[palette] = self.imported_preset(palette)
                status, output = self.command(palette)
                self.assertEqual(0, status, output)
                keys = ("Ansi 0 Color", "Background Color", "Foreground Color", "Ansi 1 Color", "Ansi 8 Color")
                for key, hex_rgb in zip(keys, expected):
                    with self.subTest(color=key):
                        color = self.profile.colors[key]
                        self.assertEqual((*bytes.fromhex(hex_rgb), 255),
                                         tuple(round(n) for n in (color.red, color.green, color.blue, color.alpha)))
                        self.assertEqual(iterm2.ColorSpace.SRGB, color.color_space)

    def test_new_palette_refuses_missing_mismatched_or_ambiguous_presets_without_writes(self):
        palette = "tokyo-night-day"
        initial = self.settings()
        # Import a different palette under the right name; a name match alone must not pass.
        self.presets[palette] = self.imported_preset("tokyo-night")
        cases = (([], "import the matching"), ([palette], "does not match the full preset"),
                 ([palette, palette], "more than one preset"))
        for names, message in cases:
            with self.subTest(names=names), patch.object(iterm2.ColorPreset, "async_get_list", return_value=names):
                status, output = self.command(palette)
                self.assertEqual(1, status, output)
                self.assertIn(message, output)
                self.assertEqual(initial, self.settings())
                self.assertEqual({}, self.profile.colors)
                self.assertEqual(0, self.profile.writes)

    def test_agnoster_cannot_overwrite_either_pi_theme_on_switch_or_repeat(self):
        themes = tuple(sorted((self.pi.parent / "themes").glob("*.json")))
        originals = tuple(path.read_bytes() for path in themes)
        for palette in ("gruvbox-light", "gruvbox-dark"):
            for theme, original in zip(themes, originals):
                with self.subTest(palette=palette, theme=theme.name):
                    dark = self.command("gruvbox-dark")
                    self.assertEqual(0, dark[0], dark[1])
                    self.agnoster.unlink()
                    self.agnoster.symlink_to(theme)
                    before = self.settings()
                    writes = self.profile.writes
                    try:
                        status, output = self.command(palette)
                        self.assertEqual(1, status, output)
                        self.assertIn("agnoster", output)
                        self.assertIn(str(theme), output)
                        self.assertEqual(before, self.settings())
                        self.assertEqual(originals, tuple(path.read_bytes() for path in themes))
                        self.assertEqual(writes, self.profile.writes)
                    finally:
                        self.agnoster.unlink()
                        if theme.read_bytes() != original:
                            theme.write_bytes(original)

    def test_agnoster_preserves_startup_files_and_package_inputs(self):
        root = self.zshrc.parent / "fight"
        for directory in ("agnoster", "themes"):
            shutil.copytree(ROOT / directory, root / directory)
        entrypoint = root / "bin/fight-theme"
        entrypoint.parent.mkdir()
        shutil.copyfile(ROOT / "bin/fight-theme", entrypoint)
        hook = root / "agnoster/fight-theme.zsh"
        self.zshrc.write_text(self.zshrc.read_text().replace(str(ROOT), str(root)))
        inputs = (self.zshrc, hook, root / "agnoster/fight-gruvbox-dark.zsh",
                  root / "agnoster/fight-gruvbox-light.zsh", root / "themes/fight-gruvbox-light.json", entrypoint)
        with (patch.dict(COMMAND["main"].__globals__, ROOT=root, __file__=str(entrypoint)),
              patch.dict("os.environ", self.wrapper_env(), clear=True)):
            for path in inputs:
                with self.subTest(path=path.name):
                    self.agnoster.unlink(missing_ok=True)
                    self.agnoster.symlink_to(path)
                    before = self.settings()
                    contents = path.read_bytes()
                    try:
                        status, output = self.command("gruvbox-light")
                        self.assertEqual(1, status, output)
                        self.assertIn(str(path), output)
                        self.assertEqual(before, self.settings())
                        self.assertEqual(contents, path.read_bytes())
                        self.assertEqual(0, self.profile.writes)
                    finally:
                        if path.read_bytes() != contents:
                            path.write_bytes(contents)

    def test_agnoster_alias_preserves_launcher_and_effective_zshenv(self):
        home = self.zshrc.parent
        startup = home / "startup"
        startup.mkdir()
        self.zshrc.rename(startup / ".zshrc")
        del self.env["ZDOTDIR"]
        zshenv = home / ".zshenv"
        launcher = home / ".local/bin/fight-theme"
        launcher.parent.mkdir(parents=True)
        self.env["PATH"] = f"{launcher.parent}:/usr/bin:/bin"
        for target in (launcher, zshenv):
            with self.subTest(target=target.name):
                launcher.write_text("#!/bin/sh\nexec /usr/bin/printenv \"$@\"\n")
                launcher.chmod(0o700)
                zshenv.write_text('ZDOTDIR="$HOME/startup"\n')
                self.agnoster.unlink(missing_ok=True)
                self.agnoster.symlink_to(target)
                before = self.settings()
                passed = self.wrapper_env()
                with patch.dict("os.environ", passed, clear=True):
                    status, output = self.command("gruvbox-light")
                self.assertEqual(1, status, output)
                self.assertIn(f"overlaps required file {target}", output)
                self.assertEqual(before, self.settings())
                self.assertEqual(0, self.profile.writes)
                fresh = self.wrapper_env()
                self.assertEqual(passed["FIGHT_THEME_AGNOSTER_HOOK"], fresh["FIGHT_THEME_AGNOSTER_HOOK"])
                self.assertEqual(str(startup), fresh["ZDOTDIR"])

    def test_herdr_cannot_overwrite_zshenv(self):
        home = self.zshrc.parent
        startup = home / "startup"
        startup.mkdir()
        dark = self.command("gruvbox-dark")
        self.assertEqual(0, dark[0], dark[1])
        self.zshrc.rename(startup / ".zshrc")
        alias = home / "override.toml"
        self.env["HERDR_CONFIG_PATH"] = str(alias)
        for directory in (home, startup):
            with self.subTest(directory=directory):
                if directory == home:
                    del self.env["ZDOTDIR"]
                else:
                    self.env["ZDOTDIR"] = str(startup)
                zshenv = directory / ".zshenv"
                zshenv.write_text(f'ZDOTDIR="{startup}"\n')
                alias.symlink_to(zshenv)
                paths = (zshenv, startup / ".zshrc", self.herdr, self.agnoster, self.pi)
                before = tuple(path.read_bytes() for path in paths)
                writes = self.profile.writes
                try:
                    with patch.dict("os.environ", self.wrapper_env(), clear=True):
                        status, output = self.command("gruvbox-light")
                    self.assertEqual(1, status, output)
                    self.assertIn(f"Herdr: settings file {alias} overlaps required file {zshenv}", output)
                    self.assertTrue(all(f"{name}: not attempted" in output
                                        for name in ("iTerm2", "Herdr", "agnoster", "Pi")))
                    self.assertEqual(before, tuple(path.read_bytes() for path in paths))
                    self.assertEqual(writes, self.profile.writes)
                    fresh = self.zsh('printf "%s/%s\\n" "$AGNOSTER_DIR_BG" "$AGNOSTER_DIR_FG"')
                    self.assertEqual(0, fresh.returncode)
                    self.assertEqual("", fresh.stderr)
                    self.assertEqual("#83a598/#282828\n", fresh.stdout)
                finally:
                    alias.unlink()
                    zshenv.unlink()

    def test_pi_cannot_overwrite_a_startup_file_that_parses_as_json(self):
        zlogout = self.zshrc.with_name(".zlogout")
        zlogout.write_bytes(self.pi.read_bytes())
        self.pi.unlink()
        self.pi.symlink_to(zlogout)
        before = self.settings()
        status, output = self.command("gruvbox-light")
        self.assertEqual(1, status, output)
        self.assertIn(f"Pi: settings file {self.pi} overlaps required file {zlogout}", output)
        self.assertEqual(before, self.settings())
        self.assertEqual(0, self.profile.writes)

    def test_agnoster_cannot_create_a_startup_file_through_a_dangling_link(self):
        zprofile = self.zshrc.with_name(".zprofile")
        self.agnoster.symlink_to(zprofile)
        before = self.settings()
        status, output = self.command("gruvbox-light")
        self.assertEqual(1, status, output)
        self.assertIn(f"agnoster: settings file {self.agnoster} overlaps required file {zprofile}", output)
        self.assertEqual(before, self.settings())
        self.assertTrue(self.agnoster.is_symlink())
        self.assertFalse(zprofile.exists())
        self.assertEqual(0, self.profile.writes)

    def test_agnoster_refuses_unrecognized_selection_bytes(self):
        for contents in (b"", b"gruvbox-dark", b"gruvbox-dark\nunrelated\n", b"\xff\n"):
            with self.subTest(contents=contents):
                self.agnoster.write_bytes(contents)
                before = self.settings()
                status, output = self.command("gruvbox-light")
                self.assertEqual(1, status, output)
                self.assertIn("not a Fight selection file", output)
                self.assertEqual(before, self.settings())
                self.assertEqual(0, self.profile.writes)

    def test_case_variant_settings_cannot_share_a_destination(self):
        self.agnoster.write_text('[theme]\nname = "nord"\n')
        alias = self.agnoster.with_name("AGNOSTER")
        if not alias.exists():
            self.skipTest("test volume distinguishes case variants")
        for exists in (True, False):
            with self.subTest(exists=exists), patch.dict("os.environ", HERDR_CONFIG_PATH=str(alias)):
                if not exists:
                    self.agnoster.unlink()
                before = self.settings()
                writes = self.profile.writes
                status, output = self.command("gruvbox-light")
                self.assertEqual(1, status, output)
                self.assertIn("Herdr", output)
                self.assertIn("agnoster", output)
                self.assertEqual(before, self.settings())
                self.assertEqual(writes, self.profile.writes)

    def zsh(self, command, **env):
        return subprocess.run(["/bin/zsh", "-ic", command], cwd=self.zshrc.parent,
                              env={**self.env, **env}, capture_output=True, text=True, timeout=10)

    def wrapper_env(self, command="fight-theme", **env):
        shell = self.zsh(command, **env)
        self.assertEqual(0, shell.returncode, shell.stdout + shell.stderr)
        return dict(line.split("=", 1) for line in shell.stdout.splitlines())

    def test_agnoster_uses_the_path_loaded_by_zsh_not_herdr_process_xdg(self):
        home = self.zshrc.parent
        startup = self.zshrc.read_text()
        locations = (home / ".config", home / "cfg", home / "later")
        herdr = [root / "herdr/config.toml" for root in locations]
        agnoster = [root / "fight-theme/agnoster" for root in locations]
        paths = (*herdr, *agnoster, self.herdr, self.pi)
        colors = 'printf "%s/%s\\n" "$AGNOSTER_DIR_BG" "$AGNOSTER_DIR_FG"'
        for label, assignment, invoke, herdr_index in (
            ("relative", "XDG_CONFIG_HOME=cfg", "fight-theme", None),
            ("absolute", 'XDG_CONFIG_HOME="$HOME/cfg"', "fight-theme", 0),
            ("changed after startup", 'XDG_CONFIG_HOME="$HOME/cfg"',
             'export XDG_CONFIG_HOME="$HOME/later"; fight-theme', 2),
        ):
            with self.subTest(label=label):
                for path in (*herdr, *agnoster):
                    path.parent.mkdir(parents=True, exist_ok=True)
                    path.write_text('[theme]\nname = "nord"\n' if path in herdr else "gruvbox-dark\n")
                self.zshrc.write_text(f"unset XDG_CONFIG_HOME HERDR_CONFIG_PATH\n{assignment}\n{startup}")
                before = tuple(path.read_bytes() for path in paths)
                writes = self.profile.writes
                passed = self.wrapper_env(invoke)
                self.assertEqual(str(home / "later") if herdr_index == 2 else None, passed.get("XDG_CONFIG_HOME"))
                with patch.dict("os.environ", passed, clear=True):
                    status, output = self.command("gruvbox-light")
                if herdr_index is None:
                    self.assertEqual(1, status, output)
                    self.assertIn("agnoster: XDG_CONFIG_HOME must be an absolute directory", output)
                    self.assertEqual(before, tuple(path.read_bytes() for path in paths))
                    self.assertEqual(writes, self.profile.writes)
                else:
                    self.assertEqual(0, status, output)
                    self.assertEqual([b'[theme]\nname = "gruvbox-light"\n' if i == herdr_index else before[i]
                                      for i in range(3)], [path.read_bytes() for path in herdr])
                    self.assertEqual(["gruvbox-dark\n", "gruvbox-light\n", "gruvbox-dark\n"],
                                     [path.read_text() for path in agnoster])
                    shell = self.zsh(colors)
                    self.assertEqual(0, shell.returncode, shell.stderr)
                    self.assertEqual("#076678/#fbf1c7\n", shell.stdout)

    def test_pi_package_declaration_does_not_replace_copied_themes(self):
        shutil.rmtree(self.pi.parent / "themes")
        self.pi.write_text(json.dumps({"theme": "dark", "packages": [str(ROOT)]}))
        initial = self.settings()
        status, output = self.command("gruvbox-light")
        self.assertEqual(1, status, output)
        self.assertIn("Pi: copy the matching Fight theme", output)
        self.assertEqual(initial, self.settings())
        self.assertEqual(0, self.profile.writes)

    def test_inactive_agnoster_hook_never_allows_writes(self):
        initial = self.settings()
        for startup in ("ZSH_THEME=robbyrussell\n", "ZSH_THEME=agnoster\n"):
            with self.subTest(startup=startup):
                self.zshrc.write_text(startup + self.hook_line)
                shell = self.zsh("fight-theme FIGHT_THEME_AGNOSTER_HOOK")
                self.assertEqual(1, shell.returncode, shell.stdout + shell.stderr)
                self.assertEqual("", shell.stdout)
                with patch.dict("os.environ", FIGHT_THEME_AGNOSTER_HOOK=shell.stdout.strip()):
                    status, output = self.command("gruvbox-light")
                self.assertEqual(1, status, output)
                self.assertIn("agnoster: open a new interactive zsh", output)
                self.assertEqual(initial, self.settings())
                self.assertEqual(0, self.profile.writes)

    def test_empty_xdg_uses_zsh_default_but_relative_xdg_is_refused(self):
        default = self.zshrc.parent / ".config/fight-theme/agnoster"
        default.parent.mkdir(parents=True)
        initial = self.settings()
        with patch.dict("os.environ", XDG_CONFIG_HOME="relative"):
            status, output = self.command("gruvbox-light")
        self.assertEqual(1, status, output)
        self.assertIn("XDG_CONFIG_HOME must be an absolute directory", output)
        self.assertEqual(initial, self.settings())
        self.assertEqual(0, self.profile.writes)
        with patch.dict("os.environ", self.wrapper_env(XDG_CONFIG_HOME=""), clear=True):
            status, output = self.command("gruvbox-light")
        self.assertEqual(0, status, output)
        self.assertIn(b'name = "gruvbox-light"', self.herdr.read_bytes())
        self.assertIsNone(COMMAND["read_file"](self.agnoster))
        self.assertEqual(b"gruvbox-light\n", default.read_bytes())
        shell = self.zsh('printf "%s/%s\\n" "$AGNOSTER_DIR_BG" "$AGNOSTER_DIR_FG"', XDG_CONFIG_HOME="")
        self.assertEqual(0, shell.returncode, shell.stderr)
        self.assertEqual("#076678/#fbf1c7\n", shell.stdout)

    def test_empty_xdg_without_absolute_herdr_override_never_writes(self):
        home = self.zshrc.parent
        agnoster = home / ".config/fight-theme/agnoster"
        agnoster.parent.mkdir(parents=True)
        home_config = home / ".config/herdr/config.toml"
        cwd_config = home / "launch/herdr/config.toml"
        for config in (home_config, cwd_config):
            config.parent.mkdir(parents=True)
            config.write_text('[theme]\nname = "nord"\n')
        paths = (home_config, cwd_config, agnoster, self.pi)
        initial = tuple(map(COMMAND["read_file"], paths))
        for override in (None, "", "herdr/config.toml"):
            with self.subTest(override=override), chdir(cwd_config.parent.parent), patch.dict("os.environ"):
                os.environ["XDG_CONFIG_HOME"] = ""
                if override is None:
                    del os.environ["HERDR_CONFIG_PATH"]
                else:
                    os.environ["HERDR_CONFIG_PATH"] = override
                status, output = self.command("gruvbox-light")
                self.assertEqual(1, status, output)
                message = ("unset XDG_CONFIG_HOME or set an absolute HERDR_CONFIG_PATH" if override is None
                           else "HERDR_CONFIG_PATH must be an absolute file path")
                self.assertIn(message, output)
                self.assertEqual(initial, tuple(map(COMMAND["read_file"], paths)))
                self.assertEqual(0, self.profile.writes)

    def test_herdr_override_must_be_absolute_even_with_normal_xdg(self):
        home = self.zshrc.parent
        home_agnoster = home / ".config/fight-theme/agnoster"
        home_agnoster.parent.mkdir(parents=True)
        launch_configs = [home / folder / "herdr.toml" for folder in ("launch-a", "launch-b")]
        for config in launch_configs:
            config.parent.mkdir()
            config.write_bytes(self.herdr.read_bytes())
        paths = (*launch_configs, self.herdr, self.agnoster, home_agnoster, self.pi)
        initial = tuple(map(COMMAND["read_file"], paths))
        for xdg in (None, self.env["XDG_CONFIG_HOME"]):
            for override in ("", "herdr.toml"):
                with self.subTest(xdg=xdg, override=override), chdir(launch_configs[0].parent), patch.dict("os.environ"):
                    if xdg is None:
                        del os.environ["XDG_CONFIG_HOME"]
                    os.environ["HERDR_CONFIG_PATH"] = override
                    status, output = self.command("gruvbox-light")
                    self.assertEqual(1, status, output)
                    self.assertIn("HERDR_CONFIG_PATH must be an absolute file path", output)
                    self.assertEqual(initial, tuple(map(COMMAND["read_file"], paths)))
                    self.assertEqual(0, self.profile.writes)

    def test_relative_pi_override_never_writes(self):
        home = self.zshrc.parent
        launches = (home / "launch-a", home / "launch-b")
        for cwd in launches:
            shutil.copytree(self.pi.parent, cwd / "pi")
        candidates = [cwd / "pi/settings.json" for cwd in launches]
        initial = self.settings(), [path.read_bytes() for path in candidates]
        with chdir(launches[0]), patch.dict("os.environ", PI_CODING_AGENT_DIR="pi"):
            status, output = self.command("gruvbox-light")
        self.assertEqual(1, status, output)
        self.assertIn("PI_CODING_AGENT_DIR must be an absolute directory", output)
        self.assertEqual(initial, (self.settings(), [path.read_bytes() for path in candidates]))
        self.assertEqual(0, self.profile.writes)

    def test_unset_or_empty_pi_override_uses_home_default(self):
        agent = self.zshrc.parent / ".pi/agent"
        shutil.copytree(self.pi.parent, agent)
        previous_override = self.pi.read_bytes()
        for value, palette in ((None, "gruvbox-light"), ("", "gruvbox-dark")):
            with self.subTest(value=value), patch.dict("os.environ"):
                if value is None:
                    del os.environ["PI_CODING_AGENT_DIR"]
                else:
                    os.environ["PI_CODING_AGENT_DIR"] = value
                status, output = self.command(palette)
                self.assertEqual(0, status, output)
                self.assertEqual({"theme": f"fight-{palette}", "quietStartup": True},
                                 json.loads((agent / "settings.json").read_bytes()))
                self.assertEqual(previous_override, self.pi.read_bytes())

    def test_relative_zdotdir_never_writes_even_if_hook_is_active(self):
        home = self.zshrc.parent
        (home / "startup").mkdir()
        shutil.copy(self.zshrc, home / "startup/.zshrc")
        initial = self.settings()
        for exported in (True, False):
            with self.subTest(exported=exported), chdir(home), patch.dict("os.environ"):
                env = dict(self.env)
                if exported:
                    env["ZDOTDIR"] = "startup"
                else:
                    del env["ZDOTDIR"]
                    (home / ".zshenv").write_text('ZDOTDIR=startup\n')
                # Use what the wrapper actually exports, so a shell-local ZDOTDIR cannot be missed.
                del os.environ["ZDOTDIR"]
                shell = subprocess.run(["/bin/zsh", "-ic", "fight-theme"], cwd=home, env=env,
                                       capture_output=True, text=True, timeout=10, check=True)
                passed = dict(line.split("=", 1) for line in shell.stdout.splitlines())
                with patch.dict("os.environ", passed):
                    status, output = self.command("gruvbox-light")
                self.assertEqual(1, status, output)
                self.assertIn("ZDOTDIR must be an absolute directory", output)
                self.assertEqual(initial, self.settings())
                self.assertEqual(0, self.profile.writes)

    def test_without_herdr_override_uses_config_directory(self):
        cfg = self.agnoster.parent.parent
        home_cfg = self.zshrc.parent / ".config"
        for root in (cfg, home_cfg):
            config = root / "herdr/config.toml"
            config.parent.mkdir(parents=True)
            config.write_bytes(self.herdr.read_bytes())
            agnoster = root / "fight-theme/agnoster"
            agnoster.parent.mkdir(exist_ok=True)
            if root == home_cfg:
                self.zshrc.write_text("unset XDG_CONFIG_HOME\n" + self.zshrc.read_text())
            passed = self.wrapper_env("unset HERDR_CONFIG_PATH; fight-theme")
            with self.subTest(root=root), patch.dict("os.environ", passed, clear=True):
                status, output = self.command("gruvbox-light")
                self.assertEqual(0, status, output)
                self.assertIn(b'name = "gruvbox-light"', config.read_bytes())
                self.assertIn(b'name = "nord"', self.herdr.read_bytes())
                self.assertEqual(b"gruvbox-light\n", agnoster.read_bytes())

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

    def test_herdr_and_pi_reject_links_to_non_config_data(self):
        unrelated = self.zshrc.parent / "unrelated"
        contents = b"#!/bin/sh\nprintf '%s\\n' unrelated\n"
        unrelated.write_bytes(contents)
        for path, message in ((self.herdr, "invalid TOML"), (self.pi, "invalid or duplicate settings.json")):
            with self.subTest(path=path.name):
                original = path.read_bytes()
                path.unlink()
                path.symlink_to(unrelated)
                try:
                    before = self.settings()
                    status, output = self.command("gruvbox-light")
                    self.assertEqual(1, status, output)
                    self.assertIn(message, output)
                    self.assertEqual(before, self.settings())
                    self.assertEqual(contents, unrelated.read_bytes())
                    self.assertEqual(0, self.profile.writes)
                finally:
                    path.unlink()
                    path.write_bytes(original)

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
