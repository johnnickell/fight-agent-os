---
name: react-ui-engineering
description: Implement or revise production React UI in a Fight project. Use for shared component APIs, host integration, interaction accessibility and evidenced React performance problems.
---

# React UI engineering

Start with the user's action and the component or host that owns its state. Follow the target's React conventions and public package contracts. In Agent OS, read the [client conventions](../../../client/README.md#frontend-conventions) and the relevant [shared package entry point](../../../packages/react/README.md#use-the-public-entry-points).

## Composition and ownership

Read the real call sites before changing a shared component. A boolean such as `disabled` describes a genuine state. If each new host introduces a product-specific switch, compare two callers: can they supply their different content or actions as children while the shared component owns the common interaction? Keep a single state owner and preserve the accessible behavior in each variant. A single caller can keep a local component until another consumer needs the same behavior.

For a branded account screen, the shared React package's `account` entry point owns session and principal behavior. The host mounts `useAccountSession` once, passes its services to `LoginPage`, and supplies branding, routing, navigation and the decision about which screen to show. The server authorizes each protected operation. Compose the public account and controls exports when adding another brand.

## Fetching and bundle cost

Trace the user interaction before optimizing it. Start independent authorized reads together when neither requires the other's data and their failure handling still works. Preserve sequencing when identity, scope or input comes from an earlier result. Look for duplicate requests at the state owner. Use a request trace for a network claim, a production build comparison for bundle size, or a render profile for expensive updates. Only make the change that addresses the observed cost.

Use supported package exports and the target's bundler. If a heavy dependency loads before its feature is used, inspect what ships and whether a supported lazy boundary improves that interaction. Next.js server conventions apply only in a target that actually uses them.

## Verify the interaction

Exercise the changed flow in the rendered component or host. For a form, check the accessible name, keyboard path, error text, focus after rejection, and whether the user can correct and resubmit. For an async action, check pending and failure behavior as relevant. Use existing production-backed stories, browser checks or owning tests. State what you observed and what remains unverified in the [Work handoff](../work/SKILL.md).

These Fight examples draw on Vercel's [composition guidance](https://github.com/vercel-labs/agent-skills/tree/5a37a6329fbad3666c3207392a6a7c0110e92efb/skills/composition-patterns), [React performance guidance](https://github.com/vercel-labs/agent-skills/tree/5a37a6329fbad3666c3207392a6a7c0110e92efb/skills/react-best-practices) and [web interface review](https://github.com/vercel-labs/agent-skills/tree/5a37a6329fbad3666c3207392a6a7c0110e92efb/skills/web-design-guidelines).
