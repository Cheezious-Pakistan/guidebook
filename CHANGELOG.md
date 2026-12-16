# Changelog

## 0.5.1

### Fixed

- An app without a log in page (no route named `login` and no `redirectGuestsTo`, such as a new Laravel app before auth is added) gave guests a server error on `/guide` and `/guide/manage`, because Laravel failed while sending them to that page. Guests now get a plain "Log in to read the guide" (or "to use the guide") instead. Apps with a log in page keep sending guests there.

## 0.5.0

The package is now **Guidebook**, open source under the MIT license, at `cheezious/guidebook` (github.com/Cheezious-Pakistan/guidebook). Inside nothing is renamed: the config is still `config/guide.php`, the address `/guide`, the commands `guide:*`, the tables `guide_*` and the namespace `Cheezious\Guide`.

### Added

- `php artisan guide:uninstall`: asks first, then deletes the picture files, rolls back only the guide's own migrations (whatever batch they ran in), removes the menu item `guide:install` added (leaving the layout as it was) and deletes `config/guide.php`. `--keep-pictures`, `--keep-config`, `--force`.
- `guide_owned` records what the guide added to the app's tables. Rolling back removes only that: the "Guide" parent module it created goes too (it was left behind before), and a permission or module the app already had under a guide name stays, with whoever holds it. Such a permission is not moved into the guide's module or given to every role, and the doctor says it is shared.
- THIRD-PARTY-NOTICES.md: every bundled package and its license, written by the build.

### Fixed

- On PostgreSQL, a failing guide lookup on the log in page, for the Help button or for the menu item no longer aborts a transaction the app has open; the lookups run in a savepoint, and the menu item hides instead of breaking the layout.
- README rewritten as a full guide, with draw.io diagrams (docs/diagrams).

### Upgrading from 0.4

1. In `composer.json` replace `"cheezious/laravel-guide": "^0.4"` with `"cheezious/guidebook": "^0.5"`, and point the repository at `https://github.com/Cheezious-Pakistan/guidebook` (or drop it once the package is on Packagist).
2. Run `composer update cheezious/guidebook cheezious/laravel-guide`.
3. Nothing to migrate: the migration files keep their names. Installs from before 0.5 do not have `guide_owned`, so on uninstall they count the guide's names as the guide's, and remove a parent module only when it carries the description the guide writes.

## 0.4.0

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
