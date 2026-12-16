<?php

namespace Cheezious\Guide\Http\Controllers;

use Cheezious\Guide\Install\AppScan;
use Cheezious\Guide\Install\MenuItem;
use Cheezious\Guide\Models\GuideChapter;
use Cheezious\Guide\Models\GuideMedia;
use Cheezious\Guide\Models\GuidePage;
use Cheezious\Guide\Models\GuidePageRevision;
use Cheezious\Guide\Models\GuideSetting;
use Cheezious\Guide\Services\GuideMediaService;
use Cheezious\Guide\Support\Access;
use Cheezious\Guide\Support\ActivityLog;
use Cheezious\Guide\Support\Health;
use Cheezious\Guide\Support\Permissions;
use Cheezious\Guide\Support\Settings;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use League\Flysystem\AwsS3V3\AwsS3V3Adapter;

/**
 * The guide's Settings screen, for admins only. Each section saves on its own;
 * saved values override config/guide.php (see Settings).
 */
class GuideSettingsController extends Controller
{
    public const SECTIONS = [
        'overview' => 'Overview',
        'appearance' => 'Appearance',
        'placement' => 'Where it shows',
        'access' => 'Who can use it',
        'storage' => 'Picture storage',
        'history' => 'History and cleanup',
        'public' => 'Public pages',
        'screens' => '"Go to" screens',
    ];

    public const COLOURS = [
        'accent' => ['Main colour', 'Buttons, links, numbers on pictures and the current page.'],
        'ink' => ['Text', 'Headings and reading text.'],
        'muted' => ['Quiet text', 'Hints and secondary text.'],
        'paper' => ['Page', 'Behind the guide.'],
        'surface' => ['Cards', 'Panels, pictures and boxes.'],
        'line' => ['Lines', 'Borders and dividers.'],
        'mark' => ['Highlight', 'The tab above the current page and the walk-through light.'],
        'danger' => ['Danger', 'Delete buttons and "Be careful" notes.'],
    ];

    /** Plain names for what changed, for messages and the activity log. */
    private const LABELS = [
        'brand.name' => 'app name', 'brand.logo' => 'logo', 'home.title' => 'front page title', 'home.intro' => 'front page introduction',
        'theme.accent' => 'main colour', 'theme.ink' => 'text colour', 'theme.muted' => 'quiet text colour', 'theme.paper' => 'page colour',
        'theme.surface' => 'card colour', 'theme.line' => 'line colour', 'theme.mark' => 'highlight colour', 'theme.danger' => 'danger colour',
        'theme.radius' => 'corners', 'theme.font' => 'font', 'theme.font_url' => 'web font',
        'login_link.enabled' => 'log in link', 'login_link.text' => 'log in link text', 'login_link.position' => 'log in link place',
        'help_button.enabled' => 'Help button', 'help_button.text' => 'Help button text', 'help_button.position' => 'Help button place',
        'layout.rules' => 'layouts', 'storage.mode' => 'storage', 'storage.disk' => 'disk', 'storage.custom.endpoint' => 'bucket address',
        'storage.custom.region' => 'bucket region', 'storage.custom.bucket' => 'bucket', 'storage.custom.path_style' => 'path-style addresses',
        'storage.custom.key' => 'access key', 'storage.custom.secret' => 'secret key', 'media.max_kb' => 'largest picture', 'media.max_side' => 'widest picture',
        'revisions_kept' => 'versions kept', 'prune_media' => 'picture cleanup', 'prune_after_days' => 'cleanup delay',
        'public.enabled' => 'public pages', 'public.per_minute' => 'visitor limit', 'public.noindex' => 'search engines', 'screens' => '"Go to" screens',
    ];

    public function __construct(
        private readonly Settings $settings,
        private readonly Access $access,
        private readonly ActivityLog $log,
    ) {}

    public function index(Health $health, AppScan $scan, GuideMediaService $media, Permissions $permissions)
    {
        $this->access->authorizeAdmin();

        $package = require __DIR__.'/../../../config/guide.php';
        $appDisk = (string) ($this->settings->default('storage.disk') ?: config('filesystems.default', 'local'));

        return view('guide::manage.settings', [
            'sections' => self::SECTIONS,
            'colours' => self::COLOURS,
            'settings' => $this->settings,
            'checks' => $health->checks(false),
            'summary' => [
                'chapters' => GuideChapter::count(),
                'pages' => GuidePage::count(),
                'published' => GuidePage::published()->count(),
                'public' => GuidePage::published()->where('is_public', true)->count(),
                'pictures' => GuideMedia::count(),
                'versions' => GuidePageRevision::count(),
            ],
            'detected' => $scan->theme(),
            'packageTheme' => $package['theme'],
            'roles' => $this->roles($permissions),
            'layouts' => $this->layouts($scan),
            'storage' => [
                'mode' => $this->storageMode(),
                'now' => $health->describeDisk($media->diskName()),
                'app' => $health->describeDisk($appDisk),
                'appDisk' => $appDisk,
                'disks' => array_values(array_diff(array_keys((array) config('filesystems.disks', [])), [Settings::CUSTOM_DISK])),
                'counts' => $media->countsByDisk(),
                's3' => self::canUseS3(),
                'custom' => [
                    'endpoint' => $this->settings->get('storage.custom.endpoint'),
                    'region' => $this->settings->get('storage.custom.region'),
                    'bucket' => $this->settings->get('storage.custom.bucket'),
                    'path_style' => (bool) $this->settings->get('storage.custom.path_style', true),
                    'has_key' => $this->settings->has('storage.custom.key'),
                    'has_secret' => $this->settings->has('storage.custom.secret'),
                ],
            ],
            'screens' => $this->screenChoices($scan),
            'menuLink' => (new MenuItem($scan))->present(),
            'publicPages' => GuidePage::published()->where('is_public', true)->whereHas('chapter', fn ($q) => $q->active())->with('chapter')->orderBy('title')->get(),
            'unusedPictures' => $media->prune(now()->subDays(max(1, (int) config('guide.prune_after_days', 1))), true),
        ]);
    }

    public function update(Request $request, string $section): RedirectResponse
    {
        $this->access->authorizeAdmin();
        abort_unless(isset(self::SECTIONS[$section]) && $section !== 'overview', 404);

        if ($request->filled('reset')) {
            return $this->reset($request, $section);
        }

        $extra = [];
        $values = match ($section) {
            'appearance' => $this->appearance($request),
            'placement' => $this->placement($request),
            'access' => $this->accessSection($request, $extra),
            'storage' => $this->storageSection($request),
            'history' => $this->history($request),
            'public' => $this->publicSection($request),
            'screens' => $this->screensSection($request),
        };

        $changes = $this->settings->put($values, $request->user()?->getAuthIdentifier()) + $extra;
        $this->logChanges($request, $section, $changes);

        return $this->back($section, $changes === [] ? 'Nothing changed.' : self::SECTIONS[$section].' saved.');
    }

    /** Tries storage settings before they are saved: saves, reads and deletes a test file. */
    public function testStorage(Request $request, Health $health): JsonResponse
    {
        $this->access->authorizeAdmin();

        try {
            [$disk, $where] = $this->candidateDisk($request, $health);
        } catch (ValidationException $e) {
            return response()->json(['ok' => false, 'message' => collect($e->errors())->flatten()->first()]);
        }

        $problem = $health->probe($disk);

        return response()->json([
            'ok' => $problem === null,
            'message' => $problem === null ? "Works: a test file was saved to {$where}, read back and deleted." : $problem,
        ]);
    }

    /** Deletes pictures no page uses, now rather than at the next daily cleanup. */
    public function cleanup(Request $request, GuideMediaService $media): RedirectResponse
    {
        $this->access->authorizeAdmin();
        $count = $media->prune(now()->subDays(max(1, (int) config('guide.prune_after_days', 1))));
        $this->log->record('guide_settings_updated', new GuideSetting(['key' => 'history']), $this->who($request)." deleted {$count} unused guide ".Str::plural('picture', $count));

        return $this->back('history', $count === 0 ? 'No unused pictures to delete.' : "{$count} unused ".Str::plural('picture', $count).' deleted.');
    }

    private function appearance(Request $request): array
    {
        $colour = ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'];
        $data = $this->check($request, 'appearance', [
            'brand.name' => ['nullable', 'string', 'max:60'],
            'brand.logo' => ['nullable', 'string', 'max:500', 'regex:#^(https://|/)[^\s"\'<>]+$#'],
            'home.title' => ['nullable', 'string', 'max:80'],
            'home.intro' => ['nullable', 'string', 'max:300'],
            'theme.radius' => ['required', 'integer', 'min:0', 'max:16'],
            'theme.font' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9 \-]+$/'],
            'theme.font_url' => ['nullable', 'url', 'starts_with:https://', 'max:500'],
        ] + array_fill_keys(array_map(fn ($k) => "theme.{$k}", array_keys(self::COLOURS)), $colour), [
            'theme.*.regex' => 'Use a colour like #2F6B4F.',
            'brand.logo.regex' => 'Use an address starting with https:// or /.',
            'theme.font.regex' => 'Use letters, numbers, spaces and dashes only.',
            'theme.font_url.starts_with' => 'Use an https:// address.',
        ]);

        $values = [];

        foreach (self::COLOURS as $key => $label) {
            $values["theme.{$key}"] = strtoupper($data['theme'][$key]);
        }

        return $values + [
            'theme.radius' => (int) $data['theme']['radius'],
            'theme.font' => $data['theme']['font'] ?? null,
            'theme.font_url' => $data['theme']['font_url'] ?? null,
            'brand.name' => $data['brand']['name'] ?? null,
            'brand.logo' => $data['brand']['logo'] ?? null,
            'home.title' => $data['home']['title'] ?? null,
            'home.intro' => $data['home']['intro'] ?? null,
        ];
    }

    private function placement(Request $request): array
    {
        $data = $this->check($request, 'placement', [
            'login_link.text' => ['required', 'string', 'min:3', 'max:80'],
            'login_link.position' => ['required', Rule::in(['form', 'top', 'bottom'])],
            'help_button.text' => ['required', 'string', 'min:1', 'max:30'],
            'help_button.position' => ['required', Rule::in(['bottom-right', 'bottom-left'])],
        ]);

        return [
            'login_link.enabled' => $request->boolean('login_link.enabled'),
            'login_link.text' => $data['login_link']['text'],
            'login_link.position' => $data['login_link']['position'],
            'help_button.enabled' => $request->boolean('help_button.enabled'),
            'help_button.text' => $data['help_button']['text'],
            'help_button.position' => $data['help_button']['position'],
        ];
    }

    /** Role permissions are changed here directly; layout rules are a setting. */
    private function accessSection(Request $request, array &$changes): array
    {
        $roleModel = config('permission.models.role');
        // Guide permissions live on one guard; roles of other guards cannot hold them
        $roles = is_string($roleModel) && class_exists($roleModel) ? $roleModel::query()->where('guard_name', config('guide.access.guard', 'web'))->get() : collect();
        $layouts = $this->layouts(app(AppScan::class));
        $data = $this->check($request, 'access', [
            'roles' => ['array'],
            'roles.*' => ['array'],
            'roles.*.*' => ['string', Rule::in(Permissions::ALL)],
            'rules' => ['array', 'max:20'],
            'rules.*.by' => ['required', Rule::in(['role', 'permission'])],
            'rules.*.value' => ['required', 'string', 'max:150'],
            'rules.*.view' => ['required', 'string', Rule::in($layouts)],
        ], ['rules.*.view.in' => 'Choose one of the layouts in the list.']);

        foreach ($roles as $role) {
            if ($this->access->roleIsAdmin($role)) {
                continue;
            }

            $has = $role->permissions->pluck('name')->intersect(Permissions::ALL)->values()->all();
            $wanted = array_values(array_intersect(Permissions::ALL, (array) ($data['roles'][$role->id] ?? [])));
            $remove = array_values(array_diff($has, $wanted));
            $add = array_values(array_diff($wanted, $has));

            foreach ($remove as $permission) {
                $role->revokePermissionTo($permission);
            }

            if ($add !== []) {
                $role->givePermissionTo($add);
            }

            if ($remove !== [] || $add !== []) {
                $changes["role:{$role->name}"] = [$has, $wanted];
            }
        }

        $rules = [];

        foreach ((array) ($data['rules'] ?? []) as $i => $rule) {
            $exists = $rule['by'] === 'role' ? $roles->contains('name', $rule['value']) : in_array($rule['value'], $this->permissionNames(), true);

            if (! $exists) {
                throw ValidationException::withMessages(["rules.{$i}.value" => "There is no {$rule['by']} named \"{$rule['value']}\"."])->errorBag('guide')->redirectTo($this->url('access'));
            }

            $rules[] = [$rule['by'] => $rule['value'], 'view' => $rule['view']];
        }

        return ['layout.rules' => $rules];
    }

    private function storageSection(Request $request): array
    {
        $health = app(Health::class);
        [$disk, $where, $values] = $this->candidateDisk($request, $health, withValues: true);

        if (($problem = $health->probe($disk)) !== null) {
            throw ValidationException::withMessages(['storage' => "Could not use {$where}. {$problem}"])->errorBag('guide')->redirectTo($this->url('storage'));
        }

        $limits = $this->check($request, 'storage', [
            'media.max_mb' => ['required', 'integer', 'min:1', 'max:20'],
            'media.max_side' => ['required', 'integer', 'min:500', 'max:10000'],
        ]);

        return $values + [
            'media.max_kb' => (int) $limits['media']['max_mb'] * 1024,
            'media.max_side' => (int) $limits['media']['max_side'],
        ];
    }

    private function history(Request $request): array
    {
        $data = $this->check($request, 'history', [
            'revisions_kept' => ['required', 'integer', 'min:1', 'max:100'],
            'prune_after_days' => ['required', 'integer', 'min:1', 'max:30'],
        ]);

        return [
            'revisions_kept' => (int) $data['revisions_kept'],
            'prune_media' => $request->boolean('prune_media'),
            'prune_after_days' => (int) $data['prune_after_days'],
        ];
    }

    private function publicSection(Request $request): array
    {
        $data = $this->check($request, 'public', ['public.per_minute' => ['required', 'integer', 'min:10', 'max:5000']]);

        return [
            'public.enabled' => $request->boolean('public.enabled'),
            'public.per_minute' => (int) $data['public']['per_minute'],
            'public.noindex' => $request->boolean('public.noindex'),
        ];
    }

    private function screensSection(Request $request): array
    {
        $allowed = array_keys($this->screenChoices(app(AppScan::class)));
        $data = $this->check($request, 'screens', [
            'screens' => ['array'],
            'screens.*.route' => ['required', 'string', Rule::in($allowed)],
            'screens.*.label' => ['nullable', 'string', 'max:60'],
        ]);

        $screens = [];

        foreach ((array) ($data['screens'] ?? []) as $i => $row) {
            if ($request->boolean("screens.{$i}.on")) {
                $screens[$row['route']] = trim((string) ($row['label'] ?? '')) ?: Str::ucfirst(str_replace(['-', '_', '.'], ' ', (string) preg_replace('/\.index$/', '', $row['route'])));
            }
        }

        return ['screens' => $screens];
    }

    private function reset(Request $request, string $section): RedirectResponse
    {
        $key = (string) $request->input('reset');

        if ($section === 'storage' && $key === 'storage.custom') {
            if ($this->storageMode() === 'custom' || ($this->mediaCounts()[Settings::CUSTOM_DISK] ?? 0) > 0) {
                return $this->back('storage', 'The separate bucket is in use, so it is kept.', error: true);
            }

            $keys = array_values(array_filter(array_keys($this->settings->all()), fn ($k) => str_starts_with($k, 'storage.custom.')));
            $this->logChanges($request, $section, $this->settings->put(array_fill_keys($keys, null), $request->user()?->getAuthIdentifier()));

            return $this->back('storage', 'The separate bucket was forgotten.');
        }

        $allowed = $this->sectionKeys($section);
        $keys = $key === '*' ? $allowed : array_intersect([$key], $allowed);
        abort_if($keys === [], 422);

        $changes = $this->settings->put(array_fill_keys($keys, null), $request->user()?->getAuthIdentifier());
        $this->logChanges($request, $section, $changes);

        return $this->back($section, $key === '*'
            ? self::SECTIONS[$section].' is back to the values in config/guide.php.'
            : Str::ucfirst(self::LABELS[$key] ?? $key).' is back to the value in config/guide.php.');
    }

    /** @return array<int,string> */
    private function sectionKeys(string $section): array
    {
        return match ($section) {
            'appearance' => array_merge(['brand.name', 'brand.logo', 'home.title', 'home.intro', 'theme.radius', 'theme.font', 'theme.font_url'], array_map(fn ($k) => "theme.{$k}", array_keys(self::COLOURS))),
            'placement' => ['login_link.enabled', 'login_link.text', 'login_link.position', 'help_button.enabled', 'help_button.text', 'help_button.position'],
            'access' => ['layout.rules'],
            'storage' => ['storage.mode', 'storage.disk', 'media.max_kb', 'media.max_side'],
            'history' => ['revisions_kept', 'prune_media', 'prune_after_days'],
            'public' => ['public.enabled', 'public.per_minute', 'public.noindex'],
            'screens' => ['screens'],
            default => [],
        };
    }

    /**
     * The disk the storage form describes, its description, and the values that would be saved.
     *
     * @return array{0:Filesystem,1:string,2?:array<string,mixed>}
     */
    private function candidateDisk(Request $request, Health $health, bool $withValues = false): array
    {
        $disks = array_values(array_diff(array_keys((array) config('filesystems.disks', [])), [Settings::CUSTOM_DISK]));
        $data = $this->check($request, 'storage', [
            'storage.mode' => ['required', Rule::in(['app', 'disk', 'custom'])],
            'storage.disk' => ['nullable', 'required_if:storage.mode,disk', Rule::in($disks)],
            'storage.custom.endpoint' => ['nullable', 'url', 'max:300'],
            'storage.custom.region' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9-]+$/'],
            'storage.custom.bucket' => ['nullable', 'required_if:storage.mode,custom', 'string', 'min:3', 'max:63', 'regex:/^[a-z0-9][a-z0-9.\-]+$/'],
            'storage.custom.key' => ['nullable', 'string', 'max:200'],
            'storage.custom.secret' => ['nullable', 'string', 'max:300'],
        ], [
            'storage.disk.required_if' => 'Choose a disk.',
            'storage.custom.bucket.required_if' => 'Enter the bucket name.',
            'storage.custom.bucket.regex' => 'Use lowercase letters, numbers, dots and dashes.',
            'storage.custom.region.regex' => 'Use lowercase letters, numbers and dashes, like us-east-1.',
        ]);
        $mode = $data['storage']['mode'];

        if ($mode === 'custom') {
            $custom = (array) ($data['storage']['custom'] ?? []);
            $custom['key'] = ($custom['key'] ?? null) ?: $this->settings->get('storage.custom.key');
            $custom['secret'] = ($custom['secret'] ?? null) ?: $this->settings->get('storage.custom.secret');
            $custom['path_style'] = $request->boolean('storage.custom.path_style');

            if (! $custom['key'] || ! $custom['secret']) {
                throw ValidationException::withMessages(['storage.custom.key' => 'Enter the access key and the secret key.'])->errorBag('guide')->redirectTo($this->url('storage'));
            }

            if (! self::canUseS3()) {
                throw ValidationException::withMessages(['storage' => 'This app cannot talk to S3 yet. Add the package league/flysystem-aws-s3-v3 to the app first.'])->errorBag('guide')->redirectTo($this->url('storage'));
            }

            $disk = Storage::build((array) $this->settings->customDisk($custom));
            $where = 'the bucket '.$custom['bucket'].(! empty($custom['endpoint']) ? ' at '.$custom['endpoint'] : '');
            $values = [
                'storage.mode' => 'custom',
                'storage.disk' => null,
                'storage.custom.endpoint' => $custom['endpoint'] ?? null,
                'storage.custom.region' => $custom['region'] ?? null,
                'storage.custom.bucket' => $custom['bucket'],
                'storage.custom.path_style' => $custom['path_style'],
            ];

            foreach (['key', 'secret'] as $secret) {
                if (! empty($data['storage']['custom'][$secret])) {
                    $values["storage.custom.{$secret}"] = $data['storage']['custom'][$secret];
                }
            }
        } else {
            $name = $mode === 'disk' ? $data['storage']['disk'] : (string) ($this->settings->default('storage.disk') ?: config('filesystems.default', 'local'));
            $disk = Storage::disk($name);
            $where = $health->describeDisk($name);
            $values = ['storage.mode' => null, 'storage.disk' => $mode === 'disk' ? $name : null];
        }

        return $withValues ? [$disk, $where, $values] : [$disk, $where];
    }

    /** Whether the app has the S3 driver a separate bucket needs. */
    public static function canUseS3(): bool
    {
        return class_exists(AwsS3V3Adapter::class);
    }

    private function storageMode(): string
    {
        return match (true) {
            $this->settings->get('storage.mode') === 'custom' => 'custom',
            $this->settings->has('storage.disk') => 'disk',
            default => 'app',
        };
    }

    /** @return array<string,int> */
    private function mediaCounts(): array
    {
        return app(GuideMediaService::class)->countsByDisk();
    }

    /**
     * Roles and the guide permissions each has.
     *
     * @return array<int,array{id:mixed,name:string,admin:bool,permissions:array<int,string>}>
     */
    private function roles(Permissions $permissions): array
    {
        $roleModel = config('permission.models.role');

        if (! $permissions->available() || ! is_string($roleModel) || ! class_exists($roleModel)) {
            return [];
        }

        return $roleModel::query()->where('guard_name', config('guide.access.guard', 'web'))->with('permissions')->orderBy('name')->get()->map(fn ($role) => [
            'id' => $role->id,
            'name' => $role->name,
            'admin' => $this->access->roleIsAdmin($role),
            'permissions' => $role->permissions->pluck('name')->intersect(Permissions::ALL)->values()->all(),
        ])->all();
    }

    /** Layouts readers can be given: the ones the app's pages use, and any already chosen. @return array<int,string> */
    private function layouts(AppScan $scan): array
    {
        $layout = $scan->layout();
        $views = array_merge(
            [(string) config('guide.layout.view')],
            $layout['view'] ? [$layout['view']] : [],
            array_keys($layout['others']),
            array_column((array) config('guide.layout.rules', []), 'view'),
        );

        return array_values(array_unique(array_filter($views, fn ($view) => is_string($view) && $view !== '' && View::exists($view))));
    }

    /** @return array<int,string> */
    private function permissionNames(): array
    {
        $model = config('permission.models.permission');

        return is_string($model) && class_exists($model) ? $model::query()->pluck('name')->all() : [];
    }

    /**
     * Screens "Go to" buttons can open: the app's named pages that need no details, menu items first.
     *
     * @return array<string,array{label:string,on:bool,menu:bool}>
     */
    private function screenChoices(AppScan $scan): array
    {
        $chosen = (array) config('guide.screens', []);
        $menu = (new MenuItem($scan))->links();
        $choices = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $name = $route->getName();

            if (! $name || ! in_array('GET', $route->methods(), true) || preg_match('/\{[^}?]+\}/', $route->uri())
                || preg_match('/^(guide\.|password\.|verification\.|login|logout|register|sanctum\.|ignition\.|livewire\.|debugbar\.|telescope|horizon|storage\.|filament\.)/', $name)
                || str_starts_with($route->uri(), 'api/') || $name === 'up') {
                continue;
            }

            $choices[$name] = [
                'label' => $chosen[$name] ?? $menu[$name] ?? Str::ucfirst(str_replace(['-', '_', '.'], ' ', (string) preg_replace('/\.index$/', '', $name))),
                'on' => isset($chosen[$name]),
                'menu' => isset($menu[$name]),
            ];
        }

        uksort($choices, fn ($a, $b) => [! $choices[$a]['on'], ! $choices[$a]['menu'], $a] <=> [! $choices[$b]['on'], ! $choices[$b]['menu'], $b]);

        return $choices;
    }

    private function check(Request $request, string $section, array $rules, array $messages = []): array
    {
        $validator = Validator::make($request->all(), $rules, $messages);

        if ($validator->fails()) {
            // Own bag: app layouts that list $errors at the top would show these twice
            throw (new ValidationException($validator))->errorBag('guide')->redirectTo($this->url($section));
        }

        return $validator->validated();
    }

    private function logChanges(Request $request, string $section, array $changes): void
    {
        if ($changes === []) {
            return;
        }

        $mask = fn ($key, $value) => in_array($key, Settings::SECRETS, true) ? ($value ? '(changed)' : null) : $value;
        $names = array_map(fn ($key) => str_starts_with($key, 'role:') ? 'permissions of '.substr($key, 5) : (self::LABELS[$key] ?? $key), array_keys($changes));

        $this->log->record(
            'guide_settings_updated',
            new GuideSetting(['key' => $section]),
            $this->who($request).' changed the guide settings, '.Str::lower(self::SECTIONS[$section]).': '.implode(', ', $names),
            array_map(fn ($key) => $mask($key, $changes[$key][1]), array_combine(array_keys($changes), array_keys($changes))),
            array_map(fn ($key) => $mask($key, $changes[$key][0]), array_combine(array_keys($changes), array_keys($changes))),
        );
    }

    private function who(Request $request): string
    {
        return Access::nameOf($request->user());
    }

    private function url(string $section): string
    {
        return route('guide.settings').'#'.$section;
    }

    private function back(string $section, string $message, bool $error = false): RedirectResponse
    {
        return redirect()->to($this->url($section))->with($error ? 'guide_error' : 'guide_status', $message);
    }
}
