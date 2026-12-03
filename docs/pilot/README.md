# Phase 7 — Pilot validation protocol

Status: preparation only, 2026-12-02. **No participants recruited, field inspections completed, or real navigation authorized.** The current repository provides an archived map, a synthetic community workflow and a fictional routing laboratory. Automated tests are not evidence of physical accessibility or of WCAG conformance.

## Purpose

Work with local people who have different mobility and access needs, including wheelchair and mobility-aid users, older adults and caregivers. Ask them what information they need and which situations they consider important. Do not recruit people to demonstrate that a proposed path is passable. Participants may disagree with our proposed profiles and data model. Their safety, choice and dignity take precedence over completing a task.

The roadmap's 10 km of inspected infrastructure, 20 contributors and 10 participants are planning targets, not verified coverage or a statistically representative sample. An initial worklist is a feasibility exercise; the pilot coordinator and participants select representative settings and expand or revise the scope.

## Stages and decisions

| Stage | Work | Condition to proceed |
| --- | --- | --- |
| Preparation | Pin code/data, build blank infrastructure worklist, prepare task scripts, review hazards, agree roles and recruitment invitation | PR review and technical checks; no field or participant claims |
| Local synthetic usability | Consent-based discussion and tasks with fictional examples; read-only archive exploration | Approved participant information, contact/consent process and privacy responsibilities; accessible venue or remote option |
| Infrastructure inspection | Trained local assessors measure infrastructure independently from route predictions; document missing/ambiguous objects | Approved field safety plan, measurement procedure, data rights, storage and privacy boundaries |
| Controlled comparison | Compare reviewed measurements with experimental profile rules and known restrictions, including reverse direction and no-route cases | Independently reviewed evidence model and exact target binding; no real user asked to traverse a predicted or unsafe route |
| Retest and decision | Fix and reproduce critical defects, repeat affected human/device and field checks; document remaining limitations | Human review and explicit go/no-go approval; phase 8 is not automatic |

No stage authorizes public deployment, real navigation or paid services. Issue #19 must be resolved for the intended real-data scope before collection. Resolve its privacy/consent prerequisites before involving participants; validate proposed rules with them using synthetic tasks without importing real reports. The maintainer and local pilot lead must approve any narrower offline inspection scope and its data-rights arrangements. Do not enable the development community flag for real users or store field measurements in the synthetic database. The worklist is not a route, an instruction to visit an unsafe location, or a request to measure while in traffic.

## Generate the first worklist

Apply the existing tracked migrations and import the exact archived snapshot as in [development.md](../development.md). In the disposable local development environment:

```sh
mkdir -p var/geography
docker compose run --rm app php bin/console app:pilot:plan-inspection --env=dev --no-debug > var/geography/inspection-plan.json
```

The command explicitly excludes community records even when local synthetic reporting is enabled, and refuses production. Default: up to six segments per mutually exclusive tag stratum, at most 30 total; `--per-stratum=1..25` allows a smaller/larger bounded batch. Strata in priority order:

1. Steps or step-count tag.
2. Access, direction, wheelchair or barrier tag on the segment or either endpoint.
3. Crossing or kerb tag.
4. Width or incline tag.
5. Remaining pedestrian segments.

A tag's presence is a sampling signal, not a conclusion. Within each stratum the source hash, planner revision and feature ID determine a stable rank. Prefer distinct source ways before selecting another segment on a way; do not pad small strata by misclassifying objects. Sample order is not a travel order. This is purposive stratified selection, not a population estimate or a continuous route. The archive's source segment lengths are not deduplicated physical inspection distance.

Each item identifies a source segment and both ordered node IDs. For orientation only, locate its archive geometry in the local map's text/details view, using `/bg/map?filter=pedestrian&feature=<feature_id>#feature-details` (replace the placeholder with the selected ID). Verify the actual geometry and public access before approaching; if the mapping is wrong or location unsafe, record unresolved/skipped, not a successful inspection.

Every check is initially `not-inspected` with `value: null`. The list derives from the current routing checks, including each endpoint and both direction permissions. Slope uses the original source-node order. The worklist includes a stable SHA-256 identity of its canonical JSON payload (excluding that hash field) and archived source/specification identities. No observations, contributor identities, photos or journey histories are included. Keep completed field records outside Git, CI artifacts and public issues.

## Model gaps found during preparation

The current community form supports width, kerb, slope, steps, surface, ramp and obstruction; it does not support all route checks. Access, direction, wheelchair-specific flag and physical barrier checks cannot be supplied by that form. Ordinary untagged endpoint nodes are not selectable point-report targets. The worklist explicitly labels those gaps as `attribute-unavailable` or `point-unavailable`. `available` means a corresponding field/target exists in the **synthetic** form, not that it is approved for real collection or adequate for real field verification.

Do not fill unsupported checks with defaults, infer clear endpoints from missing tags, or treat a moderation approval as field verification. Different crossings/approaches to the same node may have different kerbs or hazards; one scalar grade can hide a short steep part; a binary wheelchair flag cannot describe all people/equipment. Before real route experiments, resolve the field-verification/provenance model, directional and approach-specific measurements, non-uniform segment conditions, unmapped infrastructure, turns and crossing/level topology. Preserve old observations; validate a reviewed replacement mechanism instead of overwriting archive restrictions. Compare the revised model on synthetic counterexamples before attempting a real comparison.

A concrete candidate for review is [ADR 0007 — Field evidence and directed pedestrian movements](../adr/0007-field-evidence-and-movements.md), with 20 fictional counterexamples and a [Bulgarian review worksheet](field-evidence-review.bg.md). Neither is an accepted decision or permission to collect data; #22 stays open until the agreed model is implemented and independently validated.

## Acceptance evidence (not yet obtained)

- Named local lead and approved participant recruitment/consent process; voluntary participation with lived-experience input, not a developer-only simulation.
- Inspected representative infrastructure with traceable measurements, documented limitations and safe independent review; actual verified length and coverage reported separately from mapped length.
- Human task outcomes and manual assistive-technology/device findings; see the Bulgarian [task script](usability.bg.md).
- For each proposed experimental route, review the entire relevant topology and every required condition in the exact direction/profile independently; no unknown condition counted as safe. Test an adverse example, a closure, conflict/expiry and no-route. Keep route output private and offline until approved. Zero unresolved critical/high safety, privacy or essential-accessibility defects for the approved scope.
- Document data rights, privacy decisions, responsible roles, retention/withdrawal and incident response. Review #13, #16, #19 and #8. Name clearance before definitive public branding.
- Record code commit, archive hash, method, actual scope, dates, unresolved findings, retest evidence and accountable approval. A merged preparation PR or passing automated suite does not close #8.

## Source and methodology references

Consulted 2026-12-02:
- [W3C: Involving Users in Evaluating Web Accessibility](https://www.w3.org/WAI/test-evaluate/involving-users/) — include a range of users; combine user input with standards-based evaluation; limit conclusions to actual scope.
- [W3C WCAG 2.2](https://www.w3.org/TR/wcag22/) and [evaluation overview](https://www.w3.org/WAI/test-evaluate/) — automate what can be checked and perform knowledgeable manual evaluation.
- [Ruse municipality, accessibility programme 2024–2027 adopted 18 July 2024](https://obshtinaruse.bg/obshtinskiyat-savet-odobri-novata-programa-za-osiguryavane-na-dostapna-arhitekturna-sreda-v-ruse-za-perioda-2024-2027-g) — relevant local civic context, not an existing partnership or permission.
- [GDPR, Regulation (EU) 2016/679](https://eur-lex.europa.eu/eli/reg/2016/679/oj) — review purpose limitation, minimization, lawful basis, consent, special-category data, information and rights with the responsible controller before processing.

See [field kit](field-kit.bg.md), [governance decisions](governance.md) and [evidence log](evidence-status.md). No new runtime technology or legal/compliance certification is asserted.
