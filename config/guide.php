<?php

/*
|--------------------------------------------------------------------------
| Laravel guide
|--------------------------------------------------------------------------
|
| Defaults for the in-app user guide. `php artisan guide:install` writes a
| copy into the app with the values it found there. Super Admins can change
| most of them later on the guide's Settings screen.
|
*/

return [

    // Address of the guide, for example /guide.
    'path' => env('GUIDE_PATH', 'guide'),

    // Middleware for reading (public pages are open to visitors) and for writing.
    'middleware' => ['web'],
    'auth_middleware' => ['web', 'auth'],

    // Checks the app puts on its own screens ("change your password first")
    // that logged-in guide users pass too. "auto": what the app_home route runs
    // beyond the guide's own middleware (never signing in, permissions or rate
    // limits). Or a list of middleware names; [] for none.
    'app_gates' => 'auto',
    'app_home' => 'dashboard',

    /*
    | The app layout the guide is shown inside. It must render the section
    | named below. Rules pick another layout for some readers, for example
    | ['role' => 'Learner', 'view' => 'layouts.learner'] or
    | ['permission' => 'access_learning', 'view' => 'layouts.learner'].
    | offset_top is the app's sticky top bar height; gutter is the padding
    | the layout puts around its content (the guide spans it edge to edge).
    */
    'layout' => [
        'view' => env('GUIDE_LAYOUT', 'layouts.admin'),
        'section' => 'content',
        'title_section' => 'title',
        'rules' => [],
        'offset_top' => 60,
        'gutter' => 25,
        // The page measures the real values (sticky bars, padding, scroll box, at
        // every screen size) and uses the two above only until it has. region: the
        // CSS selector of the app's content area, when it is not <main>.
        'measure' => true,
        'region' => null,
    ],

    // The app's name and logo, used in the guide's titles and for visitors.
    'brand' => [
        'name' => env('GUIDE_BRAND', env('APP_NAME', 'Laravel')),
        'logo' => null,
    ],

    // The guide's front page. Empty: "<name> guide" and a general introduction.
    'home' => [
        'title' => null,
        'intro' => null,
    ],

    /*
    | Colours, corners and font. Only accent is needed; the readable text
    | colour, hover and soft tints are worked out from it. font "inherit"
    | uses the app's font; font_url loads a web font for visitors.
    */
    'theme' => [
        'accent' => '#2F6B4F',
        'ink' => '#1D2A2F',
        'muted' => '#5B6B70',
        'paper' => '#F6F7F5',
        'surface' => '#FFFFFF',
        'line' => '#DCE1DD',
        'mark' => '#C7901E',
        'danger' => '#A8382C',
        'radius' => 8,
        'font' => 'inherit',
        'font_url' => null,
    ],

    /*
    | Screens the guide's "Go to" buttons can open: route name => label.
    | Only routes without parameters.
    */
    'screens' => [],

    // Pictures: where they are kept and how big they may be.
    'storage' => [
        'disk' => env('GUIDE_DISK'),   // null: the app's default disk
        'path' => 'guide',
    ],
    'media' => [
        'max_kb' => 8192,
        'max_side' => 6000,
        'mimes' => ['png', 'jpg', 'jpeg', 'webp', 'gif'],
    ],

    // Published versions kept per page; pictures nothing uses are deleted daily,
    // once they are prune_after_days old (new uploads may not be in a saved draft yet).
    'revisions_kept' => (int) env('GUIDE_REVISIONS_KEPT', 20),
    'prune_media' => true,
    'prune_after_days' => 1,

    // Pages anyone can read without logging in.
    'public' => [
        'enabled' => true,
        'per_minute' => (int) env('GUIDE_PUBLIC_PER_MINUTE', 240),
        'noindex' => (bool) env('GUIDE_PUBLIC_NOINDEX', true),
    ],

    // Link to the guide on the log in screen (only when a page is public).
    // position: form (under the log in form), top (top right of the page) or bottom.
    'login_link' => [
        'enabled' => true,
        'route' => 'login',
        'text' => 'Need help? Read the guide',
        'position' => 'form',
    ],

    // A Help button on the app's screens behind its log in, for people who can read the
    // guide. position: bottom-right or bottom-left; offset_bottom and offset_side in px
    // (raise them when the app has a bar or buttons there); except: route names or
    // paths where it never shows, for example ['player.*', 'quiz/*'].
    'help_button' => [
        'enabled' => false,
        'text' => 'Help',
        'position' => 'bottom-right',
        'offset_bottom' => 20,
        'offset_side' => 20,
        'except' => [],
    ],

    /*
    | Who is an admin (can do everything, and change these settings):
    | "auto": User::isAdmin() if the app has it, else roles with an is_admin
    | column, else the role names below. "method": User::isAdmin() only.
    | "flag:is_system": roles with that column set. "roles": the names below.
    | "App\Support\GuideAdmins@check": the app's own rule, given the user
    | (a string, unlike a closure, survives config:cache).
    */
    'access' => [
        'admin' => 'auto',
        'admin_roles' => ['Super Admin'],
        'guard' => 'web',
        // Who can read: 'permission' (view_guide) or 'members' (every logged-in user).
        'readers' => 'permission',
        // The app's own extra condition, as "Class@method": given the user and the
        // permission name; returning false denies it. Admins are not asked.
        'check' => null,
        // Which roles can read after installing (and roles a seeder creates later):
        // 'all_roles', 'none' or a list of role names.
        'readers_on_install' => 'all_roles',
        // Put the guide permissions (and who holds them) back after migrate and
        // db:seed, for permission seeders that delete what they do not list.
        'self_heal' => true,
        // The permission group used when the app keeps permissions in modules.
        // parent: where the module goes when modules form a tree (a parent_id
        // column). 'auto' puts it under a "Guide" parent when the app's
        // permissions sit on child modules; a slug picks an existing parent;
        // null keeps it at the top.
        'module' => [
            'table' => 'modules',
            'slug' => 'guide_management',
            'name' => 'Guide Management',
            'parent' => 'auto',
        ],
    ],

    // Writes publishing and deleting to the app's activity_logs table when it has one.
    'activity_log' => [
        'driver' => 'auto',   // auto | off
        'table' => 'activity_logs',
    ],

];
