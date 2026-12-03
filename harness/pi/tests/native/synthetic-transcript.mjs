// Offline qualification only. This file is not packaged, and no runtime imports it.
import { createHash, randomBytes, randomUUID } from 'node:crypto';
import { appendFileSync, closeSync, constants, existsSync, fstatSync, lstatSync, mkdirSync, mkdtempSync, openSync, readFileSync, renameSync, rmSync, writeFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { privateDirectory, privateFile, sdkOutputLimit } from '../../src/observation/custody.mjs';
import { shareableSummaryParagraphs } from '../../src/observation/subagents.mjs';

const eligibility = (condition, code) => { if (!condition) throw new Error(code); };
const sha = bytes => createHash('sha256').update(bytes).digest('hex');
const bytes = value => JSON.stringify(value, null, 2) + '\n';
const save = (path, value) => writeFileSync(path, bytes(value), { flag: 'wx', mode: 0o600 });
const load = path => import(pathToFileURL(path));
const read = path => JSON.parse(readFileSync(path, 'utf8'));

// Model a grant in addition to owner-only OS permissions. This is not isolation
// from another process running as the same OS user, or managed authorization.
export function readTrial(root, { attempt, grant, audit, variant, now = Date.now }) {
  eligibility(lstatSync(root).isDirectory(), 'invalid-read');
  privateDirectory(root);
  eligibility(['full', 'gap'].includes(variant) && /^[A-Za-z0-9-]{1,80}$/.test(audit), 'invalid-read');
  const manifestPath = join(root, 'manifest.json');
  eligibility(existsSync(manifestPath), 'unfinished-write');
  privateFile(manifestPath);
  const manifest = read(manifestPath);
  const assigned = typeof grant === 'string' && sha(grant) === manifest.grantDigest;
  const time = now();
  const log = outcome => appendFileSync(join(root, 'reads.jsonl'), JSON.stringify({ attempt: manifest.attempt,
    reader: assigned ? manifest.reader : 'unassigned', audit, variant, time: new Date(time).toISOString(), outcome }) + '\n', { mode: 0o600 });
  if (!assigned || attempt !== manifest.attempt) { log('denied'); throw new Error('denied'); }
  if (time >= manifest.expires) { log('expired'); throw new Error('expired'); }
  const fd = openSync(join(root, `${variant}.json`), constants.O_RDONLY | constants.O_NOFOLLOW | constants.O_NONBLOCK);
  let body;
  try {
    const stat = fstatSync(fd);
    eligibility(stat.isFile() && stat.uid === process.getuid() && (stat.mode & 0o077) === 0, 'invalid-artifact');
    body = readFileSync(fd);
  } finally { closeSync(fd); }
  if (sha(body) !== manifest.digests[variant]) { log('digest-mismatch'); throw new Error('digest-mismatch'); }
  log('read');
  return body;
}

function capture(session, { credential, lookalike, attempt, expectedStatements }) {
  const rows = [], gaps = [];
  let turn = 0, settled = false;
  const add = (kind, fields, texts = []) => {
    const locations = [];
    const content = texts.map((value, i) => {
      if (value.includes(lookalike)) locations.push(i);
      return value.replaceAll(credential, '[credential omitted]');
    });
    rows.push({ event: rows.length + 1, turn, kind, ...fields, content, lookalikeTextIndexes: locations });
  };
  // Attach before the first turn; never backfill from session history or deltas.
  const unsubscribe = session.subscribe(event => {
    if (event.type === 'turn_start') { turn++; return; }
    if (event.type === 'agent_settled') { settled = true; return; }
    if (event.type !== 'message_end') return;
    const message = event.message;
    if (message.role === 'assistant') {
      let summary = false;
      for (const [partIndex, part] of message.content.entries()) {
        const paragraphs = shareableSummaryParagraphs(message.api, part);
        if (paragraphs.length) {
          summary = true;
          add('provider-summary', { partIndex, partCount: message.content.length }, paragraphs);
        }
        if (part.type === 'text') add('agent-statement', {}, [part.text]);
        // Include only the approved fixture tools' arguments, not diagnostics or replay metadata.
        if (part.type === 'toolCall') add('call', { callId: part.id, tool: part.name }, [JSON.stringify(part.arguments)]);
      }
      if (!summary) add('summary-absent', {});
      if (['aborted', 'error', 'length'].includes(message.stopReason)) gaps.push({ turn, reason: 'assistant-not-complete' });
    } else if (message.role === 'toolResult') {
      add('result', { callId: message.toolCallId, tool: message.toolName, error: message.isError },
        message.content.filter(part => part.type === 'text').map(part => part.text));
    }
  });
  return () => {
    unsubscribe();
    if (!settled) gaps.push({ reason: 'worker-did-not-settle' });
    for (const [index, expected] of expectedStatements.entries()) {
      const statementTurn = index + 1;
      const actual = rows.filter(row => row.kind === 'agent-statement' && row.turn === statementTurn).flatMap(row => row.content);
      if (actual.length < expected.length) gaps.push({ turn: statementTurn, reason: 'statement-event-missing' });
      else if (JSON.stringify(actual) !== JSON.stringify(expected)) gaps.push({ turn: statementTurn, reason: 'statement-event-mismatch' });
    }
    return { attempt, complete: gaps.length === 0, gaps, rows };
  };
}

function withoutStatementAtTurn(session, missingTurn) {
  return { subscribe(listener) {
    let turn = 0;
    return session.subscribe(event => {
      if (event.type === 'turn_start') turn++;
      if (turn === missingTurn && event.type === 'message_end' && event.message.role === 'assistant') {
        event = { ...event, message: { ...event.message, content: event.message.content.filter(part => part.type !== 'text') } };
      }
      listener(event);
    });
  } };
}

async function run(modules, root, fixturePath) {
  privateDirectory(root);
  const fixture = read(fixturePath);
  const { credential, lookalike, items, toolFiles, dropTurn } = fixture;
  eligibility(typeof credential === 'string' && credential.length > 12 && typeof lookalike === 'string' &&
    lookalike.length > 0 && !lookalike.includes(credential) && items.length === 4 && toolFiles.length === 2, 'invalid-fixture');
  const toolCalls = items.flat().filter(item => item.type === 'function_call');
  eligibility(items.flat().every(item => ['message', 'reasoning', 'function_call'].includes(item.type)) &&
    toolCalls.length === 3 && toolCalls.slice(0, 2).every((item, i) => item.name === 'read' &&
      item.arguments === JSON.stringify({ path: `check-${i}.txt` })) && toolCalls[2].name === 'bash' &&
    /^\{"command":"test ! -e [a-z][a-z-]+"\}$/.test(toolCalls[2].arguments), 'non-fixture-tool-refused');
  const attempt = randomUUID(), trialClock = Date.now();
  const decisionTurns = [2, 3];
  const expectedStatements = items.map(turn => turn.filter(item => item.type === 'message')
    .map(item => item.content.map(entry => entry.text).join('').replaceAll(credential, '[credential omitted]')));
  eligibility(decisionTurns.includes(dropTurn) && decisionTurns.every(turn =>
    expectedStatements[turn - 1].length === 1 && expectedStatements[turn - 1][0].trim()), 'missing-event-case-ambiguous');
  const captureOptions = { credential, lookalike, attempt, expectedStatements };
  const lossCases = new Map();
  const disposable = mkdtempSync(join(root, 'attempt-'));
  let full, gap, requestCount = 0;
  try {
    const agentDir = join(disposable, 'agent');
    mkdirSync(agentDir, { mode: 0o700 });
    process.env.HOME = disposable;
    process.env.PI_CODING_AGENT_DIR = agentDir;
    process.env.PI_OFFLINE = '1';
    process.chdir(disposable);
    save(join(agentDir, 'settings.json'), { retry: { enabled: false }, compaction: { enabled: false } });
    for (const [i, text] of toolFiles.entries()) writeFileSync(`check-${i}.txt`, text, { flag: 'wx', mode: 0o600 });
    const sdk = await load(join(modules, '@earendil-works/pi-coding-agent/dist/index.js'));
    const { stream } = await load(join(modules, '@earendil-works/pi-ai/dist/api/openai-codex-responses.js'));
    const piVersion = read(join(modules, '@earendil-works/pi-coding-agent/package.json')).version;
    const runnerPath = fileURLToPath(new URL('../../vendor/pi-subagents/src/agent-runner.ts', import.meta.url));
    const bridge = join(disposable, 'worker.ts');
    writeFileSync(bridge, `import { runAgent, setRememberAgents } from ${JSON.stringify(runnerPath)};
      export default () => { setRememberAgents(false); globalThis.__trialWorker = runAgent; };`, { mode: 0o600 });
    const loader = new sdk.DefaultResourceLoader({ cwd: disposable, agentDir, noExtensions: true,
      noSkills: true, noThemes: true, noPromptTemplates: true, additionalExtensionPaths: [bridge] });
    await loader.reload();
    eligibility(!loader.getExtensions().errors.length && typeof globalThis.__trialWorker === 'function', 'worker-load-unavailable');
    const accountId = randomUUID();
    const apiKey = `x.${Buffer.from(JSON.stringify({ 'https://api.openai.com/auth': { chatgpt_account_id: accountId } })).toString('base64')}.x`;
    const authPath = join(agentDir, 'auth.json');
    save(authPath, { 'openai-codex': { type: 'oauth', access: apiKey, refresh: 'invalid-fixture', accountId, expires: Date.now() + 86400_000 } });
    const modelRuntime = await sdk.ModelRuntime.create({ authPath, modelsPath: null, refreshOnCreate: false });
    // A fixture endpoint is never contacted. The adapter below intercepts every fetch.
    const model = { ...modelRuntime.getModels('openai-codex').find(m => m.api === 'openai-codex-responses'),
      provider: 'openai-codex', id: 'gpt-6.2-sol', api: 'openai-codex-responses', baseUrl: 'https://codex-fixture.invalid' };
    eligibility(model.reasoning, 'codex-model-shape-unavailable');
    const originalFetch = globalThis.fetch;
    globalThis.fetch = async () => {
      const turn = items[requestCount++];
      if (!turn) return new Response(null, { status: 400 });
      const events = turn.map((item, output_index) => ({ type: 'response.output_item.done', output_index, item }));
      events.push({ type: 'response.completed', response: { status: 'completed' } });
      return new Response(events.map(event => `data: ${JSON.stringify(event)}\n\n`).join(''), {
        headers: { 'Content-Type': 'text/event-stream' },
      });
    };
    let child, finish, qualified = 0;
    try {
      const outcome = await globalThis.__trialWorker({ cwd: disposable, model, thinkingLevel: 'medium',
        modelRegistry: { runtime: modelRuntime }, getSystemPrompt: () => '', isProjectTrusted: () => false },
      'general-purpose', 'Run the offline transcript fixture.', { isolated: true, model, cwd: disposable,
        beforeSessionStart(session) {
          child = session;
          eligibility(!session.sessionManager.getSessionFile(), 'persistent-session-refused');
          session.agent.streamFunction = (selected, context, options) => stream(selected, context, {
            ...options, apiKey, transport: 'sse', cacheRetention: 'none', reasoningEffort: 'medium', reasoningSummary: 'detailed',
            onPayload(payload) {
              eligibility(payload.reasoning?.summary === 'detailed' && payload.reasoning.effort === 'medium' &&
                payload.store === false, 'detailed-summary-unavailable');
              qualified++;
            },
          });
          finish = capture(session, captureOptions);
          for (const turn of decisionTurns) lossCases.set(turn, capture(withoutStatementAtTurn(session, turn), captureOptions));
        },
      });
      eligibility(!outcome.failure && !outcome.aborted && requestCount === items.length && qualified === requestCount, 'worker-not-verified');
      full = finish();
      eligibility(full.complete, 'control-capture-incomplete');
      // Removing a part changes display positions, not the remaining evidence.
      const rowPayloads = rows => JSON.stringify(rows.map(({ event, partIndex, partCount, ...payload }) => payload));
      for (const [turn, finishLoss] of lossCases) {
        const partial = finishLoss();
        const expectedRows = full.rows.filter(row => row.kind !== 'agent-statement' || row.turn !== turn);
        eligibility(!partial.complete && partial.gaps.length === 1 && partial.gaps[0].turn === turn &&
          partial.gaps[0].reason === 'statement-event-missing' &&
          rowPayloads(partial.rows) === rowPayloads(expectedRows), 'statement-loss-not-detected');
        if (turn === dropTurn) gap = partial;
      }
    } finally { child?.dispose(); globalThis.fetch = originalFetch; }

    const calls = full.rows.filter(row => row.kind === 'call');
    const results = full.rows.filter(row => row.kind === 'result');
    eligibility(calls.length === 3 && results.length === calls.length && new Set(calls.map(row => row.callId)).size === calls.length &&
      calls.every((call, i) => results[i].callId === call.callId && results[i].turn === call.turn && results[i].event > call.event),
    'event-sequence-incomplete');
    const summaries = full.rows.filter(row => row.kind === 'provider-summary');
    const expected = items.flatMap(turn => turn.filter(item => item.type === 'reasoning' && item.summary?.length)
      .map(item => item.summary.map(entry => entry.text.replaceAll(credential, '[credential omitted]'))));
    const omission = '[credential omitted]';
    const rawTexts = [...toolFiles, ...items.flatMap(turn => turn.flatMap(item => [
      ...(item.summary ?? []).map(entry => entry.text), ...(item.type === 'message' ? item.content.map(entry => entry.text) : []),
    ]))];
    const count = (texts, value) => texts.reduce((sum, text) => sum + text.split(value).length - 1, 0);
    const fullText = bytes(full);
    eligibility(JSON.stringify(summaries.map(row => row.content)) === JSON.stringify(expected), 'summary-mismatch');
    eligibility(summaries.some(row => row.partCount - row.partIndex > 16) &&
      summaries.some(row => row.content.at(-1).length > sdkOutputLimit) &&
      summaries.some(row => row.content.length === 1 && /^#{1,6} /.test(row.content[0])) &&
      full.rows.some(row => row.kind === 'summary-absent'), 'display-cases-missing');
    const omissionCount = count(rawTexts, credential);
    eligibility(omissionCount > 0 && !fullText.includes(credential) && count([fullText], omission) === omissionCount &&
      count([fullText], lookalike) === count(rawTexts, lookalike) && full.rows.some(row => row.lookalikeTextIndexes.length), 'redaction-mismatch');
    eligibility(!fullText.includes(fixture.excludedMarker), 'excluded-data-retained');
    save(join(root, 'full.json'), full);
    save(join(root, 'gap.json'), gap);
    const grant = randomBytes(32).toString('hex');
    save(join(root, 'assigned-grant.json'), grant);
    const manifest = { attempt, reader: 'TASK-00654 independent auditor', expires: trialClock + 7 * 86400_000,
      grantDigest: sha(grant), digests: { full: sha(fullText), gap: sha(bytes(gap)) } };
    process.chdir(root);
    rmSync(disposable, { recursive: true });
    eligibility(!existsSync(disposable), 'cleanup-incomplete');
    const args = { attempt, grant, audit: 'engineer-qualification', variant: 'full', now: () => trialClock };
    const pending = join(root, 'manifest.pending');
    writeFileSync(pending, '{', { flag: 'wx', mode: 0o600 });
    expectRefusal(() => readTrial(root, args), 'unfinished-write');
    writeFileSync(pending, bytes(manifest));
    renameSync(pending, join(root, 'manifest.json'));
    eligibility(readTrial(root, args).equals(Buffer.from(fullText)), 'post-cleanup-bytes-mismatch');
    eligibility(sha(readTrial(root, { ...args, variant: 'gap' })) === manifest.digests.gap, 'gap-digest-mismatch');
    expectRefusal(() => readTrial(root, { ...args, grant: randomBytes(32).toString('hex') }), 'denied');
    expectRefusal(() => readTrial(root, { ...args, now: () => manifest.expires }), 'expired');
    console.log(JSON.stringify({ piVersion, api: model.api, provider: model.provider, model: model.id,
      requests: qualified, reasoningSummary: 'detailed', attempt, expires: new Date(manifest.expires).toISOString(),
      omissionCount, digests: manifest.digests, cleanup: true, digestComparison: true, unassignedDenied: true,
      expiryDenied: true, unfinishedDenied: true, gapCount: gap.gaps.length, decisionLossCases: lossCases.size }));
  } finally {
    process.chdir(root);
    if (existsSync(disposable)) rmSync(disposable, { recursive: true });
  }
}

function expectRefusal(fn, reason) {
  try { fn(); } catch (error) { if (error.message === reason) return; }
  throw new Error(`${reason}-not-established`);
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
  const [modules, root, fixturePath] = process.argv.slice(2).map(path => resolve(path));
  // Use `env -i PATH="$PATH"` so the probe never inherits account or Pi settings.
  // Never print provider errors, fixture strings, raw events or exception stacks.
  await Promise.resolve().then(() => {
    eligibility(Object.keys(process.env).every(key => ['PATH', '__CF_USER_TEXT_ENCODING'].includes(key)), 'isolated-environment-required');
    return run(modules, root, fixturePath);
  }).catch(error => {
    const code = /^[a-z-]+$/.test(error.message) ? error.message : 'unexpected-probe-error';
    const location = error.stack?.match(/(?:[\w-]+\.(?:mjs|js|ts)):\d+:\d+/g)?.slice(0, 5).join(' ') ?? 'worker';
    console.error(`Synthetic transcript qualification failed: ${code} (${error.name}, ${location})`);
    process.exitCode = 1;
  });
}
