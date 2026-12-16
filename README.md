# Guidebook

An in-app user guide for Laravel apps, written for people who have never used the system before.

[![CI](https://github.com/Cheezious-Pakistan/guidebook/actions/workflows/ci.yml/badge.svg)](https://github.com/Cheezious-Pakistan/guidebook/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/cheezious/guidebook.svg)](https://packagist.org/packages/cheezious/guidebook)
[![License: MIT](https://img.shields.io/badge/license-MIT-2F6B4F.svg)](LICENSE)

Guidebook adds a guide to your app at `/guide`: chapters and pages, read inside your own layout and menu, with screenshots that explain every part of a screen. Writers build it on screen without code. Every page, part of a page and point on a picture can be meant for a permission, a role, logged-in people only, or anyone, and readers only ever receive what they may see.

It brings its own screens, styles and scripts. Your app does not run npm, publish files or change its views; one command sets it up and one takes it out again.

- [What you get](#what-you-get)
- [How it fits into your app](#how-it-fits-into-your-app)
- [Requirements](#requirements)
- [Install](#install)
- [Writing the guide](#writing-the-guide)
- [Who can do what](#who-can-do-what)
- [What happens on each request](#what-happens-on-each-request)
- [Settings screen](#settings-screen)
- [Configuration](#configuration)
- [Pictures and storage](#pictures-and-storage)
- [Checking the setup](#checking-the-setup)
- [What it stores](#what-it-stores)
- [Uninstalling](#uninstalling)
- [Running in production](#running-in-production)
- [Compatibility](#compatibility)
- [Working on the package](#working-on-the-package)
- [Security](#security)
- [Credits and license](#credits-and-license)

## What you get

- **Chapters and pages** in your own layout, with a Guide item in your menu and search that never shows text the reader may not see.
- **Explained pictures:** numbered points, boxes and blurred areas on screenshots, each with a short note, and a "Walk me through" mode that goes from point to point.
- **Building blocks:** text, headings, numbered steps, tips and warnings, sections that open on click, "Go to" buttons that open a screen of your app, and dividers.
- **Meant for the right people:** a page, a part of a page or a single point can be for everyone, logged-in people, chosen roles or chosen permissions.
- **Public pages** that visitors read without logging in, with a "Need help? Read the guide" link added to your log in page.
- **A no-code editor** with drafts, preview as any role (or as a visitor), publish, hide and restore from history.
- **A Settings screen** for admins: look, placement, who can use it, picture storage, history, public pages and "Go to" screens.
- **Fits your app:** it reads your colours, font and layout when installed, and measures your sticky top bar and padding in the browser at every screen size.
- **Safe to add and to remove:** it never takes your pages down (before migrations run, while the database is away, on unusual HTML), keeps its permissions after your seeders run, and removes only what it added.

## How it fits into your app

![How Guidebook fits into your app](docs/images/architecture.png)

Guidebook uses what your app already has:

| Your app has | Guidebook uses it for |
|---|---|
| A Blade layout (`@yield('content')`, or a component layout that prints `{{ $slot }}`) | Showing guide screens inside your menu and top bar |
| [spatie/laravel-permission](https://github.com/spatie/laravel-permission) roles and permissions | Who can read, write and publish; its five permissions sit next to yours on your Roles screen |
| A filesystem disk (S3, MinIO or local) | Keeping pictures, always served through a permission check |
| Your middleware on logged-in screens | The same checks on guide screens ("change your password first") |
| An `activity_logs` table (optional) | Writing what writers do |
| A `modules` table grouping permissions (optional) | Giving its permissions their own module |

## Requirements

- PHP 8.2 or newer (8.3 for Laravel 13, and for spatie/laravel-permission 7 or 8)
- Laravel 12 or 13
- spatie/laravel-permission 6, 7 or 8
- PostgreSQL, MySQL 8 or SQLite
- A filesystem disk for pictures (the app's default disk is used unless you choose another)

## Install

```bash
composer require cheezious/guidebook
php artisan guide:install
```

![From install to uninstall](docs/images/lifecycle.png)

`guide:install` reads your app's own files and shows what it found before it changes anything:

- **Layout:** the layout most pages extend, the section it yields for content, and other layouts some people use.
- **Look:** the main colour from your `.btn-primary` (or brand colour variable), text, page, card and line colours, corners and font from the stylesheets your layout loads, and the web font link.
- **Fit:** the height of your sticky top bar and the padding around your content.
- **Screens:** the screens your menu links to, with their menu names, for "Go to" buttons.
- **Also reported:** how admins are recognised, whether permissions are grouped in modules, where activity is logged, which disk pictures go to (bucket and endpoint, never secrets), and seeders that delete permissions or set roles to a fixed list.

Then it:

1. Writes `config/guide.php` with what it found, a note next to each value saying where it came from, and a summary at the top. An existing file is kept unless you agree to replace it (or pass `--force`).
2. Runs the guide's migrations: its tables, and the permissions `view_guide`, `create_guide`, `update_guide`, `delete_guide` and `change_guide_status`. When your app keeps permissions in a `modules` table they get their own "Guide Management" module; where modules form a tree it goes under a "Guide" parent, so Roles screens that list child modules show it.
3. Lets every role read the guide when no role can yet (`access.readers_on_install`).
4. Shows a Guide menu item, a copy of the last item of your menu with the guide's address and a book icon, and adds it where your menu ends once you agree. It sits inside `@if (Route::has('guide.index'))` and `@guidecan('view_guide')`, so your layout keeps working if the package is removed, and people who can only read see it once a page is published.

| Option | Does |
|---|---|
| `--dry-run` | Shows everything and changes nothing |
| `--yes` | Accepts every suggestion |
| `--no-menu` | Leaves your menu alone |
| `--force` | Replaces an existing `config/guide.php` |

Plain `php artisan migrate` works too: it creates the tables and permissions and lets existing roles read. Open `/guide` to read and `/guide/manage` to write.

## Writing the guide

Writers open **Manage guide** (`/guide/manage`): chapters and pages in order, drag to reorder, hide or delete. Each page opens in the editor:

| Block | For |
|---|---|
| Text, heading | Plain explanations, with bold, italics, lists and links |
| Steps | Numbered instructions |
| Callout | A tip, a note or a warning |
| Expandable | Detail that opens on click |
| Picture | A screenshot with numbered points, boxes and blurred areas (the Point, Box and Blur tools), each point with a title and a note. Paste, drop or choose a screenshot |
| Go to | A button that opens a screen of your app (from `screens`) |
| Divider | A line between parts |

Each page, block and point has **Who can see this**: everyone (public), logged-in people, chosen roles or chosen permissions. Writers save drafts as they type, **Preview** the page as any role or as a visitor, **Publish** it, **Hide** it again, and restore any of the last `revisions_kept` published versions from **History**.

## Who can do what

| Person | Can |
|---|---|
| Admin | Everything, including Settings |
| Has `view_guide` | Read the pages and parts meant for them |
| Has `create_guide`, `update_guide`, `delete_guide` or `change_guide_status` | Open the manager and do that action |
| Visitor (not logged in) | Read public pages, without the parts kept for logged-in people |

Admins are found automatically (`access.admin = auto`), in this order:

1. A `User::isAdmin()` method, when your app has one.
2. Roles with an `is_admin` column set.
3. Roles named in `access.admin_roles` (default `Super Admin`).

Or set `access.admin` to:

| Value | Admins are |
|---|---|
| `method` | Users whose `isAdmin()` says so |
| `flag:is_system` | Roles with that column set |
| `roles` | The role names in `access.admin_roles` only |
| `App\Support\GuideAdmins@check` | Whoever your own method says (given the user) |

Use a string rather than a closure: closures do not survive `php artisan config:cache`.

- `access.readers = members` lets every logged-in user read without `view_guide`.
- `access.check` (`Class@method`, given the user and the permission) adds your own condition, such as a module being switched off; returning `false` denies it.
- `access.guard` is the guard your staff sign in with, when it is not `web`.
- `@guidecan('create_guide')` in Blade checks a guide permission the same way the guide does (admins always pass).

### Your permission seeders

Some permission seeders delete every permission they do not list, or set a role to a fixed list, which would remove the guide's on every deploy. Before `migrate` and `db:seed` the guide notes who holds each of its permissions; afterwards, even when the command failed half way, it creates any that are missing and gives them back, and lets roles the command created read. After `migrate:fresh` and `migrate:refresh` only roles get theirs back (by name), because user ids may belong to other people by then. Turn this off with `access.self_heal`.

### Your app's own checks

Logged-in people pass the checks your app puts on its screens before they see the guide, such as "change your password first" or "verify your email". With `app_gates = auto` the guide runs what your home route (`app_home`, default `dashboard`) runs beyond the guide's own middleware. Signing in, permissions and rate limits are never copied, and visitors on public pages are not asked. Set `app_gates` to a list of middleware names instead, or `[]` for none.

## What happens on each request

![What happens when someone opens a guide page](docs/images/request-flow.png)

- **Server-side filtering:** the reader receives only the pages, blocks and points meant for them; hidden parts are never sent, and search only matches text the reader may see.
- **Visitors** are limited to `public.per_minute` requests a minute per address; logged-in people are not limited.
- **Writing screens** answer "not allowed" before any input or address is checked, so a reader cannot tell which pages exist.
- **Guests** are sent to your log in page (a route named `login`, or your `redirectGuestsTo`); an app without one gives them a plain "Log in to read the guide" instead of an error.
- **Layouts:** a layout that yields the content section is extended; a component layout that prints `{{ $slot }}` gets the guide as its slot; visitors, and apps whose layout cannot be found, get the guide's own simple layout instead of an error.
- **Fit:** in the browser the guide measures your sticky top bar, the padding around your content and the width it really has, and picks its phone, narrow, medium or wide layout from that, so it fits next to a wide sidebar too.

## Settings screen

Admins find **Settings** at the top of the guide manager (`/guide/manage/settings`). Each section saves on its own, and a saved value overrides `config/guide.php` until it is reset ("Use that" next to a value). Changes are written to the activity log; secrets never are.

| Section | What it does |
|---|---|
| Overview | The same checks as `guide:doctor`, with a fix for each problem, and a storage test |
| Appearance | Colours, corners, font, app name, logo and front page text, with a live preview and readability figures. "Match this app" fills in what `guide:install` finds in your stylesheets |
| Where it shows | The menu link status, the log in link (under the form, top right or bottom of the page) and a Help button on every logged-in screen (bottom right or left) |
| Who can use it | Which roles may read, add, change, delete and publish (the same permissions as your Roles screen), and other layouts for some readers |
| Picture storage | Your app's storage, another disk your app has, or a separate S3 or MinIO bucket. Saving tests the storage first |
| History and cleanup | Versions kept per page, daily cleanup of unused pictures and how long new ones are left alone, and a "delete now" button |
| Public pages | Allowed or not, the visitor limit per minute, and search engine blocking |
| "Go to" screens | Your screens writers can link to, with the name on each button |

Settings are read from the database on each guide screen, so every server and worker sees a change at once.

## Configuration

Everything lives in `config/guide.php`, each option with a short explanation. A published file from an older version gets newer options filled in from the package.

| Option | Default | What it does |
|---|---|---|
| `path` | `guide` (`GUIDE_PATH`) | Address of the guide |
| `middleware`, `auth_middleware` | `['web']`, `['web', 'auth']` | Middleware for reading and for writing |
| `app_gates`, `app_home` | `auto`, `dashboard` | Your app's checks that logged-in guide users pass too |
| `layout.view`, `layout.section`, `layout.title_section` | `layouts.admin`, `content`, `title` | The layout the guide is shown inside and the sections it fills |
| `layout.rules` | `[]` | Another layout for some readers, by role or permission |
| `layout.offset_top`, `layout.gutter` | `60`, `25` | Top bar height and content padding, used until the page has measured them |
| `layout.measure`, `layout.region` | `true`, `null` | Measure your layout in the browser; the CSS selector of your content area when it is not `<main>` |
| `brand.name`, `brand.logo` | `APP_NAME`, `null` | Your app's name and logo in titles and for visitors |
| `home.title`, `home.intro` | `null` | The guide's front page text |
| `theme` | green on light grey | Colours, corners and font. Only `accent` is needed; readable text colours are worked out from it |
| `screens` | `[]` | Routes "Go to" buttons may open (route name to label) |
| `storage.disk`, `storage.path` | default disk (`GUIDE_DISK`), `guide` | Where pictures are kept |
| `media.max_kb`, `media.max_side`, `media.mimes` | `8192`, `6000`, png jpg webp gif | Largest picture, widest side, allowed types |
| `revisions_kept` | `20` | Published versions kept per page |
| `prune_media`, `prune_after_days` | `true`, `1` | Daily cleanup of pictures nothing uses, once they are this old |
| `public.enabled`, `public.per_minute`, `public.noindex` | `true`, `240`, `true` | Public pages, the visitor limit, search engine blocking |
| `login_link.enabled`, `.text`, `.position` | `true`, "Need help? Read the guide", `form` | The link on your log in page (`form`, `top` or `bottom`) |
| `help_button.enabled`, `.position`, `.except` | `false`, `bottom-right`, `[]` | A Help button on logged-in screens, and route patterns to leave it off |
| `access.*` | see [Who can do what](#who-can-do-what) | Admins, readers, your own check, guard, install policy, self-heal, module |
| `activity_log.driver`, `.table` | `auto`, `activity_logs` | Writing writers' actions to your activity log |

### Theme

Bright brand colours stay readable: text drawn in the accent colour is darkened until it reads on white, and text on accent buttons is white or dark, whichever reads better. A yellow accent such as `#FFCA08` works as it is.

### Activity log

With `activity_log.driver = auto`, adding, changing, publishing, hiding, restoring and deleting are written to your `activity_logs` table. The guide fills the columns the table has (both the `model`, `model_id`, `label`, `message` shape and the `entity_type`, `entity_id` shape work, and required columns it does not know get a value of their type). A `Cheezious\Guide\Events\GuideActivity` event is always dispatched too, and logging never stops the guide or aborts your own database transaction.

### Log in link

When at least one published page is public, visitors see "Need help? Read the guide" on your log in page. The link copies the style of a link already in your form, such as "Forgot password?", and is added to the page as it is sent, so your login view is not changed.

## Pictures and storage

- Pictures go to `storage.disk` (your default disk unless set), under `storage.path`. Each picture remembers its disk, so pictures saved before a storage change keep showing.
- Every picture is served through `/guide/media/{key}` with the same check as the page it is on; files are never linked directly. The doctor warns when the disk makes files public anyway.
- A separate S3 or MinIO bucket can be set on the Settings screen. Its keys are stored encrypted with `APP_KEY`, never shown again and never put in the config cache. It needs `league/flysystem-aws-s3-v3` in your app.
- Uploads are checked by their content, capped at the smaller of `media.max_kb` and PHP's `upload_max_filesize` and `post_max_size`, and the editor names the real limit.
- Camera details (place, device, comments) are taken out of JPEG and PNG uploads without touching the pixels; the orientation is kept.
- `guide:prune-media` runs daily through your scheduler and deletes pictures that no page, draft or kept version uses, once they are `prune_after_days` old. Try it with `--dry-run`.

## Checking the setup

```bash
php artisan guide:doctor
```

It checks the tables, the permissions (and any your app already had under the same names), who can read, how admins are recognised, the layout, the app name, the guide's built files, picture storage (it saves, reads and deletes a test file; skip with `--no-storage-test`), PHP's upload limits, the menu link, public pages, "Go to" screens, your app's checks it follows, app pages that clash with the guide's address, permission seeders, the activity log and picture cleanup. Each problem comes with its fix. It exits with an error when something stops the guide from working, so it can run in a deploy; `--json` prints the checks for other tools.

## What it stores

![What Guidebook stores](docs/images/data-model.png)

Six tables of its own: `guide_chapters`, `guide_pages`, `guide_page_revisions`, `guide_media`, `guide_settings` and `guide_owned`. In your tables it adds only its five permissions (with who holds them) and, when you have a `modules` table, its module. `guide_owned` records exactly what it added, so removing it never touches what your app already had under the same names.

The "who did this" columns copy the type of your users' key (integer, UUID or ULID) and point at your users table when it is in the same database; deleting a user keeps the guide's rows.

## Uninstalling

```bash
php artisan guide:uninstall
composer remove cheezious/guidebook
```

`guide:uninstall` lists what it will remove and asks first (it changes nothing without a yes; `--force` skips the question). Then it:

1. Deletes the picture files the guide stored (`--keep-pictures` leaves them).
2. Rolls back only the guide's own migrations, whatever batch they ran in: its tables, and the permissions and modules it added. Permissions or modules your app already had under the same names stay, with whoever holds them.
3. Removes the menu item `guide:install` added, leaving the layout exactly as it was. Any other link to the guide is reported for you to remove by hand.
4. Deletes `config/guide.php` (`--keep-config` leaves it) and clears a cached config.

## Running in production

- **Deploys:** the guide's migrations run with your normal `php artisan migrate`. Apart from `migrate` and `db:seed` (where it keeps its permissions), artisan commands, `config:cache`, `route:cache` and image builds never reach the database because of the guide.
- **Config cache:** settings saved on the Settings screen live in the database, so `config:cache` never bakes them in; use string forms for `access.admin` and `access.check`.
- **Scheduler:** `guide:prune-media` is scheduled daily; your app's scheduler must run (`schedule:work` or a cron calling `schedule:run`).
- **Proxies:** the visitor limit uses the visitor's address, so trust your load balancer (Laravel's `trustProxies`).
- **Several servers:** keep pictures on a shared disk (S3 or MinIO), not a local disk on one server.
- **Content Security Policy:** the guide's scripts and styles carry your app's nonce when you use `Vite::useCspNonce()`.
- **Docker builds:** nothing special is needed. Some images delete files from `vendor/`; the guide only needs the files in its `dist/` folder, and the doctor names any that are missing.

## Compatibility

| | Tested |
|---|---|
| PHP | 8.2, 8.3, 8.4 |
| Laravel | 12, 13 |
| spatie/laravel-permission | 6, 7, 8 |
| Databases | PostgreSQL, MySQL 8, SQLite (with table prefixes, and users on another connection) |
| User keys | Integer, UUID, ULID |
| Layouts | `@yield` layouts and `{{ $slot }}` component layouts, with fixed sidebars, sticky top bars and scrolling content areas |
| Front ends | Blade pages; Livewire, Inertia, Turbo and htmx partial responses are left alone |

Not supported: SQL Server, and spatie's teams (the guide is one for the whole app; the doctor warns when teams are on).

See [CHANGELOG.md](CHANGELOG.md) for what changed in each version and how to upgrade.

## Working on the package

```bash
composer install
composer test        # PHPUnit with Orchestra Testbench (SQLite by default)
composer lint        # Pint
npm ci
npm run build        # rebuilds dist/
```

- The browser files in `dist/` are committed, because apps never build them. After changing anything in `resources/assets/`, run `npm run build` and commit `dist/` too; CI fails when `dist/` is out of date.
- To run the tests on PostgreSQL or MySQL, set `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` and `DB_PASSWORD`. CI runs PHP 8.2 to 8.4, Laravel 12 and 13 and spatie 6 to 8 on all three databases.
- To release, push a `vX.Y.Z` tag. Packagist's own GitHub webhook picks up every push and tag, so nothing calls Packagist directly. Don't add a Packagist API call (`update-package`) to CI: Packagist then marks the package "Legacy Auto-Update, Needs Attention". CI fails if one is added.
- The diagrams are draw.io files in `docs/diagrams/`. Open one in [draw.io](https://www.drawio.com/), change it, and export it to `docs/images/` as PNG at 200% with "Include a copy of my diagram", so the picture can be opened and edited again.

## Security

Please report security problems privately through **Security > Report a vulnerability** on GitHub rather than in a public issue.

## Credits and license

Guidebook's built files include [Tiptap](https://tiptap.dev/) and [ProseMirror](https://prosemirror.net/), [SortableJS](https://github.com/SortableJS/Sortable) and [Bootstrap Icons](https://icons.getbootstrap.com/), all MIT licensed. Each package and its license is listed in [THIRD-PARTY-NOTICES.md](THIRD-PARTY-NOTICES.md), which the build writes.

Guidebook is open source under the [MIT license](LICENSE), made by Cheezious IT.
