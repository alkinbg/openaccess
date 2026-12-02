# Pilot governance — decisions required

Status: proposal, not approved privacy notice, legal advice, data license, or authority to collect. Issues #8, #13, #16 and #19 remain open. No institution, person or role holder is deemed to have accepted responsibility merely because this file exists.

## Responsibilities to agree

| Role | Decision and responsibility |
| --- | --- |
| Maintainer / project representative | Approve intended pilot scope, expenditures, public name, deployment and go/no-go; agree who acts as controller |
| Local coordinator | Accessible recruitment and venue; consent information; safe scheduling and cancellation; participant contact separated from technical results |
| Field lead | Approve safe inspection methods, instruments, location identification, exact observation provenance and second review |
| Accessibility reviewer | Manual standards/device evaluation and lived-experience tasks; require correction and retest |
| Evidence reviewer | Distinguish archive, synthetic, reviewed and actually field-verified observations; resolve disagreements without silently deleting history |
| Privacy and security responsible person | Establish lawful processing, storage/access, notices, rights/withdrawal, retention, incident response and data rights; authorize each collection scope |
| Technical maintainer | Reproducible tests, gates, fixes, documented limitations and rollback; keep real navigation disabled until approved |

One person may perform several roles for a small pilot, but independent review is needed for safety-critical measurements and release decisions. No self-certification of an experimental route. Named responsibilities and contact channels must be agreed outside this public repository.

## Proposed data boundary

- Existing archived OSM geometry and tags: ODbL attribution and source lineage remain separate from software AGPL licensing. The inspection worklist derived from that archive retains its attribution. Verify obligations for any combined or exported database; do not assert that separating tables alone resolves licensing.
- Synthetic accounts, observations and images: disposable local/CI only, never mixed with actual participant information.
- Recruitment and consent: if necessary, keep contact and consent records in a separately approved restricted location, never GitHub/CI, public issues, map exports or application test databases. Confirm the controller, lawful basis, notice, access, retention/deletion, withdrawal contact and applicable special-category rules. Permission to participate is not blanket permission to publish information. Do not solicit diagnoses or identifiable movement histories.
- Infrastructure observations: plan minimum facts, source identity, direction/approach, method, uncertainty, time and review provenance. Approve an independent contribution license and storage/review policy before collection or publication. The existing community schema is not yet a field-verification model; no automatic ingestion.
- Photos: exclude from initial fieldwork. Before enabling actual imagery, resolve #19, including secure isolated processing, right to use, exact redacted-derivative preview, withholding by default, takedown and deletion. Sanitizing EXIF is not sufficient to remove identifying content.
- Findings: public engineering issues may contain a minimally described, non-identifying defect with a fictional reproducer. No raw interviews, consent sheets, precise journeys, identifying screenshots, metadata, or unreviewed field records in public artifacts. Pseudonymized records can still be personal data; assess disclosure risk before publishing aggregates.

## Before collection: approval record

The accountable project representative and appropriate privacy/legal reviewer must decide:
- purpose, intended scope, lawful basis for each necessary category of personal data and applicable special-category requirements;
- who controls/processes it, accessible information notice, consent/withdrawal where relied upon, data subject rights and contact;
- exact allowed fields, data licenses, storage/access, retention and deletion/takedown, including backups and security logs; no indefinite retention by default;
- physical safety, independent measurement/review process, moderation and escalation capacity;
- credential/access operations, privacy incident and software safety stop process, release approval.

These decisions must be documented before their respective activity starts; this file does not decide a legal basis or license on behalf of contributors. GDPR Articles 5–7, 9, 12–22, 25 and 32 are relevant to the review (official [regulation](https://eur-lex.europa.eu/eli/reg/2016/679/oj), consulted 2026-12-02). Avoid circular gates: synthetic user tasks can inform the future real-data rules only after approving the limited participant-contact/feedback scope; real measurement import and media publication remain independently blocked until their own requirements are met.

## Stop and retest

Treat any misleading route-safety claim, missing hard restriction, exposure of private data, or blocked essential accessible workflow as a stop condition for the affected pilot activity. Record a minimal non-identifying technical issue, suspend the unsafe function/experiment, review the cause, fix with regression tests and repeat the affected human or field evaluation. An automated pass cannot overrule an unresolved safety observation. Never ask a participant to take a risk to verify a fix.
