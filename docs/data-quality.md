# Evidence, accessibility and safety

Accessibility is profile-specific, directional and time-dependent. A ramp is not automatically suitable for every wheelchair. Unknown is a first-class state.

For each assessed attribute retain the source, timestamp, method, unit and verification status. Keep conflicting observations visible to reviewers. Community votes are evidence, not proof. Prioritize direct, recent measurements through a documented and testable resolution policy. Do not overwrite history. Temporary obstacles must expire or be rechecked; expiry means unknown, not cleared.

Public labels:

- Assessed compatible with the selected profile (not a guarantee).
- Known constraint violation.
- Unknown or incomplete evidence.
- Conflicting or stale evidence requiring review.

Show unknown and known-incompatible segments differently using text and patterns, not color alone. Route summaries disclose assessed distance and unassessed segments. Never publish demo data as real infrastructure observations.

Collect only data required for the purpose. Obtain permission for contributed imagery and blur identifiable bystanders and plates before publication. No medical diagnoses, home locations or public travel histories are needed. Separate OSM-derived data, independent evidence and imagery logically and document licensing and attribution obligations before release.

## Pilot release gates

- Representative test routes manually reviewed with consenting users and local accessibility advocates.
- Routing tests for direction, slopes, unknown values, disconnections, stairs, temporary closures and contradictory evidence.
- Keyboard, screen reader, zoom, touch target and contrast checks against WCAG 2.2 AA goals.
- Accessible feedback and correction flow; moderation capacity and incident response agreed.
- Explicit no-route and missing-data states; no unconditional safety claims.

## Phase 5 provisional resolution policy

Use [ADR 0005](adr/0005-independent-community-evidence.md). Each approved record has an observation timestamp and explicit expiry, and remains in history after an approved correction. Active contradictory values for the same target/attribute are flagged rather than automatically reconciled. The 180-day/24-hour defaults are provisional; approval does not mean inspection, compatibility, or safety. No replacement of OSM tags.

## Phase 6 research policy

[ADR 0006](adr/0006-constrained-routing-laboratory.md) defines required segment/endpoint evidence checks, directional slope, strict and exploratory policies, conservative archive restrictions and conflict handling. A current publication-reviewed observation is not field verification. The shortest test path is secondary to minimizing distance with unknown conditions. Unknown distance is counted once per directed segment, even when several required attributes are missing. No real route is published before pilot validation.

## Phase 7 preparation

The [pilot validation protocol](pilot/README.md) separates planned objects, field measurement, independent review and participant feedback. The blank worklist is not verified coverage. Required route checks missing from the current synthetic report form, unselectable endpoint nodes and approach-specific/topology gaps must be resolved before controlled actual route comparisons. No positive default, real-data import, live navigation or release is authorized. Human and operational gates remain open.
