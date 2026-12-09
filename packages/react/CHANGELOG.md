# Changelog

## 0.1.1

- When a sent invitation activation cannot be confirmed, the activation form clears the local invitation and password fields and prevents another submission. It explains that activation may already have completed and directs the user to sign in.
- **Host migration:** If your resolver omitted `signIn` in `0.1.0`, map it to a public sign-in page before upgrading. The default resolver works when `/login` is public. The activation form no longer opens without that destination; a protected sign-in page does not qualify. Keep sign-in reachable without a session while the journey is mounted. No import, CSS token or API change is required. Confirmed success, correctable validation errors and failures before submission stay distinct.

## 0.1.0 — first release candidate

- Exposes compiled `account`, `controls`, and `styles.css` entry points for React 19 and Bootstrap 5, with TypeScript declarations.
- Includes branded human account and administration screens, session/current-principal integration, and shared tables with restorable URL state. Free-text search is for host-owned queries, not Access Control lists.
- Replaces the unpublished `@fight/react` candidate name. Moving from that candidate requires replacing the dependency and import paths together. The earlier reference archive does not identify the new release bytes.
- See the bundled README for the HTTP API v1, boot schema version 2, backend baseline, and local-only evidence boundaries.
