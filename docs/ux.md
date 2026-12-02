# UX brief and Phase 2 review

Working brand: OpenAccess / Everyone deserves a way. Provisional original mark and green/ink palette; name and trademark clearance are not complete. See ADR 0002.

## Preview screens

| Screen | English | Bulgarian |
| --- | --- | --- |
| Landing | / | /bg |
| Map with evidence list | /preview/map | /bg/preview/map |
| Route outcome and sample profile | /preview/route | /bg/preview/route |
| Reporting layout | /preview/report | /bg/preview/report |

These are code-based design previews, not live navigation or a submission service. Examples use fictional topology, not geographic data. Essential information appears in text. There are no tracking requests, credentials, geolocation calls, uploads or submission endpoints in this phase.

## Design rules

- Use local tokens in public/styles/openaccess.css and shared Twig includes. Text in JSON translation catalogs. All navigation is ordinary links and works without JS.
- Responsive layout, visible keyboard focus, 44–48 px minimum primary control heights, no color-only status, no animation, clear uncertainty and no mandatory registration.
- Use semantic landmarks and headings, meaningful accessible names and page language. The illustrative SVG is decorative and has an equivalent list.
- When real map, route, search and reporting controls arrive, maintain the same evidence semantics, add labeled inputs, error handling, focus management and privacy safeguards. Do not treat preview data as real observations.

## Verification

Run the PHP suite, Composer audit, and the browser suite (Playwright/axe) with a clean lock. Browser tests check all eight pages at 320 and 1440 px, keyboard skip, language continuity, evidence list and navigation without JS. These checks cover selected automatable rules only. The first bootstrap CI run (https://github.com/alkinbg/openaccess/actions/runs/46641681545) passed 12 PHP tests / 195 assertions and 19 browser tests. Screenshots of the English landing and Bulgarian map at 320 and 1440 px were visually reviewed. The review identified a mobile header visual/focus-order mismatch, which is addressed in the locked-dependency follow-up with a regression test. Primary token contrast checks ranged from 5.71:1 to 12.39:1. This is not a full WCAG audit.

Manual review still required: screen-reader use (NVDA/VoiceOver/TalkBack), real 200%/400% browser zoom, actual mobile devices, lived-experience feedback and meaningful tasks with consenting participants. Document findings and correct critical issues; never claim WCAG conformance based on axe alone.

## Local review

Follow docs/development.md, then open the preview routes above. For browser tests with the server running, use npm ci, npx playwright install chromium, npm run test:browser. Node is a development/test dependency only, not a runtime asset build requirement.

## Phase 4 pilot map

The real read-only map is at `/map` and `/bg/map`; fictional design routes remain available and clearly labeled. See [ADR 0004](adr/0004-bounded-pilot-map.md). The map uses only the archived Ruse snapshot; a paginated text view and detail links work without scripting. No directions, field verification or personal data collection. Local map assets require `npm ci --ignore-scripts && npm run assets:build`. The original manual accessibility and lived-experience review gate remains #13.
