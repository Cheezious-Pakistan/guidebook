# Changelog

## 0.4.0 (unreleased)

Hardening for any Laravel app, from a study of eight Cheezious apps and an audit of the package.

### Works in more apps

- spatie/laravel-permission 6, 7 and 8. CI runs PHP 8.2 to 8.4, Laravel 12 and 13, on SQLite, PostgreSQL and MySQL.
- Users keyed by UUID or ULID, users on another connection, and table prefixes no longer break the migrations.
- Modules in a tree (a `parent_id` column): the guide's module goes under a "Guide" parent, so Roles screens that list child modules show it. Required columns the guide does not know (in modules, permissions and activity logs) are filled in.
- Layouts that print `{{ $slot }}` host the guide; a layout that does not exist gives the guide's own simple layout instead of an error.
- Staff on another guard (`access.guard`) are readers, not visitors. Visitors on an app without a `login` route get the app's own "please log in" handling.
- Admin rules as strings that survive `config:cache`: `method`, `flag:<column>`, `roles`, `Class@method`. New `access.readers = members` and `access.check`.
- The guide follows the app's own checks on logged-in screens ("change your password first"): `app_gates`, `app_home`.
- Fits the app's layout by measuring it: sticky top bars, padding, scroll containers and the space the guide really has, at every screen size.

### Never takes the app down

- The log in page and every other page keep working before migrations run, while the database is down, and with compressed, streamed or unusual HTML.
- Artisan commands, `config:cache` and image builds no longer touch the database.
- A failed activity log insert no longer aborts the caller's PostgreSQL transaction.
- The menu item sits inside `@if (Route::has('guide.index'))`.

### Permissions

- Self-heal restores after failed commands too, treats commands a seeder calls as part of it, gives roles created during the command reading, and after `migrate:fresh`/`migrate:refresh` restores role grants only (user ids may belong to other people).
- `access.readers_on_install` takes a list of role names.
- Readers see the menu item once a page is published.

### Security

- Toast messages are escaped (apps with toastr rendered titles as HTML).
- Links like `/\site` or with tabs inside no longer pass as links inside the app.
- Writing screens answer 403 before any input or address is checked.
- Scripts and styles carry the app's CSP nonce (`Vite::useCspNonce()`).
- Separate bucket secrets never go into the config cache.

### Smaller

- Uploads are capped at PHP's `upload_max_filesize` and `post_max_size`, and the editor names the real limit.
- Settings errors use their own error bag; "Use that" works in apps that disable submit buttons on submit.
- The guide's dropdowns opt out of Select2; dialogs centre in apps with global `dialog` styles.
- Help button: only on logged-in screens, never on Livewire, Inertia, Turbo or HTMX partial responses; offsets and `except` patterns.
- New doctor checks: upload limits, public disks, the app's checks, address clashes, spatie teams, seeders that set roles to fixed lists.
- License notices live inside the bundles; a missing asset file is a 404.

### Upgrading from 0.3

- Run `php artisan migrate`; no new tables.
- Wrap the menu item `guide:install` added in `@if (Route::has('guide.index'))` ... `@endif` (new installs get it).
- A closure in `access.admin` does not survive `php artisan config:cache`; use one of the string forms (array callables keep working).
- Run `php artisan guide:doctor`.
