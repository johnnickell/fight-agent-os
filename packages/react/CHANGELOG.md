# Changelog

## Unreleased

- Exposes the optional realtime grant through the public account session coordinator, with change notifications and an unsubscribe function. The outer access JWT is not exposed by this API.

## 0.1.0 — first release candidate

- Exposes compiled `account`, `controls`, and `styles.css` entry points for React 19 and Bootstrap 5, with TypeScript declarations.
- Includes branded human account and administration screens, session/current-principal integration, and shared tables with restorable URL state. Free-text search is for host-owned queries, not Access Control lists.
- Replaces the unpublished `@fight/react` candidate name. Moving from that candidate requires replacing the dependency and import paths together. The earlier reference archive does not identify the new release bytes.
- See the bundled README for the HTTP API v1, boot schema version 2, backend baseline, and local-only evidence boundaries.
