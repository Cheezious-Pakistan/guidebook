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

- PHP 8.2 or newer (8.3 for Laravel 13)
- Laravel 12 or 13
- spatie/laravel-permission 6
- A filesystem disk for pictures (the app's default disk is used unless another is set)

## Install

The package is private. Give Composer a GitHub token that can read `Cheezious-Pakistan/laravel-guide`:

```bash
composer config --global github-oauth.github.com <token>
```

Add the repository and install:

```bash
composer config repositories.laravel-guide vcs https://github.com/Cheezious-Pakistan/laravel-guide
composer require cheezious/laravel-guide
php artisan migrate
```

Migrating does the rest:

- Creates the guide tables (`guide_chapters`, `guide_pages`, `guide_page_revisions`, `guide_media`).
- Creates the permissions `view_guide`, `create_guide`, `update_guide`, `delete_guide` and `change_guide_status`. When the app keeps permissions in a `modules` table, they get their own "Guide Management" module so the Roles screen shows them together.
- Lets every existing role read the guide (`access.readers_on_install`).

The guide is then at `/guide`, and writers manage it at `/guide/manage`. Add a menu item pointing at `route('guide.index')`, shown with `@guidecan('view_guide')`.

To change the defaults, publish the config:

```bash
php artisan vendor:publish --tag=guide-config
```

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

`access.admin` can also be a callable that receives the user.

Use `@guidecan('create_guide')` in Blade to check a guide permission the same way the guide does (admins always pass).

## Settings

All options live in `config/guide.php`, each with a short explanation. The main ones:

| Option | What it does |
|---|---|
| `path` | Address of the guide (`GUIDE_PATH`, default `guide`) |
| `layout.view`, `layout.section`, `layout.title_section` | The app layout the guide is shown inside and the sections it fills |
| `layout.rules` | Another layout for some readers, by role or permission |
| `layout.offset_top`, `layout.gutter` | Height of the app's sticky top bar and the padding around its content |
| `brand` | Name and logo shown to visitors |
| `theme` | Colours, corners and font. Only `accent` is needed; readable text colours are worked out from it |
| `screens` | Routes the "Go to" buttons may open (route name to label) |
| `storage.disk`, `storage.path` | Where pictures are kept (`GUIDE_DISK`) |
| `media` | Largest picture size and allowed types |
| `revisions_kept` | Published versions kept per page (`GUIDE_REVISIONS_KEPT`, default 20) |
| `public` | Public pages on or off, visitor rate limit, search engine blocking |
| `login_link` | The link on the log in screen |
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

`guide:prune-media` deletes pictures that no page, draft or kept version uses, once they are a day old. It runs daily through the app's scheduler when `prune_media` is on. Try it with `--dry-run`.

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

## Working on the package

```bash
composer install
composer test        # phpunit (Testbench)
composer lint        # pint
npm ci
npm run build        # rebuilds dist/
```

The browser files in `dist/` are committed, because apps never build them. After changing anything in `resources/assets/`, run `npm run build` and commit `dist/` too. CI fails when `dist/` is out of date.
