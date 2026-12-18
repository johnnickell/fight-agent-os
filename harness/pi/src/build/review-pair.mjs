import { lstatSync, renameSync, unlinkSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { isDeepStrictEqual } from 'node:util';
import { findingIDs } from './report-findings.mjs';
import { revisionSnapshot } from './revision-edits.mjs';
import { git, gitOutput, requireCanonicalDirectories } from './target.mjs';

export const reviewPasses = ['standards', 'spec'];
export const reviewPassPath = (attempt, pass) => join(attempt, pass, 'assessment.md');

export function reviewSubject({ checkout, head, branch, reviewBase }) {
  if (!/^[a-f0-9]{40}$/.test(reviewBase) || git(checkout, 'rev-parse', '--verify', `${reviewBase}^{commit}`) !== reviewBase) {
    throw Error('stage-review-base-unverified');
  }
  return { head, branch, base: reviewBase, snapshot: revisionSnapshot(checkout).digest,
    status: gitOutput(checkout, 'status', '--porcelain=v1', '--untracked-files=all').replace(/\n$/, '') || 'clean' };
}

export function passInstructions(pass, subject, path, retry, publisher) {
  const scope = pass === 'standards' ? 'Apply only ST-01–05. For a standards blocker, cite the adopted rule, why it applies, exact offending lines and a repeatable inspection. A preference or a relabeled behavioral claim is not a rule violation.' :
    `Apply only SP-01–05. Map every TASK acceptance criterion to observed evidence and check missing, extra and incorrect behavior, including failure paths.
Check whether each criterion reasonably expresses the intended outcome. Challenge disproportionate, contradictory, technically infeasible or unnecessarily prescriptive criteria, dependence on unrelated environment conditions, and guarantees beyond the supported environment. Cite the exact clause, explain the problem, intended outcome and actual risk, give concrete evidence, propose wording that preserves the outcome, and refer needed clarification to the coordinator or operator. Keep approved requirements in force until an amendment is approved; no silent waiver, Engineer repair, repair debit or speculative check from the challenge. Continue work independent of the decision. After approval follow the existing scope-change and fresh independent reassessment process. A demonstrated defect still blocks under the normal proof rule.`;
  return `Bound ${pass} assessment. Comparison base: ${subject.base}. Do not read the other pass or write the canonical report. ${scope}
Read Review standards, especially Findings and verdict. For each finding give a stable ID, severity, exact candidate/location, affected actor, criterion, expected result and basis, observed result, impact and repeatable steps. Run or verify behavioral reproductions on reachable, supported inputs and operations. Preserve the exact probe/reference and sanitized output in your private evidence directory. For a race, control legitimate overlap and show the observable failure; do not bypass a lock, invent persisted history or count an allowed retry as data loss. For legacy history, verify the supported producer and replay the rejection. Label unsupported scenarios advisory; they cannot block, require a check, reach QA as a blocker or charge a repair. Keep each required failed or missing check separate with its evidence owner; do not join partial results into a pass.
List only demonstrated, in-scope defects requiring an Engineer fix in the confirmed_defects header field. Use a JSON list of actual ID strings, for example ["SP-01", "SP-02"], or [] when there are none. Exclude advisories, withdrawn findings and evidence-only gaps. Keep the evidence for each ID in the report body. Do not repeat the full gate.
${retry ? `Reassess only the challenged finding(s). Read your own previous assessment at ${retry.previous}. Substantiate, downgrade or withdraw each challenged claim. Carry the rest of your assessment forward, including earlier withdrawals and unrelated verification failures. No Engineer action, source change or repair debit. Challenge:\n${retry.findings}\n` : ''}
Write your complete independent assessment to ${path}. Start with these four lines, substituting the verdict and ID list, then a blank line and your report body:
pass: ${pass}
head_commit: ${subject.head}
verdict: accept-or-revise
confirmed_defects: []
Include your independence statement, criterion evidence, findings, verification limits and next action. ${publisher ? 'You are the designated publisher. Your final submission authorizes Pi to publish your report atomically with the other independently settled assessment, unchanged and side by side. Neither assessment can override the other.' : 'Your submission is one assessment, not canonical acceptance.'} Read your submission back and stop.`;
}

export function assessment(path, pass, head, { documentBytes, digest }) {
  const bytes = documentBytes(path);
  // Bound the combined report to the existing canonical report reader's limit.
  if (bytes.length > 60 * 1024) throw Error('stage-review-assessment-too-large');
  const match = /^pass: (standards|spec)\nhead_commit: ([a-f0-9]{40})\nverdict: (accept|revise)\n(?:confirmed_defects: ([^\n]+)\n)?\n([\s\S]+)$/.exec(bytes.toString('utf8'));
  if (match?.[1] !== pass || match[2] !== head || !match[5].trim()) throw Error('stage-review-assessment-invalid');
  // A retained assessment without the header can still settle its verdict, but supplies no new repair proof.
  const findings = findingIDs(match[4] ?? '[]');
  if (match[3] === 'accept' && findings.length) throw Error('stage-review-assessment-invalid');
  return { path, digest: digest(bytes), verdict: match[3], findings, body: match[5] };
}

// Only transport settled, same-subject assessor decisions. This does not assess any claim.
export function publishReview({ request, subject, passes, publisher, report, before, io }) {
  if (!isDeepStrictEqual(reviewSubject(request), subject)) throw Error('stage-review-subject-changed');
  const [standards, spec] = reviewPasses.map(pass => {
    const receipt = passes[pass];
    const result = assessment(receipt.path, pass, subject.head, io);
    if (result.digest !== receipt.digest) throw Error('stage-review-assessment-changed');
    return { ...receipt, findings: result.findings, body: result.body };
  });
  if (standards.session === spec.session) throw Error('stage-review-session-reused');
  const verdict = [standards, spec].every(pass => pass.verdict === 'accept') ? 'accept' : 'revise';
  const status = subject.status === 'clean' ? 'clean' : `|-\n${subject.status.split('\n').map(line => `  ${line}`).join('\n')}`;
  const parts = [standards, spec].map(({ pass, session, path, verdict, body }) =>
    `## ${pass === 'standards' ? 'Standards' : 'Spec'} — ${verdict}\n\nReviewer session: ${session}\nAssessment: ${path}\n\n${body.trimEnd()}`);
  const findings = [...new Set([...standards.findings, ...spec.findings])];
  const text = `---\nreview_handoff_version: 3\ntask: ${request.task}\ntarget_branch: ${subject.branch}\nbase_commit: ${subject.base}\nhead_commit: ${subject.head}\ntarget_status: ${status}\nverdict: ${verdict}\nconfirmed_defects: ${JSON.stringify(findings)}\n---\n\n# Independent TASK Review\n\nDesignated publisher: ${passes[publisher].session}\n\n${parts.join('\n\n')}\n`;
  if (Buffer.byteLength(text) > 128 * 1024) throw Error('stage-review-report-too-large');
  requireCanonicalDirectories(dirname(report), 'Review report directory');
  if (io.snapshot(report).digest !== before.digest || !before.digest && lstatSync(report, { throwIfNoEntry: false })) {
    throw Error('stage-review-canonical-changed');
  }
  const temporary = join(dirname(report), `.review-${passes[publisher].session}.tmp`);
  writeFileSync(temporary, text, { mode: 0o600, flag: 'wx' });
  try { renameSync(temporary, report); }
  finally { if (lstatSync(temporary, { throwIfNoEntry: false })) unlinkSync(temporary); }
  const observed = io.snapshot(report);
  if (observed.digest !== io.digest(text)) throw Error('stage-review-publication-unverified');
  return { verdict, reportObservation: { ...observed, changed: observed.digest !== before.digest,
    ownerSession: passes[publisher].session, candidate: subject.head } };
}
