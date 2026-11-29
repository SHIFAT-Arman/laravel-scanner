# Admin QR Scan Log Plan

## Goal

Give admins a reliable answer to “what QR was scanned last?” and a searchable history of QR scan activity, without changing the existing receipt semantics.

The latest row in the admin scan log is the last camera QR attempt. Duplicate scans remain visible, so the log shows both first scans and later “Already received” scans.

## Scope

### In scope

- Record each QR-camera scan attempt from the existing Staff/Admin scanner.
- Record the scan time, authenticated staff/admin user, attendee UUID when resolved, a safe attendee-name snapshot when available, and an outcome.
- Distinguish camera QR scans from manual UUID/AIUB ID searches.
- Add an admin-only, newest-first log page with pagination and basic filters.
- Show the latest scan clearly and allow admins to search by attendee UUID/name, staff member, outcome, and date range.
- Preserve logs when an attendee is later deleted.

### Explicitly out of scope for the first version

- Raw QR payload storage, IP addresses, user agents, GPS, or device fingerprinting.
- A separate “scan history” column on every attendee row; the log page answers the requested question with less duplication.
- Export, retention automation, analytics dashboards, or real-time updates.
- Changing `received`, `received_at`, duplicate-scan behavior, or the existing staff scanner flow beyond emitting the log event.

## Current flow to extend

1. The scanner page receives either a camera result or a manually entered identifier.
2. `LookupAttendee` resolves an attendee using the UUID or AIUB ID.
3. `MarkAttendeeReceived` performs the existing atomic first-receipt update.
4. Admin access is already enforced by the `admin` middleware and `User::isAdmin()` checks.
5. Admin navigation currently lives in the app sidebar, while the attendee management page is already a paginated Livewire page.

The log must be attached at the scanner boundary, not inferred later from `attendees.received_at`: that field only records the first receipt and cannot tell us about duplicate scans, failed QR lookups, or who scanned.

## Proposed data model

Add a `scan_logs` table and `ScanLog` model.

Suggested columns:

- `id` — normal database primary key.
- `user_id` — nullable foreign key to users with `nullOnDelete`, preserving history if a staff account is removed.
- `attendee_uuid` — nullable UUID/string; do not add a cascading foreign key because logs must survive attendee deletion.
- `attendee_name` — nullable snapshot for readable history after attendee edits/deletion.
- `source` — `qr` or `manual`; only `qr` is part of the requested admin log, but retaining the distinction prevents manual searches being misreported as scans.
- `outcome` — bounded values such as `received_now`, `already_received`, `found_unreceived`, `not_found`, and `invalid`.
- `scanned_at` — timestamp, indexed for newest-first queries.

Do not store the raw submitted string. Invalid or unknown QR input should be represented by its outcome only.

Useful indexes are `(scanned_at)`, `(attendee_uuid, scanned_at)`, `(user_id, scanned_at)`, and the fields used by the chosen date/outcome filters. Confirm the PostgreSQL index strategy against the actual query shape during implementation rather than adding speculative indexes.

## Event timing and outcomes

- Create one log row when a camera QR result is processed, including unsuccessful attempts.
- A valid, unreceived attendee is logged as `found_unreceived` at lookup time; when the existing Mark received action succeeds, the same scan interaction should be represented as `received_now` rather than creating a second scan row.
- A valid attendee already received is logged as `already_received`.
- An unknown or malformed QR is logged as `not_found` or `invalid` without storing the payload.
- Manual UUID/AIUB searches must not appear as QR scans; they may either be omitted from the table or be stored as `source=manual` and excluded by the admin QR-log view. The implementation should choose one consistently, with omission preferred for the smallest dataset.

The implementation should avoid creating two rows for one camera scan when lookup and receipt marking are separate Livewire calls. If correlating the two calls is awkward in the existing component, log the resolved scan once at lookup and keep the receipt outcome in the attendee record; do not compromise the atomic receipt update just to improve the label.

## Admin UI

Add an admin-only “Logs” navigation section with a “Scan logs” submenu item and Livewire page.

Page behavior:

- Put a compact “Last scanned QR” summary at the top showing time, attendee/name or “Unknown QR”, staff member, and outcome.
- Display a newest-first paginated table with scan time, attendee UUID/name, scanner, and outcome.
- Provide only the filters needed for operations: attendee search, scanner/user, outcome, and date range.
- Show a clear empty state and retain the existing authorization behavior for staff and guests.
- Keep “Logs” as the navigation parent so future admin logs can use the same section; “Scan logs” is the first submenu.
- Use the existing layout, Flux components, pagination style, and admin route conventions.

## Implementation order

### 1. Confirm the event contract

- Confirm whether “scan log” means every camera attempt, including invalid/unknown QR codes; this plan assumes yes.
- Confirm the desired retention period before implementation. Until answered, retain rows indefinitely because silent deletion would weaken the audit trail.
- Confirm whether admins need CSV export; this plan excludes it from v1.

### 2. Add persistence

- Create the migration and model using the project’s existing Laravel/PostgreSQL conventions.
- Add casts/enums or bounded validation consistent with the installed Laravel version.
- Test that deleting a user or attendee does not delete historical log rows.

### 3. Instrument the scanner

- Pass the scan source explicitly from the existing camera callback so manual lookup is not misclassified.
- Record the minimum event data after lookup resolves, without exposing raw QR content.
- Ensure duplicate and invalid scans are recorded without changing the existing idempotent receipt behavior.

### 4. Build the admin log page

- Add the admin route, Livewire page, “Logs” sidebar section with “Scan logs” submenu, query filters, pagination, and latest-scan summary.
- Enforce admin access at the route and component action/query boundary, matching current admin pages.

### 5. Verify the vertical flow

- Focused feature tests cover authorization, newest-first ordering, latest-scan display, filters, duplicate scans, invalid scans, manual-search exclusion, and preservation after attendee/user deletion.
- Run the narrowest relevant Pest tests, Pint for changed PHP files, and the frontend build if the scanner/page assets change.
- Manually verify: staff scans a valid QR, scans it again, scans an invalid QR, then an admin sees all expected rows with the newest event first.

## Acceptance criteria

- [ ] An admin can identify the last camera QR scan without inspecting database records.
- [ ] The log identifies when it happened, who scanned, which attendee UUID was resolved when possible, and the outcome.
- [ ] Duplicate, invalid, and unknown QR attempts are not silently lost.
- [ ] Manual identifier searches are not presented as camera scans.
- [ ] Staff and guests cannot view or query the admin log.
- [ ] Existing receipt state and atomic duplicate-scan behavior remain unchanged.
- [ ] Historical log rows survive attendee and staff-account deletion.
- [ ] Focused tests and formatting checks pass.

## Risks and decisions

| Risk | Impact | Mitigation |
| --- | --- | --- |
| Lookup and “mark received” happen in separate Livewire calls | One scan could be double-logged or have an ambiguous outcome | Define one event boundary and test repeated scans; do not alter the atomic update |
| Logs grow with every scan | Admin queries can slow over time | Index timestamp/filter columns; defer retention/archiving until volume is known |
| Attendee deletion removes context | Historical rows become hard to interpret | Store UUID and name snapshot without a cascading attendee foreign key |
| Sensitive QR content is retained | Privacy exposure | Store only outcome and resolved identifiers; never store raw payload |

## Open questions before implementation

1. Should invalid/unknown camera scans be retained, or only scans that resolve to an attendee?
2. How long should scan logs be retained?
3. Should admins be able to export the log as CSV?
4. Should the log include manual UUID/AIUB searches for a complete lookup audit, or remain QR-only?
