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

## Technology verification and decision autonomy

- The maintainer's technology suggestions are inputs, not mandatory dependencies. Choose the simplest verified solution that best serves the user need, even if it differs from an earlier proposal. Record the rationale and trade-offs.
- Before adopting or upgrading any package, tool, provider or integration, consult current official documentation, release metadata, security advisories, license and costs; check the real repository and dependency lock. Cite dated sources in an ADR or decision note.
- Test installation, lock consistency, functionality, accessibility, performance and failure behavior as relevant. Distinguish declared compatibility, automated checks, visual review and real-world evidence. Do not claim conformance or completed testing without evidence.
- Keep experimental UX Native and external rendering integrations optional until device testing and lifecycle risks are understood. Do not introduce paid dependencies, personal-data processing or public releases without approval.

## Delegated implementation authority (2026-12-01)

The maintainer delegates routine architecture, technology selection, implementation, testing, bug fixes and technical delivery decisions to the engineering agent within the authorized phase. Do not request approval for each ordinary reversible decision, file transfer or verified PR. Use focused PRs; merge only after required checks, applicable review, actual evidence and conflict checks pass, using an expected head SHA. Do not bypass repository protection or conceal failing checks. Continue to stop at the phase boundary and summarize verified outcomes, decisions and remaining risks. Do not treat this delegation as permission for paid services, public production deployment, destructive operations, or waiving real-world accessibility/safety gates. These require explicit approval or appropriate human evidence.
