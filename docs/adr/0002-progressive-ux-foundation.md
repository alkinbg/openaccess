# ADR 0002 — Progressive, localized design foundation

Status: proposed / Phase 2 implementation.

Decision date: 2026-12-01.

## Decision

Use the existing Twig template system with shared includes, native semantic HTML and small, project-owned CSS tokens. Add Symfony Translation 8.2 for real English/Bulgarian message catalogs and localized routing. Do not introduce a runtime JavaScript framework for static preview pages. Static CSS and SVG are served locally; there are no external requests, fonts, map tiles or analytics. Defer AssetMapper until versioned assets/importmaps are needed; adopt UX Twig Components when reusable components need typed props or richer composition. Evaluate Symfony UX Native as an optional future adapter, not a web prerequisite. This differs deliberately from the initial UX package list: fewer dependencies are appropriate for the current prototype.

Browser tests are development-only: Playwright 1.65.1 (Apache-2.0) and @axe-core/playwright 4.14.1 (MPL-2.0). Both versions were checked against current npm metadata. Symfony Translation 8.2 metadata requires PHP >=8.4.1 and compatible Symfony 8.2 components; the package is MIT licensed. Installation and audit must pass with committed lock files. Do not confuse published metadata with a tested integration.

## Evidence checked

- https://symfony.com/doc/current/translation.html
- https://symfony.com/doc/current/routing.html
- https://packagist.org/packages/symfony/translation
- https://symfony.com/doc/current/templates.html
- https://symfony.com/doc/current/frontend/asset_mapper.html
- https://symfony.com/bundles/ux-twig-component/current/index.html
- https://symfony.com/blog/symfony-ux-3-8-released-the-optimization-update
- https://www.npmjs.com/package/@playwright/test?activeTab=versions
- https://www.npmjs.com/package/@axe-core/playwright?activeTab=versions
- https://playwright.dev/docs/accessibility-testing
- https://www.w3.org/WAI/WCAG22/Understanding/reflow
- https://www.w3.org/WAI/WCAG22/Understanding/contrast-minimum

## Trade-offs

Native HTML and CSS require a small amount of bespoke styling, but are lightweight, portable and usable with JavaScript disabled. Twig includes are sufficient for this scope. Playwright and axe catch common issues, not all accessibility defects. Test with assistive technology and consenting users before declaring conformance. The mock map is deliberately fictional and non-interactive; the text equivalent carries the same examples. No report, navigation, location permission or personal-data collection is enabled.

## Brand

OpenAccess remains a working name. A preliminary search found existing use in semiconductor design (https://si2.org/openaccess-coalition/); it is not legal clearance. See https://www.euipo.europa.eu/en/trade-marks/before-applying/availability for the official trademark-search process. Keep the original SVG logo provisional and replaceable. No domain registration, trademark application or commercial branding is authorized.

## Review and exit

Keep message catalogs, SVG, CSS and Twig independent of a native shell, and use the same semantic structure for later real features. When Phase 3/4 begins, compare map engines against pilot data. When dynamic UX is needed, evaluate the current Symfony UX releases and security fixes against the lock. Re-run browser, PHP and dependency checks after each adoption.
