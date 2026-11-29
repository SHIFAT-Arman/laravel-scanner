# Feature: Faculty Attendees

## Objective

Provide a Faculty submenu under Attendees for staff and admins. Faculty rows are derived from the main `attendees` table by matching names that contain `sir` (case-insensitive).

## Behavior

- The `faculty_attendees` table stores the UUID of each matching attendee.
- The Faculty page refreshes that derived table when it loads, so attendee imports and name edits are reflected automatically.
- The page supports searching by name or AIUB ID.
- Staff and admins can manually mark a faculty attendee as received or undo that status.
- Admins can remove a row from the Faculty list without deleting the attendee; that exclusion persists when the derived list refreshes.
- Admins can add an attendee manually from the main Attendees table using Actions → Add to faculty.
- Receipt state is updated on the canonical `attendees` row and an existing receipt timestamp is preserved when marking an already-received attendee.

## Routes and access

- `faculty.index` — `/faculty`
- Authenticated, verified staff and admins can open the page.
- General attendee management remains admin-only.

## Data rule

The matching rule is intentionally simple: `LOWER(name) LIKE '%sir%'`. This is a derived index, not a second copy of attendee details; the source attendee remains authoritative.
