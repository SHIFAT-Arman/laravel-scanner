# Feature: Bulk Update Attendees

## Objective

Give Admins a safe, non-technical workflow for updating many attendee records from a CSV.

The first supported operation is updating AIUB IDs for existing attendees. Receipt marking is an optional part of that operation:

> Match existing attendees by name and add their AIUB ID, optionally marking them as received.

The workflow must show the planned changes before writing anything and must never partially apply an invalid file.

## Existing route structure

The attendee Admin features are already separated in the sidebar submenu:

- `attendees.index` — All attendees at `/admin/attendees`.
- `attendees.import` — Existing UUID-based CSV creation at `/admin/attendees/import`.
- `attendees.aiub-ids` — AIUB ID bulk update at `/admin/attendees/update-aiub-ids`.

The bulk-update feature must reuse `attendees.aiub-ids`; it must not add a second generic bulk-update route in the first version. The shared Livewire attendee page already renders sections based on the active route, so implementation should preserve that route-aware behavior.

The route declarations exist in `routes/web.php`, but the current `php artisan route:list` output did not report the Livewire attendee routes. Route registration must be verified in the same Lerd/runtime context before implementation is considered complete.

## User experience

### 1. Choose the operation

Admin opens **Attendees → Update AIUB IDs** from the existing submenu and sees the operation:

- **Update AIUB IDs**
- **Also mark matched attendees as received** (enabled by default, optional)

The description explains that it updates existing attendees only. It does not create new attendees. Changing the receipt option refreshes the preview before applying.

### 2. Download the template

Provide a CSV template with:

~~~csv
name,aiub_id
Ada Lovelace,25-12345-1
Grace Hopper,25-54321-1
~~~

Use plain-language instructions:

- Keep one attendee per row.
- Do not change the column names.
- Names must match an existing attendee exactly.
- Duplicate or ambiguous names must be corrected before applying.

### 3. Upload and preview

After upload, Admin selects **Preview changes**.

The preview must not write to the database. It shows:

- Total rows.
- Rows ready to update.
- Rows already received.
- Rows with errors.
- Name.
- Matched attendee UUID.
- Current AIUB ID and new AIUB ID.
- Current receipt status and planned receipt status.
- A clear row-level result: Ready, Already received, No change, or Error.
- An action to remove a row from the pending changes.

### 4. Confirm

Only a completely valid preview can be applied.

The confirmation button must state the number of affected attendees, for example:

> Apply 230 changes

The confirmation action revalidates the uploaded file and applies all changes in one transaction.

### 5. Completion

Show a plain-language result:

With receipt marking enabled:

> 230 attendees updated successfully. 15 were already received. No new attendees were created.

With receipt marking disabled:

> 230 attendees updated successfully. Receipt status was unchanged. No new attendees were created.

Refresh the attendee table so the new AIUB IDs and receipt statuses are immediately visible.

## CSV and update rules

- Supported first-version headers: name,aiub_id.
- Names are matched using exact trimmed text.
- A name matching zero attendees is an error.
- A name matching more than one attendee is an error.
- Duplicate names in the CSV are an error.
- Duplicate AIUB IDs in the CSV are an error.
- An AIUB ID already assigned to another attendee is an error.
- Blank names or AIUB IDs are errors.
- The maximum row limit remains 5,000.
- Existing UUID-based attendee creation import remains unchanged.
- No attendee is created by this workflow.
- Only aiub_id may change by default. If the receipt option is enabled, received and conditionally received_at may also change.
- If an attendee is already received, preserve the existing received_at.
- If receipt marking is enabled and an attendee is not received, set received=true and received_at=now().
- Never change UUID, name, email, QR data, invitation state, reminder state, or unrelated fields.
- Any error prevents every row from being applied.
- Rows removed from the preview are excluded from the final transaction.

## Task breakdown

### Task 1: Reconcile and verify attendee route registration

**Depends on:** None

**Do:** Confirm that the existing Livewire routes are registered and reachable in the Lerd runtime. Resolve any route cache, runtime, or registration mismatch without changing the established route names or paths.

**Acceptance criteria:**

- [ ] `attendees.index` resolves to `/admin/attendees`.
- [ ] `attendees.import` resolves to `/admin/attendees/import`.
- [ ] `attendees.aiub-ids` resolves to `/admin/attendees/update-aiub-ids`.
- [ ] All three routes remain protected by authentication, email verification, and the Admin middleware.
- [ ] The sidebar submenu links to the existing named routes.

**Verification:** Use `php artisan route:list` in the Lerd runtime and add or update non-browser route authorization coverage if needed.

**Likely files:** `routes/web.php`, `resources/views/layouts/app/sidebar.blade.php`, route tests only if needed.

### Task 2: Define the bulk-update operation contract

**Depends on:** Task 1

**Do:** Document the first operation, CSV headers, matching behavior, allowed changes, receipt timestamp behavior, row limit, and error policy.

**Acceptance criteria:**

- [ ] The operation is clearly different from the existing attendee-creation import.
- [ ] The CSV format is documented with a copyable example.
- [ ] The allowed write fields are explicitly limited.
- [ ] Existing UUID, QR, email, and receipt behavior is protected.

**Likely files:** docs/feature_BULK_UPDATE.md, existing implementation task documentation if needed.

### Task 3: Use the existing Update AIUB IDs submenu route

**Depends on:** Task 2

**Do:** Make the existing `attendees.aiub-ids` page the clear, non-technical bulk-update entry point. Keep the existing UUID creation import on `attendees.import` and keep attendee browsing on `attendees.index`.

**Acceptance criteria:**

- [ ] Staff and guests cannot access `attendees.aiub-ids`.
- [ ] The Admin sees what the upload will change before selecting a file.
- [ ] Admin can download a valid CSV template.
- [ ] Existing CSV creation import remains available at `attendees.import` and clearly separate.
- [ ] All attendees remains available at `attendees.index`.

**Likely files:** `routes/web.php`, `resources/views/layouts/app/sidebar.blade.php`, `resources/views/pages/⚡attendees.blade.php`, feature tests.

### Task 4: Parse and validate the uploaded file

**Depends on:** Task 2

**Do:** Parse the CSV within the existing upload limits and validate its header, rows, names, AIUB IDs, duplicate values, missing matches, ambiguous matches, and existing AIUB ID conflicts.

**Acceptance criteria:**

- [ ] Invalid headers are rejected with a plain-language message.
- [ ] Every row error includes its CSV row number.
- [ ] Matching is exact and does not use fuzzy guesses.
- [ ] Validation does not write to the database.
- [ ] Validation handles empty files and row limits safely.

**Likely files:** Existing attendee Livewire page or a small focused action if the current component becomes too large, feature tests.

### Task 5: Build the preview model and UI

**Depends on:** Task 4

**Do:** Show a summary and row-level preview of current values versus planned values.

**Acceptance criteria:**

- [ ] Preview displays the matched UUID.
- [ ] Preview displays current and new AIUB IDs.
- [ ] Preview displays current and planned receipt status.
- [ ] Errors are visible beside the affected row.
- [ ] The apply button is disabled or hidden while errors exist.
- [ ] Preview alone leaves the database unchanged.
- [ ] The preview is usable on a small screen and does not rely on color alone.

**Likely files:** resources/views/pages/⚡attendees.blade.php, feature tests.

### Task 6: Apply selected AIUB ID and receipt changes transactionally

**Depends on:** Tasks 4–5

**Do:** Revalidate the upload and the selected preview rows during confirmation, then update each matched attendee in one transaction.

**Acceptance criteria:**

- [ ] Valid rows update aiub_id.
- [ ] Receipt status changes only when the option is enabled.
- [ ] Existing receipt timestamps remain unchanged.
- [ ] Newly received attendees get a receipt timestamp.
- [ ] A concurrent attendee change aborts the transaction safely.
- [ ] No unrelated attendee fields change.
- [ ] No partial updates remain after an application failure.

**Likely files:** Existing attendee Livewire page or focused action, feature tests.

### Task 7: Add focused regression coverage

**Depends on:** Tasks 4–6

**Do:** Cover the complete user-visible contract with Pest feature tests.

**Acceptance criteria:**

- [ ] Preview performs no writes.
- [ ] Successful confirmation updates AIUB ID and receipt state.
- [ ] Existing received_at is preserved.
- [ ] New received_at is populated.
- [ ] Missing names are rejected.
- [ ] Duplicate names and ambiguous database names are rejected.
- [ ] Duplicate and conflicting AIUB IDs are rejected.
- [ ] Invalid files make no partial changes.
- [ ] Staff cannot invoke the operation.
- [ ] Existing UUID-based CSV import tests continue to pass.

**Likely files:** tests/Feature/AttendeeManagementTest.php.

### Task 8: Add future bulk-update operations incrementally

**Depends on:** Tasks 1–7

**Do:** Add one new operation at a time instead of allowing arbitrary CSV columns to write directly to the database.

Potential later operations:

- Update email.
- Update phone number.
- Update T-shirt size.
- Update department.
- Mark as received.
- Clear a supported field.

Each operation must define:

- Its allowed CSV columns.
- Its matching key.
- Its validation rules.
- Its permitted database fields.
- Its preview wording.
- Its rollback and conflict behavior.

**Acceptance criteria:**

- [ ] No arbitrary database column can be selected from a CSV.
- [ ] UUID is preferred as a stable matching key when available.
- [ ] AIUB ID is supported as a matching key once populated.
- [ ] Name matching remains restricted to unique exact matches.
- [ ] Each new operation has focused feature coverage.

## Verification policy

- Run focused Pest tests after each task.
- Run the complete Pest suite before completion.
- Run Pint for modified PHP files.
- Run git diff --check.
- Skip Playwright and browser testing for this feature unless explicitly requested later.
- Do not add dependencies for the first version.

## Non-goals

- Fuzzy name matching.
- Automatic creation of attendees from update files.
- Editing arbitrary database columns.
- Partial success mode.
- Background processing for the first version.
- Browser or Playwright test setup.
