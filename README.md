# Laravel guide

An in-app user guide for Cheezious Laravel apps, written for people who have never used the system before.

- Chapters and pages, read inside the app's own layout and menu.
- Explained pictures: numbered points, boxes and blurred areas on screenshots, each with a short note.
- Every page, part of a page and point can be meant for a permission, a role or logged-in people only. Readers only ever receive what they may see.
- Public pages that visitors can read without logging in, with a "Need help? Read the guide" link added to the log in screen.
- A no-code editor with drafts, preview as a role, publish, hide and restore from history.
- Search that never shows text the reader may not see.

The guide brings its own screens, styles and scripts. The app does not run npm, publish files or change its views.

## Requirements

- PHP 8.2 or newer (8.3 for Laravel 13 and for spatie/laravel-permission 7 or 8)
- Laravel 12 or 13
- spatie/laravel-permission 6, 7 or 8 (teams are not supported: the guide is one for the whole app)
- PostgreSQL, MySQL 8 or SQLite. Users may be keyed by integer, UUID or ULID, and may live on another connection
- A private filesystem disk for pictures (the app's default disk is used unless another is set)

## Install

The package is private. Give Composer a GitHub token that can read `Cheezious-Pakistan/laravel-guide`:

```bash
composer config --global github-oauth.github.com <token>
```

Add the repository, install, and let the guide set itself up:

```bash
composer config repositories.laravel-guide vcs https://github.com/Cheezious-Pakistan/laravel-guide
composer require cheezious/laravel-guide
php artisan guide:install
```

`guide:install` reads the app's own files and shows what it found before changing anything:

- **Layout:** the layout most pages extend, the section it yields for content, and any other layouts (for `layout.rules`).
- **Look:** the main colour from the app's `.btn-primary` (or its brand colour variable), text, page, card and line colours, corners and font from the stylesheets the layout loads, and the web font link. Light text on a dark page is not taken for the guide's text.
- **Fit:** the height of the app's sticky top bar and the padding around its content, so the guide's contents stay in view under the top bar.
- **Screens:** the screens the menu links to, with their menu names, for "Go to" buttons.
- **Also reported:** how admins are recognised, whether permissions are grouped in modules, where activity is logged, which disk pictures go to (bucket and endpoint, never secrets), and seeders that delete permissions they do not list.

Then it:

1. Writes `config/guide.php`: the package config with what was found filled in, a note next to each value saying where it came from, and a summary at the top. An existing file is kept unless you agree to replace it (or pass `--force`).
2. Creates the guide tables and permissions if they are not there yet. The permissions are `view_guide`, `create_guide`, `update_guide`, `delete_guide` and `change_guide_status`. When the app keeps permissions in a `modules` table, they get their own "Guide Management" module so the Roles screen shows them together. Where modules form a tree (a `parent_id` column, permissions on child modules), the module goes under a "Guide" parent (`access.module.parent`), and any other required columns of the app's tables are filled in.
3. Lets every role read the guide when no role can yet.
4. Shows a Guide menu item, a copy of the last item of the app's menu with the guide's address, a book icon and `@guidecan('view_guide')` around it, and adds it where the menu ends once you agree. The item sits inside `@if (Route::has('guide.index'))`, so the layout keeps working if the package is removed. People who can only read see it once a page is published.

Options: `--dry-run` shows everything and changes nothing, `--yes` accepts every suggestion, `--no-menu` leaves the menu alone, `--force` replaces an existing `config/guide.php`.

Plain `php artisan migrate` also works: it creates the tables and permissions and lets existing roles read. The guide is at `/guide`, and writers manage it at `/guide/manage`.

## Checking the setup

```bash
php artisan guide:doctor
```

Checks the tables, permissions, who can read, how admins are recognised, the layout, the guide's styles and scripts, picture storage (it saves, reads and deletes a test file; skip with `--no-storage-test`; a disk that makes files public is flagged), PHP's upload limits, the menu link, public pages, "Go to" screens, the app checks the guide follows, app pages that clash with the guide's address, permission seeders, the activity log and picture cleanup. Each problem comes with its fix. It exits with an error when something stops the guide from working, so it can run in a deploy. `--json` prints the checks for other tools.

### Seeders that delete permissions

Some permission seeders delete every module or permission they do not list, or set a role to a fixed list, which would remove the guide's on every deploy. The guide notes who holds each of its permissions before `migrate` and `db:seed` (the outermost one, when a seeder calls another command), and afterwards, even when the command failed half way, creates any that are missing and gives them back. Roles the command created can read under `access.readers_on_install`. After `migrate:fresh` and `migrate:refresh` only roles get theirs back, by name: user ids may belong to other people by then. Turn this off with `access.self_heal`.

## Who can do what

| Person | Can |
|---|---|
| Admin | Everything, including settings |
| Has `view_guide` | Read the pages meant for them |
| Has `create_guide`, `update_guide`, `delete_guide` or `change_guide_status` | Open the manager and do that action |
| Visitor (not logged in) | Read public pages, without the parts kept for logged-in people |

Admins are found automatically (`access.admin = auto`), in this order:

1. A `User::isAdmin()` method, when the app has one.
2. Roles with an `is_admin` column set.
3. Roles named in `access.admin_roles` (default `Super Admin`).

Or set `access.admin` to `method` (`User::isAdmin()` only), `flag:is_system` (roles with that column set), `roles` (the names in `access.admin_roles` only) or `App\Support\GuideAdmins@check` (the app's own rule, given the user). Use a string rather than a closure: closures do not survive `php artisan config:cache`.

`access.readers = members` lets every logged-in user read, without `view_guide`. `access.check` (`Class@method`, given the user and the permission) adds the app's own condition; returning `false` denies it. Staff who sign in on another guard set `access.guard`.

### The app's own checks

Logged-in guide users pass the checks the app puts on its screens, such as "change your password first". `app_gates = auto` copies the middleware the app's home route (`app_home`, default `dashboard`) runs beyond the guide's own; signing in, permissions and rate limits are never copied, and visitors on public pages are not asked. Set `app_gates` to a list of middleware names instead, or `[]` for none.

Use `@guidecan('create_guide')` in Blade to check a guide permission the same way the guide does (admins always pass).

## Settings screen

Admins find **Settings** at the top of the guide manager (`/guide/manage/settings`). Nobody else can open it. Each section saves on its own, and a saved value overrides `config/guide.php` until it is reset ("Use that" next to a value, or "Reset to config" for a section). Changes are written to the activity log; secrets never are.

| Section | What it does |
|---|---|
| Overview | The same checks as `guide:doctor`, with a fix for each problem, and a storage test |
| Appearance | Colours, corners, font, app name, logo and front page text, with a live preview and readability figures. "Match this app" fills in what `guide:install` finds in the app's stylesheets |
| Where it shows | The menu link status, the log in link (under the form, top right or bottom of the page) and a Help button on every screen (bottom right or left) |
| Who can use it | Which roles may read, add, change, delete and publish (the same permissions as the app's Roles screen), and other layouts for some readers |
| Picture storage | The app's storage, another disk the app has, or a separate S3 or MinIO bucket. Saving tests the storage first. Each picture remembers its disk, so pictures saved before a change keep showing |
| History and cleanup | Versions kept per page, daily cleanup of unused pictures and how long new ones are left alone, and a "delete now" button |
| Public pages | Allowed or not, the visitor limit per minute, and search engine blocking |
| "Go to" screens | The app's screens writers can link to, with the name on each button |

A separate bucket's access key and secret are stored encrypted with the app key (`APP_KEY`) and never shown again. A separate bucket needs `league/flysystem-aws-s3-v3` in the app; Cheezious apps already have it.

Settings are read from the database on each guide screen, so every server and worker sees a change at once. An app's published `config/guide.php` from an older version gets newer options filled in from the package.

## Config file

All options live in `config/guide.php`, each with a short explanation. The main ones:

| Option | What it does |
|---|---|
| `path` | Address of the guide (`GUIDE_PATH`, default `guide`) |
| `layout.view`, `layout.section`, `layout.title_section` | The app layout the guide is shown inside and the sections it fills. A layout that prints `{{ $slot }}` (a Breeze-style component layout) works too; a layout that does not exist gives the guide's own simple layout |
| `layout.rules` | Another layout for some readers, by role or permission |
| `layout.offset_top`, `layout.gutter` | Height of the app's sticky top bar and the padding around its content |
| `brand` | Name and logo shown to visitors |
| `theme` | Colours, corners and font. Only `accent` is needed; readable text colours are worked out from it |
| `screens` | Routes the "Go to" buttons may open (route name to label) |
| `storage.disk`, `storage.path` | Where pictures are kept (`GUIDE_DISK`) |
| `media` | Largest picture size and allowed types. PHP's `upload_max_filesize` and `post_max_size` cap it, and the editor says so |
| `revisions_kept` | Published versions kept per page (`GUIDE_REVISIONS_KEPT`, default 20) |
| `prune_media`, `prune_after_days` | Daily cleanup of pictures no page uses, once they are this many days old (default 1) |
| `help_button` | A Help button on every screen for people who can read the guide (off by default) |
| `public` | Public pages on or off, visitor rate limit, search engine blocking |
| `login_link` | The link on the log in screen: on or off, its text, and where it goes (`form`, `top` or `bottom`) |
| `activity_log` | Writing guide actions to the app's activity log |

### Theme

Bright brand colours stay readable. Text drawn in the accent colour is darkened until it reads on white, and text on accent buttons is white or dark, whichever reads better. A yellow accent such as `#FFCA08` works as it is.

### Activity log

With `activity_log.driver = auto`, writers' actions (adding, changing, publishing, hiding, restoring and deleting) are written to the app's `activity_logs` table. The guide fills the columns the table has, so both shapes used in Cheezious apps work:

- `action`, `model`, `model_id`, `label`, `message`, `old_data`, `new_data`, `user_id`, `ip_address`
- `user_id`, `action`, `entity_type`, `entity_id`, `old_data`, `new_data`, `ip_address`, `user_agent`

A `Cheezious\Guide\Events\GuideActivity` event is always dispatched too, so an app can log it its own way. Logging never stops the guide from working.

### Log in link

When at least one published page is public, visitors see "Need help? Read the guide" under the log in form. The link copies the style of a link already in the form, such as "Forgot password?". It is added to the page as it is sent, so the app's login view is not changed. Turn it off with `login_link.enabled`.

## Scheduled cleanup

`guide:prune-media` deletes pictures that no page, draft or kept version uses, once they are `prune_after_days` old (a day by default). It runs daily through the app's scheduler when `prune_media` is on. Try it with `--dry-run`.

## Building apps in Docker

Composer needs the token during `docker build`. Pass it as a BuildKit secret, never as a build argument:

```dockerfile
RUN --mount=type=secret,id=composer_auth,target=/root/.composer/auth.json \
    composer install --no-dev --optimize-autoloader
```

```bash
docker build --secret id=composer_auth,src=auth.json .
```

`auth.json` holds `{"github-oauth": {"github.com": "<token>"}}`. In GitHub Actions, write it from an organization secret before the build and delete it after.

The official `composer:2` image keeps Composer's home in `/tmp`, so mount the secret at `/tmp/auth.json` there, or put `auth.json` in the project directory for that step only. Composer also reads the `COMPOSER_AUTH` environment variable (the same JSON), which suits CI steps that run Composer outside Docker.

Some Dockerfiles delete `*.txt` or other files from `vendor/`; the guide only needs the files in its `dist/` manifest, and the doctor names any that are missing.

## Working on the package

```bash
composer install
composer test        # phpunit (Testbench)
composer lint        # pint
npm ci
npm run build        # rebuilds dist/
```

The browser files in `dist/` are committed, because apps never build them. After changing anything in `resources/assets/`, run `npm run build` and commit `dist/` too. CI fails when `dist/` is out of date.
