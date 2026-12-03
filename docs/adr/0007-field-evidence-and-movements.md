# ADR 0007 — Candidate field evidence and directed pedestrian movements

Date: 2026-12-02. **Status: proposed, not accepted or implemented.** Tracks #22 within #8.
This decision requires review by the local field lead, accessibility/lived-experience
participants and the responsible pilot decision-makers. It is not a measurement
standard, data-collection authorization, or route-safety claim.

## Context and scope

The archived pilot graph has 1,036 source segments and 975 endpoints. PR #21
generated a blank sample of 27 segments with 540 checks, 385 unsupported by the
synthetic community form. All checks remain uninspected.

In the existing implementation:

- `PilotGraphBuilder` binds `from_*` and `to_*` checks to source node IDs,
  regardless of which segment meets that node. That is insufficient when two
  approaches to the same crossing have different kerbs or clearances.
- `Traversal::CHECKS` and `ConstraintEvidence` represent one constraint at a time;
  the current slope is a single signed value, not measured extrema and coverage.
- `PilotRoutingRepository` reads publication-approved community observations.
  `TraversalPolicy` evaluates these for the existing research experiment, not
  independent field verification. A positive synthetic result is not actual
  accessibility evidence.
- The current graph connects matching source node IDs. This is a useful candidate
  topology, not proof that every ordered movement through a junction is possible.

Keep ADR 0006, the map, the synthetic community workflow and the archived audit
unchanged while this decision is reviewed. Do not feed real records into them.
Do not widen the public API, start Phase 8, add dependencies, or migrate storage
on the basis of this proposal.

## Candidate decision: exact target, independently verified fact, movement

Use three separate concerns: immutable target identity, measured evidence and
policy evaluation. Keep measured facts independent of profile limits. The
following are logical records, not an accepted schema or storage/API contract.

### 1. Target identity

Bind every record to the exact archived source and extraction identity
(`source_sha256`, `query_sha256`), plus the reviewed topology revision and an
unambiguous object identity. A changed archive, geometry, segment ordinal,
endpoint order or topology revision requires an explicit reviewed rebind;
never inherit evidence by proximity or by an OSM ID alone. Retain the old binding.

| Scope | Identity in the bound topology | Examples |
| --- | --- | --- |
| Segment | source feature ID + ordered A/B endpoint IDs | Surface, minimum clear width, steps; include covered extent |
| Directed segment | segment identity + A-to-B or B-to-A | Direction permission, grade extrema, directional restrictions |
| Approach | segment identity + endpoint A or B + entering or leaving the segment | Kerb, threshold, clearance, level change at that end |
| Transition | junction identity + exact incoming directed segment + exact outgoing directed segment | Turn clearance, crossing connection, change of level, explicit movement restrictions |
| Node-wide | source node ID; only explicitly assessed node-wide conditions | A closure covering the entire junction; not a shared positive kerb value |

Approach identity distinguishes entering a segment from leaving it. A transition
is ordered: the reverse movement is not inferred. A node-wide restriction may
block affected movements; a node-wide positive cannot establish all approaches.

For non-uniform conditions, identify measured extent along the original ordered
segment (for example a bounded normalized start/end fraction with a defined
precision and a documented reference geometry), including gaps. Confirm this
choice with field users before choosing the encoding. An observation at one
location cannot establish the remaining segment. When segmentation changes,
retain an explicit mapping and review; no automatic transfer. Unmapped or
ambiguous infrastructure requires a separately reviewed candidate topology
correction with its own identity and source provenance; never edit the archived
OSM snapshot or silently connect coincident geometry.

### 2. Evidence and history

Candidate minimum information for each infrastructure observation:

| Concern | Proposed information |
| --- | --- |
| Identity | Immutable observation ID, evidence kind, exact target binding, attribute and coverage |
| Result | Typed fact or explicit unknown/skipped/unresolved state; no positive default |
| Method | Measurement or documentary method, instrument/reference and conditions, units, uncertainty or reason unavailable |
| Time | Observed-at UTC, recorded-at UTC, explicit expiry/recheck policy revision |
| Verification | Independent review event, scope, decision, time, provenance reference and limitations |
| History | Correction/supersession references, dispute/withdrawal events, and explicit reason |
| Rights | Approved evidence-source/license scope and restricted provenance reference |

No contributor identity, contact, diagnosis, personal trip history, or images in
a routing snapshot. The first proposed scope is offline infrastructure facts
without photos. Identity and review accountability, if required, are resolved in
the separately approved restricted process (#19), not exposed in Git or API.
Synthetic fixtures and publication-reviewed community observations never gain
field-verified status merely because they use a similar representation.
A real collection store, identifier policy, review authority, legal basis,
retention and access controls must be agreed before implementation for real data.

Use separate append-only observations and review events as a candidate model.
A correction does not change the original. Resolve at a single explicit UTC
instant: ignore future observations/reviews; exclude expired, withdrawn,
unreviewed or rejected positive evidence; a superseded record cannot revive
automatically when its replacement expires. Contradictions and disputed
bindings need review. A credible unresolved restriction is not cleared because
a new positive record exists. Preserve archive restrictions; any proposed
replacement requires explicit independently approved resolution for the same
target and restriction, justification and time scope. Until such a resolution
policy is approved and tested, keep the restriction blocking.

For numeric facts, retain the measurement and its uncertainty bounds in the same
canonical unit. Use integer millimetres for dimensions and signed integer tenths
of a percent for longitudinal and cross grade, subject to confirming sufficient
precision. Round bounds outward if converting. Do not use an assumed error of
zero. An uncertainty range straddling a profile threshold is not positive
evidence. The proposed conservative comparison admits a minimum only when its
lower bound meets that minimum, and a maximum only when its upper bound meets
that maximum. Missing precision, uninspected extent or uncertain target binding
prevents strict positive admission. Units and measurement tolerances remain
subject to field review.

Record minimum free width over inspected extent, actual barrier type and clear
opening, surface characteristics, step count and ramp geometry separately.
For a non-uniform longitudinal grade, retain signed minimum and maximum
including short steep portions, not merely the average. Where both directions
are legitimately represented by the same measured extent, reversing the
reference axis maps the signed bounds [min, max] to [-max, -min]; it does not
imply reverse access permission or reverse approach/turn compatibility. Cross
grade is a separate quantity; agree a reference orientation and assessment
rule. Do not translate `wheelchair=yes`, a ramp tag, or a generic barrier-clear
flag into profile compatibility. Review whether the existing wheelchair flag
should be treated only as a documented restriction instead of a required
positive fact in the eventual field policy.

### 3. Movement and route policy

The candidate graph is a sequence of directed segments plus explicit ordered
transitions. Start and finish require the exact permitted endpoint approach;
they cannot bypass a required kerb or other level change. Check each segment
and the exact entry/exit approaches, then the transition to the next segment.
A route must not use a turn between two individually compatible segments
unless that specific movement is independently supported. Distinguish a missing
transition from a known prohibited transition; neither is admitted in strict
field comparison.

A candidate implementation after acceptance is an adapter that constructs
eligible movement states keyed by incoming directed segment, with explicit
start/finish states. Evaluate constraints outside the path-search algorithm.
Count each traversed segment length once; do not invent positive lengths for
junction transitions to satisfy the existing positive-length arc DTO. Preserve
the old research graph and re-use the lexicographic search only after proving
cost and eligibility semantics. Compare against an independent reference search
on small directed movement graphs. Decide the exact representation and bounds
after measuring fixture complexity; no additional routing engine is needed to
review this model.

For strict **field** comparison, all applicable facts must be current,
independently reviewed for the exact target and sufficient extent, consistent,
and within an explicitly agreed profile. Missing, stale, partially measured,
conflicted or ambiguous evidence cannot be marked compatible. A restriction
blocks until a reviewed resolution is permitted. Preserve distinct reasons and
source references for review. Do not silently downgrade strict to exploratory.
Exploratory research remains fictional until explicitly authorized; it cannot
be presented as directions. A negative result means no qualifying path in
that evaluated graph, not no real-world path.

No new profile thresholds or expiry durations are adopted here. Agree them
with participants and field expertise. If the agreed model cannot express a
required condition, the strict field evaluator must fail closed rather than
dropping the condition. Keep any future actual controlled comparison private,
offline, and separately authorized.

## Review cases before implementation

All examples below are invented engineering counterexamples, not facts about
Ruse, field measurements, standards or profile recommendations. Numeric limits
are illustrative test inputs only; all unrelated requirements in each case are
assumed independently satisfied in the hypothetical fixture.

| ID | Fictional setup | Proposed strict outcome |
| --- | --- | --- |
| FE-01 | Two approaches meet one node; one has 10 mm kerb, another 65 mm; fixture maximum 20 mm | First may pass; second blocked. No shared positive node value |
| FE-02 | Approach at A is measured for leaving a segment; entering remains unknown | Entering is not admitted |
| FE-03 | A-to-B grade extrema -2% to +6%; reverse grade is -6% to +2%; fixture uphill 7%, downhill 3% | Forward grade passes; reverse grade blocked; neither direction permission inferred |
| FE-04 | Mean grade +2%, local measured extreme +9%, fixture uphill limit 6% | Blocked; mean does not hide extreme |
| FE-05 | Width 910 mm with bounds 890–930 mm; fixture minimum 900 mm | Uncertain, not admitted |
| FE-06 | Measured width bounds 900–920 mm; fixture minimum 900 mm; entire extent reviewed | Width check may pass at the inclusive boundary |
| FE-07 | One part measured clear; remaining extent uninspected | Unknown extent, not admitted |
| FE-08 | Two segments individually pass; exact turn has a barrier or no reviewed level connection | No strict movement; choose a different supported turn or return no qualifying path |
| FE-09 | Coincident coordinates on different levels or distinct unmapped edges | No inferred connection |
| FE-10 | New source snapshot retains OSM ID but changes ordinal/geometry | Prior positive not inherited without reviewed exact rebind |
| FE-11 | Current positive publication-approved report; no independent field review | Unknown for strict field comparison |
| FE-12 | Two active independently reviewed contradictory values, or ambiguous approach assignment | Review required, not admitted |
| FE-13 | Positive replacement expires or is withdrawn | Prior superseded positive does not revive; unknown or unresolved restriction |
| FE-14 | Archived steps/restriction, positive ramp/clear report, no approved resolution | Archive restriction remains blocking |
| FE-15 | Review occurs after evaluation instant; or observation expires exactly at it | No active positive at that instant |
| FE-16 | Complete field evidence except the exact start or finish approach | No strict route; start/end may not bypass checks |
| FE-17 | Known closure at one approach; other approach has no proven route | No strict candidate; report why, never silently switch policy |
| FE-18 | Missing cross-grade measurement where the agreed profile requires it | Unknown, not admitted; longitudinal grade cannot supply it |
| FE-19 | Fully reviewed fictional alternate path with an approved transition and supported approaches | May admit; cost counts each segment exactly once, no invented transition length |
| FE-20 | Same node but different incoming movements, one allowed onward and one forbidden | Keep separate search states; do not merge by node ID alone |

After acceptance, convert agreed cases into focused unit tests, deterministic
synthetic graph fixtures and independent reference comparison. Add tests for
invalid bounds/units, exact threshold boundaries, partial extent, start/end,
review history, duplicate/conflicting records, graph revision and no-route.
Extend integration tests only after the storage boundary is approved. Verify
existing archived import, worklist, routing audit and browser regressions still
pass. Retain exact-head CI and review evidence; none of these cases has been
executed by this documentation change.

## Test-only feasibility experiment

The test namespace now contains a small, bounded movement-state search
(`tests/Support/Pilot/SyntheticMovementSearch.php`) and fictional PHPUnit
counterexamples (`tests/Unit/Pilot/SyntheticMovementSearchTest.php`).
It consumes pre-assessed tri-state flags, not actual measurements, and proves
nothing about evidence provenance, uncertainty, field verification or real
route compatibility. It has no production service, persistence, API, or
connection to the archived graph. The cases cover parts of FE-01, FE-02,
FE-08, FE-09 and FE-16–FE-20: separate approaches, explicit ordered movement,
exact start/finish binding, unknown/forbidden states, alternative arrivals
and segment-only length. Other review cases and independent algorithm
comparison remain open. This experiment is a candidate for discussion,
not acceptance of R1–R7. Execution and exact-head CI evidence must be
reported separately.

### Single-fact numeric experiment

The separate test-only `SyntheticNumericEvidence` and `SyntheticNumericPolicy`
exercise numeric intervals in `SyntheticNumericPolicyTest` (29 cases).
The fixture ID encodes revision and direction for exact string matching; it is
not an implementation of real source/topology binding. The fixture accepts
only fictional targets. It distinguishes missing measurement/precision, partial
extent, absent method, publication-only review, future review, expiry at the
evaluation instant, wrong attribute/target, incompatible and uncertain bounds.
A measured local grade extreme is compared as its own numeric fact; grade
reversal and combining extrema remain unimplemented. Limits are illustrative
inputs and numeric ranges are fixture-validation bounds, not design standards.

This isolated single-fact comparison cannot establish traversability. It has no
reviewer authentication, actual method validation, actual geometry coverage,
record lifecycle, conflict resolution, archive-restriction reconciliation,
storage, or connection to the movement search. R1–R7 remain open. No production
field evaluator, actual collection, release or change to the routing policy is
authorized by these tests.

### Fictional history experiment

`SyntheticEvidenceRecord`, `SyntheticEvidenceHistory` and 32 PHPUnit cases
exercise a bounded, single-numeric-attribute history using the existing
single-fact comparison. Record IDs are unique, corrections must reference
an earlier record with the exact same fixture target and attribute, and
a correction becomes effective only after independent review before expiry,
withdrawal or dispute. Once effective, later expiry or withdrawal cannot
revive the replaced entry. Parallel reviewed replacements and disjoint
current measurement intervals are conflicts. An unresolved dispute requires
review. A historical independently reviewed restriction is not silently
cleared by a new positive value. The fictional archive-restriction flag
always blocks. These are conservative candidate rules; in this experiment
there is deliberately no dispute, branch or restriction resolution path.

The record stores optional withdrawal/dispute instants for fixture purposes,
not an actual append-only review event ledger. The model assumes numeric
intervals describe the same attribute, extent and target; it does not prove
that two actual observations are comparable. Pending/unreviewed restrictions
are outside this experiment, not evidence that real reports may be ignored.
Reasons, authorized resolution and review/rebind authority still require R1–R7.
The tests compare outcomes in original and reversed record order, and reject
invalid correction links. No production service, data ingestion, field
verification, migration or integration with actual graph/evidence is added.

### Directional grade experiment

`SyntheticGradePolicy` and 31 PHPUnit cases exercise FE-03, FE-04 and
FE-18 using the single-fact numeric comparison. The minimum and maximum
signed longitudinal extrema are bound to an exact fictional source axis
and must agree on the observation instant and method for a positive result.
In the reverse direction, the interval [min,max] becomes [-max,-min].
The test policy implements this by exchanging the uphill/downhill limits
in the fixed reference axis, without changing the original records.

The cross-grade fact is defined here as the signed extremum of absolute
magnitude over the entire assessed extent, not the mean or one local
reading. It uses a symmetric absolute limit in either direction. A missing,
expired, uncertain or incomplete required fact cannot yield a positive
grade result; a known incompatible grade blocks. This is a proposed
measurement convention for discussion, not an accepted field procedure.
The matching time/method is only a fixture consistency check, not proof
of a real shared inspection or complete geometric coverage. The numeric
ranges and limit values are test inputs, not accessibility standards.

A grade-only positive result does not authorize either direction of travel.
Approaches, transitions, access, surfaces, clearances and all other agreed
constraints remain separate. This prototype does not resolve history or
conflicts for a grade envelope, integrate with the movement search or
implement a full field evaluator. No production service, schema, API,
dependencies or real evidence ingestion changed. R1–R7 and field validation
remain open.

### Composed fictional route experiment and independent search comparison

`SyntheticRouteExperiment` combines the existing numeric, history, grade
and movement test helpers. A directed fixture segment derives its direction
and endpoint order from its source-axis identity; width and entry/exit kerbs
have exact direction-specific targets. All three histories must be compatible,
the longitudinal and cross-grade checks positive, and explicit access and
approach flags true. Ordered transition and start/finish eligibility are still
explicit fixture flags. Both directions of one axis must agree on geometry
and grade records. More than one grade record for an attribute, a correction,
or unresolved grade history prevents admission; the experiment deliberately
does not select a grade envelope from a history before R1–R7 are agreed.

The composition tests exercise alternative routes and no-route outcomes
when width, kerbs, access, approach, grade, history or movement evidence
is insufficient. They include asymmetric grade limits and separate reverse
approach evidence. An independent exhaustive simple-state-path enumeration
compares movement-search distances over eight deterministic five-node graphs,
all 160 ordered distinct endpoint pairs, and repeats comparisons with reversed
input ordering. It checks search on pre-assessed fictional flags; it is not
an independent verification of the full measurement and history policy.
The composed experiment returns distance or no-route, not path or reasons.

This remains a bounded test-only prototype. Access/entry/exit and transition
flags stand for unmodelled fixture facts, not authenticated real evidence;
the numeric histories and grade convention are not approved field standards.
The independent comparison does not establish real accessibility or coverage,
grade history resolution, complete physical constraint representation,
archive restriction replacement, or a full field evaluator. No application
code, database, API, dependencies or actual field evidence is changed.
R1–R7, independent review, exact-head CI and actual pilot validation remain
required.

### Internal review corrections

A reviewed correction referencing a parent without independent review at
the correction's review instant now yields `review-required`. A later
parent review does not retroactively resolve that link; a separate approved
resolution procedure would be required. This prevents a broken correction
chain from leaving an older ancestor eligible after the descendant expires.

The composed route fixture rejects records whose target/attribute do not
belong to the containing directed segment, its exact approaches or shared
grade axis. It also rejects inconsistent reuse of an immutable record ID
across the entire fixture graph. Identical grade records shared by both
directions remain permitted. The earlier wrong-target routing case now
rejects malformed input rather than merely ignoring it: otherwise a
misfiled contradiction could be silently omitted from the intended target.

These are deliberately conservative synthetic rules pending field/governance
review, not an accepted real correction or storage policy. The focused
regressions cover unreviewed and late-reviewed parents, descendant expiry,
foreign target/attribute and conflicting IDs across segments.

## Alternatives and unresolved decisions

- Adding more scalar node tags is smaller but cannot model asymmetric
  approaches or ordered turns; reject as a sufficient field model.
- Directly changing OSM/source geometry or mixing real field evidence into the
  community sandbox loses provenance and violates the pilot boundary; reject.
- Replacing the complete graph/routing system now is premature; first review
  a bounded movement adapter and validate with synthetic cases.

Open decisions: physical matching/coverage method and granularity; direction
and crossing/turn semantics; valid units, uncertainty, field methods and
profile constraints; authority for review/rebind/restriction resolution;
freshness and dispute/correction rules; data rights, roles and approved storage.
Use the [Bulgarian review worksheet](../pilot/field-evidence-review.bg.md) to
discuss these questions before choosing a schema or implementing the field
evaluator. #13, #16, #19 and #22 remain open. No real data, human review,
collection approval, conformance or launch is claimed.
