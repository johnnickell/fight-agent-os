#!/usr/bin/env python3
"""Exercise the theme command and zsh hook using only disposable settings."""

import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
from tempfile import TemporaryDirectory
import unittest

ROOT = Path(__file__).resolve().parents[1]
COMMAND = ROOT / "bin/fight-theme"
PALETTES = {p.stem.removeprefix("fight-") for p in (ROOT / "themes").glob("fight-*.json")}


class FightThemeTest(unittest.TestCase):
    def setUp(self):
        temp = TemporaryDirectory()
        self.addCleanup(temp.cleanup)
        self.home = Path(temp.name)
        self.agent = self.home / "agent"
        shutil.copytree(ROOT / "themes", self.agent / "themes")
        self.settings = self.agent / "settings.json"
        self.settings.write_text('{"unrelated":true}\n')
        self.xdg = self.home / "config"
        self.selection = self.xdg / "fight-theme/agnoster"
        self.selection.parent.mkdir(parents=True)
        self.env = {"HOME": str(self.home), "PI_CODING_AGENT_DIR": str(self.agent),
                    "XDG_CONFIG_HOME": str(self.xdg), "PATH": f"{ROOT / 'bin'}:{Path(sys.executable).parent}:{os.defpath}"}

    def save(self, name):
        return subprocess.run([sys.executable, COMMAND, name], env=self.env, capture_output=True, text=True)

    def test_all_shipped_palettes_and_invalid_input(self):
        self.assertEqual(len(PALETTES), 17)
        self.assertEqual(PALETTES, {p.stem.removeprefix("fight-") for p in (ROOT / "agnoster").glob("fight-*.zsh")
                                   if p.name != "fight-theme.zsh"})
        for palette in sorted(PALETTES):
            with self.subTest(palette=palette):
                result = self.save(palette)
                self.assertEqual(result.returncode, 0, result.stderr)
                self.assertEqual(json.loads(self.settings.read_text()), {"theme": f"fight-{palette}", "unrelated": True})
                self.assertEqual(self.selection.read_text(), f"{palette}\n")
        before = self.settings.read_bytes(), self.selection.read_bytes()
        self.assertEqual(self.save("unknown").returncode, 2)
        self.assertEqual((self.settings.read_bytes(), self.selection.read_bytes()), before)

    def test_preflight_failure_preserves_both_destinations(self):
        self.selection.write_text("nord\n")
        for saved in ('{"theme":"old","theme":"duplicate"}', '["not-an-object"]'):
            with self.subTest(saved=saved):
                self.settings.write_text(saved)
                self.assertEqual(self.save("vesper").returncode, 1)
                self.assertEqual(self.settings.read_text(), saved)
                self.assertEqual(self.selection.read_text(), "nord\n")
        self.settings.write_text('{}')
        self.selection.write_text('not a palette\n')
        self.assertEqual(self.save("vesper").returncode, 1)
        self.assertEqual(self.settings.read_text(), '{}')
        self.assertEqual(self.selection.read_text(), 'not a palette\n')

    def test_selection_cannot_overwrite_a_startup_file(self):
        startup = self.home / ".zshenv"
        self.selection.symlink_to(startup)
        result = self.save("nord")
        self.assertEqual(result.returncode, 1)
        self.assertIn("overlaps", result.stderr)
        self.assertFalse(startup.exists())
        self.assertEqual(self.settings.read_text(), '{"unrelated":true}\n')

    @unittest.skipUnless(shutil.which("zsh"), "zsh is required for interactive hook coverage")
    def test_interactive_hook_loads_saved_palette_and_keeps_its_startup_path(self):
        self.selection.write_text("tokyo-night-day\n")
        shell = '''
          ZSH_THEME=agnoster
          PROMPT='$(build_prompt)'
          build_prompt() { :; }
          prompt_dir() { :; }
          source "$1/agnoster/fight-theme.zsh"
          selected=$AGNOSTER_DIR_BG
          source "$1/agnoster/fight-tokyo-night-day.zsh"
          [[ -n $selected && $selected == $AGNOSTER_DIR_BG ]] || exit 21
          export XDG_CONFIG_HOME="$HOME/other-config"
          fight-theme tokyo-night
        '''
        result = subprocess.run(["zsh", "-fic", shell, "fixture", ROOT], env=self.env, capture_output=True, text=True)
        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)
        self.assertEqual(self.selection.read_text(), "tokyo-night\n")
        self.assertFalse((self.home / "other-config").exists())


if __name__ == "__main__":
    unittest.main()
