---
name: react-ui-engineering
description: Implement an authorized production React interaction or shared component change.
---

# React UI Engineering

Start from the user journey, accepted behavior, target UI conventions and existing components.
Use the [React component boundaries](../../docs/engineering/STANDARDS.md#react-components) and
[Bootstrap theme conventions](../../docs/engineering/STANDARDS.md#bootstrap-and-sass).
For server-backed forms, [connect Formik to the Action's generated rules](../../docs/engineering/STANDARDS.md#from-php-action-to-formik).

Handle loading, empty, error and success states where relevant. Preserve useful input on failure.
Check keyboard navigation, focus after transitions and accessible names. Avoid duplicate requests
and measure before adding caching or bundle complexity.

Exercise the interaction in the rendered UI and run the target’s checks. Return the changed behavior,
observed states and limits through [Work](../work/SKILL.md). A design proposal alone grants no edit authority.
