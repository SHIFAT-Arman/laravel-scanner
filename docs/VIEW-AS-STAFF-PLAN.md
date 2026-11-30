# View as staff plan

## Goal

Allow an administrator to preview the staff-facing dashboard and navigation without changing their account role or impersonating another user.

## Behavior

1. An admin sees a `View as staff` button on the dashboard.
2. Activating it stores a session-only preview flag and returns to the dashboard.
3. While active, staff-only dashboard/navigation content is shown and admin-only navigation is hidden.
4. A visible `Return to admin view` action clears the preview flag.
5. Logging out naturally discards the session state.

## Security

- Only admins can activate or clear the preview mode.
- Use POST actions with Laravel CSRF protection.
- Store only a boolean session flag; never change `users.role` or impersonate a staff account.
- Keep `isAdmin()` and the existing `admin` middleware unchanged.
- Treat hidden links as presentation only; direct admin URLs must remain authorized for the real admin.
- Add tests proving staff cannot activate the mode and admin-only routes/actions remain protected by the real role.

## Files expected to change

- `routes/web.php`
- `app/Http/Controllers/DashboardController.php`
- `resources/views/dashboard.blade.php`
- `resources/views/layouts/app/sidebar.blade.php`
- `tests/Feature/DashboardTest.php`

No database migration, user-model change, new dependency, or impersonation package is needed.

## Verification

- Admin sees and can use `View as staff`.
- Staff and unauthenticated users cannot activate it.
- Preview hides admin-only dashboard/sidebar content.
- `Return to admin view` restores the admin presentation.
- Existing admin authorization still works while previewing.
- Focused dashboard tests pass, followed by Pint for modified PHP files.

## Deliberate non-scope

No real staff login, account impersonation, role mutation, audit log, database state, or automatic redirect to the scanner. The preview covers dashboard and navigation only.
