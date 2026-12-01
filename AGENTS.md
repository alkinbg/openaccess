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
