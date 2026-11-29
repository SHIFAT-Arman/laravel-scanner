# Staff account management plan

## Goal

Allow an administrator to suspend, restore, or permanently delete staff accounts without allowing staff to perform those actions or leaving scan history orphaned.

## Scope

1. Add a nullable `suspended_at` timestamp to `users`.
2. Make suspension effective at both login and on later authenticated requests, so an already logged-in staff member is stopped after an admin suspends them.
3. Extend the existing admin staff Livewire page with:
   - status (`Active` / `Suspended`),
   - `Suspend` and `Restore` actions,
   - a confirmed `Delete` action.
4. Restrict all mutations to records whose role is `staff`; admins cannot be suspended or deleted through this feature.
5. Keep suspended staff in the admin list so they can be restored. Exclude suspended staff from the dashboard’s active staff summary.
6. Keep scan logs by relying on the existing nullable `scan_logs.user_id` foreign key with `nullOnDelete`.

## Files expected to change

- `database/migrations/*_add_suspended_at_to_users_table.php`
- `app/Models/User.php`
- `app/Http/Middleware/EnsureUserIsActive.php`
- `app/Providers/FortifyServiceProvider.php`
- `bootstrap/app.php`
- `routes/web.php` and `routes/settings.php` for active-session enforcement
- `resources/views/pages/⚡staff.blade.php`
- `app/Http/Controllers/DashboardController.php`
- `resources/views/dashboard.blade.php`
- `tests/Feature/StaffManagementTest.php`
- `tests/Feature/Auth/AuthenticationTest.php` and/or a focused authorization test

## Verification

- Admin can suspend and restore staff.
- Admin can delete staff and the account is gone.
- Admin cannot target an admin through staff actions.
- Staff cannot invoke the Livewire mutations.
- Suspended staff cannot log in and an existing suspended session is rejected.
- Scan logs remain after deleting their staff user.
- Run the focused Pest tests, then Pint on modified PHP files.

## Deliberate non-scope

No soft-delete/archive workflow, audit log, bulk actions, or admin self-management: none is required for the requested feature.
