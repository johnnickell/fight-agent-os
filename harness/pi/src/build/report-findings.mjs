export function findingIDs(value) {
  const ids = JSON.parse(value);
  if (!Array.isArray(ids) || ids.some(id => typeof id !== 'string' || !/^[\w.-]+$/.test(id)) ||
      new Set(ids).size !== ids.length) throw Error('invalid confirmed defect IDs');
  return ids;
}

export function reportFindings(text, role, { task, head, branch }) {
  // Only the owner's header is a declaration. The body is unrestricted Markdown.
  if (role === 'reviewer') {
    const header = text.match(/^---\r?\n([\s\S]*?)\r?\n---(?:\r?\n|$)/)?.[1].split(/\r?\n/) ?? [];
    const field = key => {
      const lines = header.filter(line => line.startsWith(`${key}:`));
      return lines.length === 1 ? lines[0].slice(key.length + 1).trim() : undefined;
    };
    return field('review_handoff_version') === '3' && field('task') === task && field('head_commit') === head &&
      field('target_branch') === branch && field('verdict') === 'revise' ?
      findingIDs(field('confirmed_defects') ?? '[]') : [];
  }
  const [title, disposition, candidate, declaration, separator] = text.split(/\r?\n/, 5);
  const label = '- Confirmed defects: ';
  return title === `# QA report: ${task}` && /^- QA disposition: (FAIL|INCOMPLETE)$/.test(disposition) &&
    candidate === `- Candidate: ${head}` && declaration?.startsWith(label) && separator === '' ?
    findingIDs(declaration.slice(label.length)) : [];
}
