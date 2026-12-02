# ADR 0005 — Independent, moderated community evidence

Date: 2026-12-02. Status: implemented for local review; verification required before acceptance.

## Scope and dependencies

Phase 5 is a local synthetic-data pilot, not a public submission service. OPENACCESS_COMMUNITY_ENABLED defaults to 0; all community endpoints and account provisioning require explicit opt-in and dev/test environment. Production is denied even when the flag is true. Do not collect actual personal information, actual contributor observations or identifiable imagery before the pilot/release approvals.

Use the existing Symfony 8.2/DBAL/Twig modular monolith, native Symfony SecurityBundle (form login, CSRF, password hashing, session refresh and voters), RateLimiter and Lock (single-host file-backed locks/cache). No ORM, JWT, external identity provider, message broker, cloud storage or paid dependency. The dependency-resolution job https://github.com/alkinbg/openaccess/actions/runs/46824025887 installed 13 new packages and changed no existing package versions; composer validation and audit passed. The exact resulting lock SHA-256 is 0134d84575695b3940954ab2a20ffcc2a251e3ebbfb6b4edd954e273556c0b67. Normal CI must use this lock. PHP GD with JPEG/PNG and fileinfo provides local bounded image re-encoding. Reassess storage, malware isolation, shared limiter/session storage and operational limits before a public multi-instance deployment.

Sources checked on 2026-12-02:
- https://symfony.com/doc/current/security.html
- https://symfony.com/doc/current/security/user_providers.html
- https://symfony.com/doc/current/security/csrf.html
- https://symfony.com/doc/current/rate_limiter.html
- https://packagist.org/packages/symfony/security-bundle
- https://packagist.org/packages/symfony/security-csrf
- https://packagist.org/packages/symfony/rate-limiter
- https://packagist.org/packages/symfony/lock
- https://www.php.net/function.imagecreatefromstring
- https://cheatsheetseries.owasp.org/cheatsheets/File_Upload_Cheat_Sheet.html
- Symfony v8.2.0 UserInterface, UserProviderInterface, HttpUtils and Voter source contracts.

## Data and authority

Provision pseudonymous test accounts through a local CLI with hidden password input. No signup, email, password recovery, public contributor identity, GPS tracking or medical profile. Password hashes use Symfony's automatic hasher; the session serializes a CRC32C comparison value rather than the stored hash. Login is CSRF-protected and throttled; logout is POST/CSRF. Per-account reporting and review limits use the Symfony limiter with local locks. Server-side object-level authorization distinguishes owner, moderator, and public reader; moderators cannot review their own submissions. All community responses are no-store and noindex.

One immutable structured observation targets an eligible mapped pedestrian edge or mapped point in the exact archived geographic snapshot. It retains snapshot provenance, attribute, typed value, UTC observation date, expiry, method (derived from attribute), submission identity and optional predecessor. Width/kerb use integer mm, slopes integer tenths of a signed percent in original segment direction, steps integers, surface/ramp/obstruction closed codes. Unknown is absence of assessed evidence, never a zero value. No free-text narrative or arbitrary coordinates; new/unmapped infrastructure requires a later reviewed design. Road-context geometry is not a sidewalk. A correction is another record, linked to the same owner's earlier approved record/target/attribute; a pending or approved correction prevents branching. Approval supersedes earlier evidence without deleting it. A rejected correction leaves its predecessor active. Request-key idempotency is scoped to the author; same key/different canonical content is rejected. Account row locking serializes retries and corrections. Moderation is an append-only one-time decision, serialized by an observation row lock and committed with any redacted derivative. Application code never updates or deletes observations or review rows.

The public representation is an explicit allowlist, not the database record. It contains only the approved evidence, source hash, measured value/unit/method, observation/expiry/review times, predecessor and evidence state. No author or reviewer identifiers, account data, idempotency keys or private image access. GET /api/v1/reports/{id} exposes approved records in local mode only; POSTs are browser forms with CSRF and 303 redirects rather than an extra JSON mutation API. The map shows approved independent observations in object details, not as OSM tags or routing ratings.

## Freshness and disagreement

Permanent attributes have a provisional 180-day evidence lifetime; temporary obstruction observations expire after 24 hours. These are engineering defaults for the synthetic pilot, not validated physical freshness rules. Expired evidence becomes unknown. Approved, non-expired, non-superseded observations with distinct values for the same target/attribute are flagged as conflict, even if submitted by the same person. No majority vote or automatic resolution. Superseded, stale and conflicting records remain inspectable. Approved means reviewed for publication, not field-verified, and cannot prove a safe route. The public lists show the latest 50 items, while conflict detection checks all active observations; pending review lists show the oldest 50. Add operational pagination and resolution policies when usage justifies them.

## Media

Only JPEG/PNG, 8 MiB upload, 12 MP pixel cap, 6000 px source side cap, normalized to at most 1600 px and 2 MiB. Check actual MIME and dimensions before decoding; re-encode pixels into new JPEG, never store original filenames/bytes or original EXIF/IPTC. EXIF orientation is not interpreted; manual review is required. Store sanitized private content in the database with a SHA-256 checksum, not a public filesystem path. Private media is only available to owner/moderator. The default is withholding all photos. A moderator explicitly chooses a reviewed derivative, confirms privacy review, and can paint up to 10 opaque pixel rectangles with 8 px padding. The original sanitized image remains private; only the separately stored reviewed derivative may be read publicly in local mode, and only for an approved report. No automated face/plate recognition or guarantee of redaction completeness. Redaction needs competent human review; uncertain images must be withheld.

Before real data collection/public release: agree contribution license, consent/privacy notice, retention/deletion and withdrawal handling, credential recovery/revocation, moderation capacity, abuse handling, secure media processing and review of derivative before publication. A real release must not rely on a simple noindex tag. The production guard, no actual personal-data collection, #13 and #16 remain explicit gates.

## Verification

Run the locked CI and actual archived PostGIS import, integration tests for idempotency, authorization, corrections, expiry/conflict, media integrity and privacy, functional tests for CSRF/access, and localized browser workflows with synthetic accounts and images. Inspect desktop and 320 px layouts. Automated checks are not WCAG conformance or real-world accessibility validation. Stop before Phase 6.
