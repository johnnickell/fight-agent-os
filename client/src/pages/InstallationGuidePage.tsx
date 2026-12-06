import { useEffect, useRef, useState } from 'react';
import FormSelect from 'react-bootstrap/FormSelect';

import { evaluateAccess, useAuthority } from '@fight-systems/react-foundation/account';
import { Button, PageHeading } from '@fight-systems/react-foundation/controls';

import {
  capabilityCount,
  capabilityRows,
  diagnosticText,
  installationPermission
} from '@/features/installation/capabilities';
import { guideRevision, guideSourceUrl, guideTasks, profiles } from '@/features/installation/guide';

import type { CapabilityReport, InstallationReader } from '@/features/installation/capabilities';
import type { Platform } from '@/features/installation/guide';
import type { AuthorityCache, AuthorityScope } from '@fight-systems/react-foundation/account';

const requirements = [{ kind: 'permissions', all: [installationPermission] }] as const;
type ReadingState = {
  scope: AuthorityScope;
  status: 'loading' | 'ready' | 'offline' | 'unavailable' | 'error';
  report?: CapabilityReport;
};

function observationMessage(
  allowed: boolean,
  online: boolean,
  denied: boolean,
  reading: ReadingState | undefined,
  rows: ReturnType<typeof capabilityRows>
) {
  if (!allowed) return 'Current access is unverified. Previous observations are hidden.';
  if (!online)
    return 'Offline. Live checks are unavailable. Any retained report is stale and read-only. See the offline limits in the operator tasks before continuing.';
  if (denied)
    return 'The server denied this check. Confirm your installation permission before retrying.';
  switch (reading?.status) {
    case 'loading':
      return 'Checking installation capabilities.';
    case 'offline':
      return 'Connection restored. Run a new check to replace stale observations.';
    case 'unavailable':
      return 'Installation observations are unavailable. Check the connection or ask the operator.';
    case 'error':
      return 'The check did not return a usable report. Retry explicitly or ask the operator.';
    case 'ready':
      if (rows.length === 0)
        return 'The server returned no observations. Availability is unconfirmed.';
      if (rows.some((row) => row.state === 'stale'))
        return 'Some or all observations are stale. Check again before relying on them.';
      if (rows.length < capabilityCount || rows.some((row) => row.state !== 'healthy'))
        return 'Partial result. Some checks are missing, unavailable, unsupported, or did not pass.';
      return 'All reported read-only checks passed. This is not proof of installation success.';
    default:
      return 'No report for this visit. Check capabilities when you are ready.';
  }
}

function InstallationObservations({
  cache,
  read
}: {
  cache: AuthorityCache;
  read: InstallationReader;
}) {
  const authority = useAuthority(cache);
  const allowed = evaluateAccess(authority, requirements) === 'allowed';
  const [check, setCheck] = useState<ReadingState>();
  const [online, setOnline] = useState(() => navigator.onLine);
  const [now, setNow] = useState(Date.now);
  const [copy, setCopy] = useState<{ reading: ReadingState; message: string }>();
  const [denial, setDenial] = useState<{ isSameContext: () => boolean }>();
  const pending = useRef<{ scope: AuthorityScope; controller: AbortController } | null>(null);
  const visible = allowed && check?.scope.isCurrent() ? check : undefined;
  const report = visible?.report;
  const retained = !online || visible?.status !== 'ready';
  const rows = report ? capabilityRows(report, now, retained) : [];
  const message = observationMessage(
    allowed,
    online,
    denial?.isSameContext() === true,
    visible,
    rows
  );

  useEffect(() => {
    function retireRead() {
      pending.current?.controller.abort();
      pending.current = null;
    }
    function offline() {
      retireRead();
      setOnline(false);
      setCheck((current) => (current?.report ? { ...current, status: 'offline' } : undefined));
    }
    function reconnect() {
      setOnline(true);
    }
    window.addEventListener('offline', offline);
    window.addEventListener('online', reconnect);
    return () => {
      window.removeEventListener('offline', offline);
      window.removeEventListener('online', reconnect);
      retireRead();
    };
  }, []);
  useEffect(() => {
    if (!report) return;
    const timer = window.setInterval(() => setNow(Date.now()), 1000);
    return () => window.clearInterval(timer);
  }, [report]);

  async function refresh() {
    const scope = cache.captureScope();
    if (!navigator.onLine || !scope.isCurrent() || pending.current?.scope === scope) return;
    pending.current?.controller.abort();
    const request = { scope, controller: new AbortController() };
    pending.current = request;
    const isSameContext = cache.captureAuthenticationContext();
    const signal = AbortSignal.any([scope.signal, request.controller.signal]);
    setCopy(undefined);
    setDenial(undefined);
    setCheck({ scope, status: 'loading', ...(report ? { report } : {}) });
    const result = await read({ signal, isCurrent: () => !signal.aborted && scope.isCurrent() });
    if (pending.current !== request) return;
    pending.current = null;
    if (
      !result.ok &&
      (result.error.kind === 'authentication' || result.error.kind === 'authorization')
    ) {
      // A denial contains no observations and can explain the outcome after the authority recheck.
      setCheck(undefined);
      setDenial({ isSameContext });
      return;
    }
    if (!scope.isCurrent()) return;
    if (result.ok) {
      setNow(Date.now());
      setCheck({ scope, status: 'ready', report: result.value });
    } else {
      const status = ['network', 'unavailable'].includes(result.error.kind)
        ? 'unavailable'
        : 'error';
      setCheck({ scope, status, ...(report ? { report } : {}) });
    }
  }

  async function copyReport() {
    if (!visible?.scope.isCurrent() || !report || rows.length === 0) return;
    let message = 'Application diagnostic copied.';
    try {
      await navigator.clipboard.writeText(
        diagnosticText(report, Date.now(), retained || !navigator.onLine)
      );
    } catch {
      message = 'Clipboard unavailable. Select and copy the visible diagnostic instead.';
    }
    if (visible.scope.isCurrent()) setCopy({ reading: visible, message });
  }

  return (
    <section aria-labelledby="installation-observations">
      <h2 id="installation-observations">Installation observations</h2>
      <p>
        These read-only checks use the application’s view of the installation. They cannot change
        it, and cannot verify host trust, private storage durability, or your recovery plan.
      </p>
      <Button
        aria-disabled={!allowed || !online}
        busy={visible?.status === 'loading'}
        busyLabel="Checking capabilities…"
        onClick={() => void refresh()}
      >
        Check installation capabilities
      </Button>
      <p role="status" aria-atomic="true">
        {message}
      </p>
      {report && rows.length > 0 && (
        <>
          <p>
            Reported at{' '}
            <time dateTime={new Date(report.reportedAt).toISOString()}>
              {new Date(report.reportedAt).toISOString()}
            </time>
            .
          </p>
          <dl className="installation-readings">
            {rows.map((row) => (
              <div key={row.key}>
                <dt>{row.label}</dt>
                <dd>
                  <strong>{row.status}.</strong> {row.note} {row.release && `${row.release}.`}{' '}
                  <span>
                    Observed <time dateTime={row.observedAt}>{row.observedAt}</time>.
                  </span>
                </dd>
              </div>
            ))}
          </dl>
          <Button onClick={() => void copyReport()}>Copy application diagnostic</Button>
          <details>
            <summary>View diagnostic text for manual copy</summary>
            <pre>{diagnosticText(report, now, retained)}</pre>
          </details>
        </>
      )}
      <p role="status" aria-atomic="true">
        {copy && visible && copy.reading === visible ? copy.message : ''}
      </p>
    </section>
  );
}

export default function InstallationGuidePage({
  cache,
  read
}: {
  cache: AuthorityCache;
  read: InstallationReader;
}) {
  const [platform, setPlatform] = useState<Platform>('arch');
  return (
    <div className="installation-guide">
      <header>
        <PageHeading>Planning installation guide</PageHeading>
        <p>
          Follow these tasks in order for the selected local installation. Commands are for you to
          review and run in a terminal; this page cannot run them.
        </p>
        <p>
          Guide revision {guideRevision} · Capability report schema 1 · Covers this repository’s
          pinned local runtime on ARM64 and x86-64 only (PHP 8.5, PostgreSQL 17, SeaweedFS 4.53). No
          broader tool or host version range is qualified. Host and recovery qualification belongs
          to TASK-00076.
        </p>
        <a href={guideSourceUrl} rel="noreferrer">
          Versioned guide source
        </a>
      </header>
      <InstallationObservations cache={cache} read={read} />
      <section aria-labelledby="installation-tasks">
        <h2 id="installation-tasks">Operator tasks</h2>
        <label htmlFor="installation-platform">Host platform and package manager</label>
        <FormSelect
          id="installation-platform"
          value={platform}
          aria-describedby="installation-platform-support"
          onChange={(event) => {
            const selected = event.currentTarget.value;
            if (Object.hasOwn(profiles, selected)) setPlatform(selected as Platform);
          }}
        >
          {Object.entries(profiles).map(([id, item]) => (
            <option value={id} key={id}>
              {item.label}
            </option>
          ))}
        </FormSelect>
        <p id="installation-platform-support" role="status" aria-atomic="true">
          {profiles[platform].support}
        </p>
        <ol className="installation-tasks">
          {guideTasks(platform).map((task) => (
            <li key={task.title}>
              <h3>{task.title}</h3>
              <p>{task.purpose}</p>
              <p>
                <strong>What to do:</strong> {task.action}
              </p>
              {task.offline && (
                <p>
                  <strong>Offline limits:</strong> {task.offline}
                </p>
              )}
              {task.command && (
                <pre aria-label={`Shell commands: ${task.title}`}>
                  <code className="language-sh">{task.command}</code>
                </pre>
              )}
              {task.sequences?.map(({ label, command }) => (
                <div key={label}>
                  <h4>{label}</h4>
                  <pre aria-label={`Shell commands: ${label}`}>
                    <code className="language-sh">{command}</code>
                  </pre>
                </div>
              ))}
              <p>
                <strong>Expected result:</strong> {task.expected}
              </p>
              <p>
                <strong>Verify:</strong> {task.verify}
              </p>
              <p>
                <strong>Recover:</strong> {task.recovery}
              </p>
              <ul aria-label={`Primary sources: ${task.title}`}>
                {task.sources.map(([label, url]) => (
                  <li key={url}>
                    <a href={url} rel="noreferrer">
                      {label}
                    </a>
                  </li>
                ))}
              </ul>
            </li>
          ))}
        </ol>
      </section>
    </div>
  );
}
