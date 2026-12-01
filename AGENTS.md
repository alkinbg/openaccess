# Engineering instructions

- Read docs/architecture.md, docs/data-quality.md and the relevant ADR before implementation.
- Use Symfony-native patterns, PHP 8.4+, strict types, explicit dependencies and focused services. Keep controllers thin. Add abstractions only for actual boundaries.
- Preserve unknown accessibility values; never coerce null into accessible or inaccessible.
- Use integer millimetres for physical dimensions and signed percent for directional slopes. Validate units, geometry and ranges. Store dates in UTC.
- Write migrations explicitly. Use parameterized DBAL queries for spatial operations. Do not perform destructive schema changes or commit secrets.
- Treat every citizen report as untrusted input. Validate uploads, strip metadata, quarantine and review media before publication.
- Keep all public interfaces accessible and localizable (en, bg). Provide a non-map alternative for essential information.
- Tests must cover unknown data, contradictory evidence, stale observations, route constraints, authorization and privacy. No fabricated test results.
- Make small pull requests. Document assumptions, migrations, tests and risks. Never present unverified routes as safe.

## Phase-based delivery

- Read docs/roadmap.md and the active phase tracking issue. Work autonomously on tasks within that phase, with focused commits and PRs. Do not pause for approval of routine reversible implementation details.
- Keep scope within the current phase. At its boundary, report acceptance criteria, test evidence, known blockers, design decisions and PR links; stop before starting the next phase. Do not claim completion with unmet required gates.
- Escalate irreversible or material decisions (paid resources, public production deployment, data licensing, privacy, safety or destructive changes). Never buy a domain, provision a paid service or publish live navigation without explicit authorization.
- Do not silently add an external vendor dependency. Make infrastructure portable and record migration or exit paths.
