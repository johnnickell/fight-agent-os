import assert from "node:assert/strict";
import { mkdtempSync, rmSync } from "node:fs";
import { tmpdir } from "node:os";
import { join } from "node:path";
import { test } from "node:test";
import { fileURLToPath } from "node:url";
import { DefaultResourceLoader, SettingsManager } from "@earendil-works/pi-coding-agent";

// Run cold file admission on its own, outside the Vitest workers that drive the scripted turns.
test("Pi loads the subagents file entrypoint and admits its Agent tool", { timeout: 30_000 }, async (t) => {
  const cwd = mkdtempSync(join(tmpdir(), "subagents-file-admission-"));
  t.after(() => rmSync(cwd, { recursive: true, force: true }));
  const entry = fileURLToPath(new URL("../src/index.ts", import.meta.url));
  const loader = new DefaultResourceLoader({
    cwd,
    agentDir: cwd,
    settingsManager: SettingsManager.inMemory(),
    additionalExtensionPaths: [entry],
    noSkills: true,
    noPromptTemplates: true,
    noThemes: true,
    noContextFiles: true,
  });
  await loader.reload();

  const { extensions, errors } = loader.getExtensions();
  assert.deepEqual(errors, []);
  assert.ok(extensions.find((extension) => extension.path === entry)?.tools.has("Agent"));
});
