# Local SQLite Test Database Plan

## Goal

Ensure automated tests can never connect to the live Supabase PostgreSQL database, while keeping a local SQLite database available for repeatable development checks.

## Current state

- `phpunit.xml` already sets `APP_ENV=testing`, `DB_CONNECTION=sqlite`, and `DB_DATABASE=:memory:`.
- `tests/Pest.php` applies `RefreshDatabase` to Feature tests.
- The current test suite passes: 106 tests and 375 assertions.
- The committed migration set does not create the existing `attendees` table. Several tests create an ad-hoc `attendees` table in `beforeEach`, so the test schema can drift from Supabase.
- `.env` is the local runtime configuration and points at Supabase; it must never be used by automated tests.
- `database/*.sqlite*` is already ignored by Git.

## Recommended decisions

1. Keep PHPUnit on SQLite `:memory:` by default. It is the smallest and safest test database because every test run starts empty and cannot retain attendee data.
2. Use an ignored `database/testing.sqlite` file only for manual inspection or debugging when a persistent local database is useful.
3. Keep the real local application database, if needed, separate from the test database. Never point tests at `.env` or the production/Supabase connection.
4. Do not copy live attendee data into SQLite. Use factories, seeders, and small test fixtures only.
5. Make migrations the single source of schema truth. Tests should not recreate the application schema manually.

## Step-by-step implementation plan

### Step 1: Establish a safety baseline

- Confirm `php artisan test --compact` loads the PHPUnit environment and reports the SQLite driver before any test runs.
- Confirm the normal application environment remains PostgreSQL/Supabase only for local app usage and deployment; do not change it as part of the test migration.
- Add a fail-safe check at the test boundary if the framework bootstrap allows it: abort the test run when the resolved connection driver is not `sqlite` or when the resolved database is a known live host.
- Record the baseline test command and result.

**Exit criteria:** a test run cannot proceed with `pgsql`, a Supabase host, or a production database name.

### Step 2: Make the attendee schema migratable locally

- Inspect the live `attendees` schema once, read-only, and record only its required columns, types, primary key, defaults, indexes, and generated-column behavior.
- Add a canonical migration that creates `attendees` for a fresh database, including every column used by `Attendee`, attendee management, QR/email jobs, receipt handling, and tests.
- Make the migration portable across PostgreSQL and SQLite. In particular, verify the `outlook_email` generated column syntax and choose the smallest compatible representation if SQLite cannot reproduce PostgreSQL behavior exactly.
- Update the existing follow-up migrations so a fresh SQLite migration run does not silently skip required attendee fields.
- Keep the migration non-destructive for existing PostgreSQL data: creating the base table must be a fresh-install concern, while existing production migrations must only add missing fields.

**Exit criteria:** `migrate:fresh` succeeds on SQLite and PostgreSQL, and both schemas expose the columns the application actually uses.

### Step 3: Choose the local SQLite database entry points

- Keep `phpunit.xml` configured for `DB_DATABASE=:memory:` for normal automated tests.
- Add documented commands/configuration for creating `database/testing.sqlite` and running migrations against it when a persistent local mock is needed.
- Ensure the persistent file remains ignored and is never committed.
- Do not change `.env` to point at SQLite if that would make normal local application work accidentally use test data; use an explicit test environment/override instead.

**Exit criteria:** automated tests use isolated in-memory SQLite, and manual local checks have a clearly named, disposable SQLite file.

### Step 4: Remove test-owned schema duplication

- Replace each `Schema::create('attendees', ...)`/`Schema::dropIfExists('attendees')` setup in Feature tests with the migrated schema.
- Keep per-test data setup focused on the rows needed by that test.
- Add or reuse the smallest attendee factory/fixture only if repeated row construction remains substantial after migration cleanup; do not add a fixture abstraction just to avoid a few inserts.
- Preserve existing test coverage and assertion behavior while removing schema definitions from tests.

**Exit criteria:** no Feature test defines a competing `attendees` schema, and the suite passes from a clean SQLite database using only migrations.

### Step 5: Verify application behavior against SQLite

- Run the full Pest suite against in-memory SQLite.
- Run the relevant attendee, scanner, receipt, admin, job, and settings tests against the persistent `database/testing.sqlite` as a second check if that entry point is added.
- Verify SQLite-specific behavior for UUID primary keys, booleans, timestamps, JSON settings, nullable fields, unique constraints, transactions, and any generated column.
- Verify queued email jobs still use the configured test mail/queue fakes and do not contact SMTP or external services.

**Exit criteria:** all tests pass without any network database connection, and the highest-risk attendee workflows behave the same under both SQLite entry points.

### Step 6: Add regression protection

- Add the smallest test or bootstrap assertion that fails if the test environment resolves to a non-SQLite driver.
- Add a clean-database check to the test/CI command so migrations are exercised rather than relying on an old local SQLite file.
- Keep production PostgreSQL verification as a separate, explicitly named deployment/database check; it must never be part of the default test command.
- Update `docs/IMPLEMENTATION.md` only after the implementation is complete, recording the final test database behavior and verification command.

## Files expected to change during implementation

- `phpunit.xml` only if a guard or explicit persistent SQLite test entry point requires it.
- `database/migrations/*` for the canonical attendee schema and portability fixes.
- `tests/Feature/*` to remove duplicated schema setup and retain behavior-focused fixtures.
- Possibly `database/factories/*` or `database/seeders/*` if existing conventions make a reusable fixture necessary.
- Possibly a test bootstrap file for the SQLite-only safety guard.
- `.gitignore` or `database/.gitignore` only if the chosen persistent SQLite filename is not already covered.
- `docs/IMPLEMENTATION.md` after the work is verified.

## Explicitly out of scope

- Migrating production from Supabase PostgreSQL to SQLite.
- Copying, anonymizing, or importing live attendee data into local tests.
- Replacing PostgreSQL deployment coverage with SQLite; SQLite is for safe local tests and mocks, not production parity.
- Adding browser-test tooling, new packages, or a database abstraction layer.
- Rewriting unrelated working-tree changes.

## Final acceptance checklist

- [ ] Default automated tests resolve to SQLite before the application is exercised.
- [ ] A non-SQLite test connection fails fast.
- [ ] Fresh SQLite migrations create the complete application schema.
- [ ] No test manually creates a competing `attendees` schema.
- [ ] The persistent local SQLite file is ignored and contains no live data.
- [ ] Full Pest coverage passes from a clean database.
- [ ] Production PostgreSQL/Supabase configuration remains separate and unchanged.

