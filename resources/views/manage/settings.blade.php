@extends('guide::shell', ['guideTitle' => 'Guide settings', 'guideScripts' => ['settings.js'], 'guideEditorStyles' => true])

@php
    $counts = collect($checks)->countBy('status');
    $problems = ($counts['fail'] ?? 0) + ($counts['warn'] ?? 0);
    $value = fn (string $key) => old($key, config('guide.'.$key));
    $packageFill = array_intersect_key($packageTheme, array_flip(['accent', 'ink', 'muted', 'paper', 'surface', 'line', 'mark', 'danger', 'radius', 'font', 'font_url']));
@endphp

@section('guide-shell')
    <div class="gm gs" data-gs
         data-status="{{ session('guide_status') }}"
         data-error="{{ session('guide_error') ?? ($errors->getBag('guide')->any() ? 'Some settings need a look. See the notes in red.' : '') }}">
        <header class="gm-head">
            <div>
                <h1 class="gm-title">Guide settings</h1>
                <p class="gm-lead">Only admins see this page. Changes apply as soon as you save. Anything not changed here comes from config/guide.php.</p>
            </div>
            <div class="gm-head-actions">
                <a href="{{ route('guide.manage') }}" class="g-btn"><x-guide::icon name="arrow-left" /> Guide manager</a>
                <a href="{{ route('guide.index') }}" class="g-btn"><x-guide::icon name="book" /> Open the guide</a>
            </div>
        </header>

        <div class="gs-layout">
            <nav class="gs-nav" aria-label="Settings sections">
                @foreach ($sections as $id => $title)
                    <a href="#{{ $id }}" class="gs-nav-link" data-gs-nav="{{ $id }}">
                        <span>{{ $title }}</span>
                        @if ($id === 'overview' && $problems > 0)
                            <span class="gs-count" title="{{ $problems }} to look at">{{ $problems }}</span>
                        @endif
                    </a>
                @endforeach
            </nav>

            <div class="gs-sections">
                {{-- Overview --}}
                <section id="overview" class="gs-section" aria-labelledby="overview-title" data-gs-section>
                    <header class="gs-section-head">
                        <h2 id="overview-title">Overview</h2>
                        <p>
                            {{ $summary['chapters'] }} {{ \Illuminate\Support\Str::plural('chapter', $summary['chapters']) }},
                            {{ $summary['published'] }} of {{ $summary['pages'] }} {{ \Illuminate\Support\Str::plural('page', $summary['pages']) }} published
                            ({{ $summary['public'] }} public), {{ $summary['pictures'] }} {{ \Illuminate\Support\Str::plural('picture', $summary['pictures']) }}
                            and {{ $summary['versions'] }} kept {{ \Illuminate\Support\Str::plural('version', $summary['versions']) }}.
                        </p>
                    </header>

                    <ul class="gs-checks">
                        @foreach ($checks as $check)
                            <li class="gs-check is-{{ $check['status'] }}">
                                <span class="gs-check-mark">
                                    @if ($check['status'] === 'ok')
                                        <x-guide::icon name="check-circle-fill" />
                                    @elseif ($check['status'] === 'warn')
                                        <x-guide::icon name="exclamation-triangle-fill" />
                                    @elseif ($check['status'] === 'fail')
                                        <x-guide::icon name="x-octagon-fill" />
                                    @else
                                        <x-guide::icon name="info-circle-fill" />
                                    @endif
                                    <span class="g-sr-only">{{ ['ok' => 'Fine', 'warn' => 'Check', 'fail' => 'Problem', 'info' => 'Note'][$check['status']] }}:</span>
                                </span>
                                <div class="gs-check-body">
                                    <strong>{{ $check['title'] }}</strong>
                                    <p>{{ $check['detail'] }}</p>
                                    @if ($check['fix'])
                                        <p class="gs-fix">Fix: {{ $check['fix'] }}</p>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>

                    <div class="gs-actions">
                        <button type="button" class="g-btn" data-gs-test-storage="{{ route('guide.settings.storage-test') }}" data-gs-test-form="storage">
                            <x-guide::icon name="hdd-network" /> Test picture storage
                        </button>
                        <p class="gs-result" data-gs-test-result role="status"></p>
                    </div>
                </section>

                {{-- Appearance --}}
                <form id="appearance" class="gs-section" method="POST" action="{{ route('guide.settings.update', 'appearance') }}" data-gs-section data-gs-form novalidate>
                    @csrf
                    @method('PUT')
                    <button type="submit" class="g-sr-only" tabindex="-1" aria-hidden="true">Save</button>

                    <header class="gs-section-head">
                        <h2>Appearance</h2>
                        <p>Colours, corners and font, so the guide looks like part of the app. Text in the main colour is darkened until it is easy to read, and text on main-colour buttons is white or dark, whichever reads better.</p>
                    </header>

                    <div class="gs-appearance">
                        <div class="gs-fields">
                            <div class="gs-fill">
                                <button type="button" class="g-btn is-small" data-gs-fill='@json($detected['values'])' @disabled($detected['values'] === [])>
                                    <x-guide::icon name="magic" /> Match this app
                                </button>
                                <button type="button" class="g-btn is-small" data-gs-fill='@json($packageFill)'>
                                    <x-guide::icon name="palette" /> Use the guide's own colours
                                </button>
                                <p class="g-help">
                                    @if ($detected['values'])
                                        "Match this app" uses what was found in {{ collect($detected['found'])->map(fn ($s) => \Illuminate\Support\Str::after($s, ' in '))->unique()->implode(', ') }}. Nothing changes until you save.
                                    @else
                                        No colours were found in the app's stylesheets.
                                    @endif
                                </p>
                            </div>

                            <fieldset class="gs-group">
                                <legend>Colours</legend>
                                <div class="gs-colours">
                                    @foreach ($colours as $key => [$label, $help])
                                        <div class="gs-colour">
                                            <label class="g-label" for="theme-{{ $key }}">{{ $label }}</label>
                                            <div class="gs-colour-input">
                                                <input type="color" class="gs-swatch" value="{{ $value('theme.'.$key) }}" data-gs-picker="{{ $key }}" aria-label="{{ $label }}: pick a colour" tabindex="-1">
                                                <input type="text" id="theme-{{ $key }}" name="theme[{{ $key }}]" class="g-input" value="{{ $value('theme.'.$key) }}"
                                                       maxlength="7" spellcheck="false" autocomplete="off" data-gs-colour="{{ $key }}" aria-describedby="theme-{{ $key }}-help">
                                            </div>
                                            <p class="g-help" id="theme-{{ $key }}-help">{{ $help }}</p>
                                            @include('guide::manage.settings.changed', ['key' => 'theme.'.$key])
                                            @include('guide::manage.settings.error', ['key' => 'theme.'.$key])
                                        </div>
                                    @endforeach
                                </div>
                            </fieldset>

                            <fieldset class="gs-group">
                                <legend>Shape and type</legend>
                                <div class="g-field">
                                    <label class="g-label" for="theme-radius">Corners</label>
                                    <div class="gs-range">
                                        <input type="range" id="theme-radius" name="theme[radius]" min="0" max="16" step="1" value="{{ $value('theme.radius') }}" data-gs-radius>
                                        <output for="theme-radius" data-gs-radius-out>{{ $value('theme.radius') }}px</output>
                                    </div>
                                    @include('guide::manage.settings.changed', ['key' => 'theme.radius'])
                                    @include('guide::manage.settings.error', ['key' => 'theme.radius'])
                                </div>
                                <div class="g-field">
                                    <label class="g-label" for="theme-font">Font</label>
                                    <input type="text" id="theme-font" name="theme[font]" class="g-input" list="gs-fonts" value="{{ $value('theme.font') }}" placeholder="inherit" data-gs-font>
                                    <datalist id="gs-fonts">
                                        <option value="inherit">
                                        @if (! empty($detected['values']['font']))
                                            <option value="{{ $detected['values']['font'] }}">
                                        @endif
                                    </datalist>
                                    <p class="g-help">"inherit" uses the app's own font. A named font also needs its web font address below, for visitors who are not logged in.</p>
                                    @include('guide::manage.settings.changed', ['key' => 'theme.font'])
                                    @include('guide::manage.settings.error', ['key' => 'theme.font'])
                                </div>
                                <div class="g-field">
                                    <label class="g-label" for="theme-font-url">Web font address</label>
                                    <input type="url" id="theme-font-url" name="theme[font_url]" class="g-input" value="{{ $value('theme.font_url') }}" placeholder="https://fonts.googleapis.com/css2?family=..." data-gs-font-url>
                                    @include('guide::manage.settings.changed', ['key' => 'theme.font_url'])
                                    @include('guide::manage.settings.error', ['key' => 'theme.font_url'])
                                </div>
                            </fieldset>

                            <fieldset class="gs-group">
                                <legend>Names</legend>
                                <div class="g-field">
                                    <label class="g-label" for="brand-name">App name</label>
                                    <input type="text" id="brand-name" name="brand[name]" class="g-input" value="{{ $value('brand.name') }}" maxlength="60" data-gs-brand>
                                    <p class="g-help">Used in the guide's titles and shown to visitors.</p>
                                    @include('guide::manage.settings.changed', ['key' => 'brand.name'])
                                    @include('guide::manage.settings.error', ['key' => 'brand.name'])
                                </div>
                                <div class="g-field">
                                    <label class="g-label" for="brand-logo">Logo address <span class="gs-optional">optional</span></label>
                                    <input type="text" id="brand-logo" name="brand[logo]" class="g-input" value="{{ $value('brand.logo') }}" placeholder="/images/logo.svg" maxlength="500">
                                    <p class="g-help">Shown to visitors next to the app name. Leave empty to show its first letter.</p>
                                    @include('guide::manage.settings.changed', ['key' => 'brand.logo'])
                                    @include('guide::manage.settings.error', ['key' => 'brand.logo'])
                                </div>
                                <div class="g-field">
                                    <label class="g-label" for="home-title">Front page title <span class="gs-optional">optional</span></label>
                                    <input type="text" id="home-title" name="home[title]" class="g-input" value="{{ $value('home.title') }}" placeholder="{{ config('guide.brand.name') }} guide" maxlength="80">
                                    @include('guide::manage.settings.changed', ['key' => 'home.title'])
                                    @include('guide::manage.settings.error', ['key' => 'home.title'])
                                </div>
                                <div class="g-field">
                                    <label class="g-label" for="home-intro">Front page introduction <span class="gs-optional">optional</span></label>
                                    <textarea id="home-intro" name="home[intro]" class="g-input" rows="3" maxlength="300" placeholder="How to use {{ config('guide.brand.name') }}, in plain words and pictures.">{{ $value('home.intro') }}</textarea>
                                    @include('guide::manage.settings.changed', ['key' => 'home.intro'])
                                    @include('guide::manage.settings.error', ['key' => 'home.intro'])
                                </div>
                            </fieldset>
                        </div>

                        <aside class="gs-preview-wrap" aria-label="Preview">
                            <div class="gs-preview" data-gs-preview>
                                <p class="gs-preview-crumb">Guide <span aria-hidden="true">/</span> 1 Getting started</p>
                                <p class="gs-preview-title">Log in</p>
                                <p class="gs-preview-text">Open <span data-gs-brand-out>{{ config('guide.brand.name') }}</span> and type your username. <a href="#appearance" tabindex="-1">Forgot your password?</a></p>
                                <div class="gs-preview-shot" aria-hidden="true">
                                    <span class="gs-preview-bar"></span>
                                    <span class="gs-preview-bar is-short"></span>
                                    <span class="gs-preview-pin is-first">1</span>
                                    <span class="gs-preview-pin is-second">2</span>
                                </div>
                                <p class="gs-preview-tip"><strong>Tip</strong> You cannot break anything by looking around.</p>
                                <div class="gs-preview-actions">
                                    <span class="g-btn is-primary is-small">Next page</span>
                                    <span class="g-btn is-small">Back</span>
                                </div>
                                <p class="gs-preview-current">1.1 Log in</p>
                                <p class="gs-preview-danger">Delete page</p>
                            </div>
                            <dl class="gs-contrast" data-gs-contrast>
                                <div><dt>Text on buttons</dt><dd data-gs-ratio="on-accent"></dd></div>
                                <div><dt>Links</dt><dd data-gs-ratio="accent-text"></dd></div>
                                <div><dt>Text</dt><dd data-gs-ratio="ink"></dd></div>
                                <div><dt>Quiet text</dt><dd data-gs-ratio="muted"></dd></div>
                            </dl>
                            <p class="g-help">Readable means at least 4.5 to 1 against the card colour.</p>
                        </aside>
                    </div>

                    <div class="gs-actions">
                        <button type="submit" class="g-btn is-primary"><x-guide::icon name="check-lg" /> Save appearance</button>
                        <button type="submit" name="reset" value="*" class="g-btn" data-gs-confirm="Put every appearance value back to what config/guide.php says?">Reset to config</button>
                        <span class="gs-dirty" data-gs-dirty hidden>Not saved yet</span>
                    </div>
                </form>

                {{-- Where it shows --}}
                <form id="placement" class="gs-section" method="POST" action="{{ route('guide.settings.update', 'placement') }}" data-gs-section data-gs-form novalidate>
                    @csrf
                    @method('PUT')
                    <button type="submit" class="g-sr-only" tabindex="-1" aria-hidden="true">Save</button>

                    <header class="gs-section-head">
                        <h2>Where it shows</h2>
                        <p>Ways in to the guide. The log in link and the Help button are added to the app's pages as they are sent, so the app's own views stay as they are.</p>
                    </header>

                    <div class="gs-group">
                        <p class="gs-subhead">Menu</p>
                        @if ($menuLink)
                            <p class="gs-state is-ok"><x-guide::icon name="check-circle-fill" /> The menu links to the guide, in {{ $menuLink }}.</p>
                        @else
                            <p class="gs-state is-warn"><x-guide::icon name="exclamation-triangle-fill" /> The menu has no Guide item yet. Run <code>php artisan guide:install</code> to add one that looks like the other items.</p>
                        @endif
                    </div>

                    <fieldset class="gs-group">
                        <legend>Link on the log in screen</legend>
                        <label class="gs-switch">
                            <input type="checkbox" name="login_link[enabled]" value="1" @checked(old('login_link.enabled', config('guide.login_link.enabled')))>
                            <span>Show a link to the guide on the log in screen</span>
                        </label>
                        <p class="g-help">Shown only while at least one page is public ({{ $publicPages->count() }} now).</p>
                        @include('guide::manage.settings.changed', ['key' => 'login_link.enabled'])
                        <div class="g-field">
                            <label class="g-label" for="login-text">Link text</label>
                            <input type="text" id="login-text" name="login_link[text]" class="g-input" value="{{ $value('login_link.text') }}" maxlength="80">
                            @include('guide::manage.settings.changed', ['key' => 'login_link.text'])
                            @include('guide::manage.settings.error', ['key' => 'login_link.text'])
                        </div>
                        <div class="gs-choices" role="radiogroup" aria-label="Where the link goes">
                            @foreach (['form' => 'Under the log in form', 'top' => 'Top right of the page', 'bottom' => 'Bottom of the page'] as $position => $label)
                                <label class="gs-choice">
                                    <input type="radio" name="login_link[position]" value="{{ $position }}" @checked(old('login_link.position', config('guide.login_link.position', 'form')) === $position)>
                                    <span>{{ $label }}</span>
                                </label>
                            @endforeach
                        </div>
                        @include('guide::manage.settings.changed', ['key' => 'login_link.position'])
                    </fieldset>

                    <fieldset class="gs-group">
                        <legend>Help button</legend>
                        <label class="gs-switch">
                            <input type="checkbox" name="help_button[enabled]" value="1" @checked(old('help_button.enabled', config('guide.help_button.enabled')))>
                            <span>Show a Help button on every screen</span>
                        </label>
                        <p class="g-help">For people who can read the guide. It opens the guide and is not shown on the guide's own screens.</p>
                        @include('guide::manage.settings.changed', ['key' => 'help_button.enabled'])
                        <div class="g-field">
                            <label class="g-label" for="help-text">Button text</label>
                            <input type="text" id="help-text" name="help_button[text]" class="g-input" value="{{ $value('help_button.text') }}" maxlength="30">
                            @include('guide::manage.settings.changed', ['key' => 'help_button.text'])
                            @include('guide::manage.settings.error', ['key' => 'help_button.text'])
                        </div>
                        <div class="gs-choices" role="radiogroup" aria-label="Where the button goes">
                            @foreach (['bottom-right' => 'Bottom right', 'bottom-left' => 'Bottom left'] as $position => $label)
                                <label class="gs-choice">
                                    <input type="radio" name="help_button[position]" value="{{ $position }}" @checked(old('help_button.position', config('guide.help_button.position', 'bottom-right')) === $position)>
                                    <span>{{ $label }}</span>
                                </label>
                            @endforeach
                        </div>
                        @include('guide::manage.settings.changed', ['key' => 'help_button.position'])
                    </fieldset>

                    <div class="gs-actions">
                        <button type="submit" class="g-btn is-primary"><x-guide::icon name="check-lg" /> Save</button>
                        <button type="submit" name="reset" value="*" class="g-btn" data-gs-confirm="Put the log in link and Help button back to what config/guide.php says?">Reset to config</button>
                        <span class="gs-dirty" data-gs-dirty hidden>Not saved yet</span>
                    </div>
                </form>

                {{-- Who can use it --}}
                <form id="access" class="gs-section" method="POST" action="{{ route('guide.settings.update', 'access') }}" data-gs-section data-gs-form novalidate>
                    @csrf
                    @method('PUT')
                    <button type="submit" class="g-sr-only" tabindex="-1" aria-hidden="true">Save</button>

                    <header class="gs-section-head">
                        <h2>Who can use it</h2>
                        <p>What each role may do in the guide. These are the same permissions as on the app's Roles screen. Admins can always do everything; they are found by {{ $guideAccess->describe() }}.</p>
                    </header>

                    @if ($roles === [])
                        <p class="gs-state is-warn"><x-guide::icon name="exclamation-triangle-fill" /> There are no roles yet.</p>
                    @else
                        <div class="gs-table-wrap">
                            <table class="gs-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Role</th>
                                        <th scope="col">Read</th>
                                        <th scope="col">Add</th>
                                        <th scope="col">Change</th>
                                        <th scope="col">Delete</th>
                                        <th scope="col">Publish and hide</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($roles as $role)
                                        <tr>
                                            <th scope="row">
                                                {{ $role['name'] }}
                                                @if ($role['admin'])
                                                    <span class="g-badge is-muted">Admin</span>
                                                @endif
                                            </th>
                                            @foreach (\Cheezious\Guide\Support\Permissions::ALL as $permission)
                                                <td>
                                                    <input type="checkbox" class="gs-check-input"
                                                           @if ($role['admin']) checked disabled title="Admins can do everything"
                                                           @else name="roles[{{ $role['id'] }}][]" value="{{ $permission }}" @checked(in_array($permission, old('roles.'.$role['id'], $role['permissions']), true))
                                                           @endif
                                                           aria-label="{{ $role['name'] }}: {{ str_replace('_', ' ', $permission) }}">
                                                </td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif

                    <fieldset class="gs-group">
                        <legend>Layout for some readers</legend>
                        <p class="g-help">The guide is shown inside {{ config('guide.layout.view') }}. Readers who match a rule below see it inside another layout, for example learners inside the learner layout. The first rule that matches wins.</p>
                        <div class="gs-rules" data-gs-rules>
                            @foreach (old('rules', collect(config('guide.layout.rules', []))->map(fn ($r) => ['by' => isset($r['role']) ? 'role' : 'permission', 'value' => $r['role'] ?? $r['permission'] ?? '', 'view' => $r['view'] ?? ''])->all()) as $i => $rule)
                                @include('guide::manage.settings.rule', ['i' => $i, 'rule' => $rule])
                            @endforeach
                        </div>
                        <template data-gs-rule-template>
                            @include('guide::manage.settings.rule', ['i' => '__i__', 'rule' => ['by' => 'role', 'value' => '', 'view' => $layouts[0] ?? '']])
                        </template>
                        <datalist id="gs-role-names">
                            @foreach ($roles as $role)
                                <option value="{{ $role['name'] }}">
                            @endforeach
                        </datalist>
                        <button type="button" class="g-btn is-small" data-gs-add-rule @disabled(count($layouts) < 2) @if (count($layouts) < 2) title="The app has one layout" @endif>
                            <x-guide::icon name="plus-lg" /> Add a rule
                        </button>
                        @include('guide::manage.settings.changed', ['key' => 'layout.rules'])
                    </fieldset>

                    <div class="gs-actions">
                        <button type="submit" class="g-btn is-primary"><x-guide::icon name="check-lg" /> Save</button>
                        <span class="gs-dirty" data-gs-dirty hidden>Not saved yet</span>
                    </div>
                </form>

                {{-- Picture storage --}}
                <form id="storage" class="gs-section" method="POST" action="{{ route('guide.settings.update', 'storage') }}" data-gs-section data-gs-form data-gs-storage novalidate>
                    @csrf
                    @method('PUT')
                    <button type="submit" class="g-sr-only" tabindex="-1" aria-hidden="true">Save</button>

                    <header class="gs-section-head">
                        <h2>Picture storage</h2>
                        <p>Pictures now go to {{ $storage['now'] }}.
                            @if ($storage['counts'])
                                Saved so far:
                                {{ collect($storage['counts'])->map(fn ($n, $disk) => $n.' on '.($disk === \Cheezious\Guide\Support\Settings::CUSTOM_DISK ? 'the separate bucket' : '"'.$disk.'"'))->implode(', ') }}.
                            @endif
                            Pictures already saved stay where they are and keep showing.
                        </p>
                    </header>

                    @include('guide::manage.settings.error', ['key' => 'storage'])

                    <fieldset class="gs-group">
                        <legend>Where new pictures go</legend>
                        @php $mode = old('storage.mode', $storage['mode']); @endphp
                        <div class="gs-modes">
                            <label class="gs-mode">
                                <input type="radio" name="storage[mode]" value="app" @checked($mode === 'app') data-gs-mode>
                                <span class="gs-mode-text">
                                    <strong>The app's storage</strong>
                                    <span>{{ \Illuminate\Support\Str::ucfirst($storage['app']) }}.</span>
                                </span>
                            </label>
                            <label class="gs-mode">
                                <input type="radio" name="storage[mode]" value="disk" @checked($mode === 'disk') data-gs-mode>
                                <span class="gs-mode-text">
                                    <strong>Another disk the app has</strong>
                                    <span>One of the disks in config/filesystems.php.</span>
                                </span>
                            </label>
                            <div class="gs-mode-panel" data-gs-panel="disk">
                                <label class="g-label" for="storage-disk">Disk</label>
                                <select data-no-select2 data-select2-ignore id="storage-disk" name="storage[disk]" class="g-select">
                                    @foreach ($storage['disks'] as $disk)
                                        <option value="{{ $disk }}" @selected(old('storage.disk', config('guide.storage.disk') ?: $storage['appDisk']) === $disk)>{{ $disk }}</option>
                                    @endforeach
                                </select>
                                @include('guide::manage.settings.error', ['key' => 'storage.disk'])
                            </div>
                            <label class="gs-mode">
                                <input type="radio" name="storage[mode]" value="custom" @checked($mode === 'custom') @disabled(! $storage['s3']) data-gs-mode>
                                <span class="gs-mode-text">
                                    <strong>A separate S3 or MinIO bucket</strong>
                                    <span>
                                        @if ($storage['s3'])
                                            Only for the guide's pictures. The keys are stored encrypted and never shown again.
                                        @else
                                            Needs the package league/flysystem-aws-s3-v3 in the app.
                                        @endif
                                    </span>
                                </span>
                            </label>
                            <div class="gs-mode-panel" data-gs-panel="custom">
                                <div class="gs-grid">
                                    <div class="g-field">
                                        <label class="g-label" for="custom-endpoint">Address <span class="gs-optional">for MinIO and other S3 services</span></label>
                                        <input type="url" id="custom-endpoint" name="storage[custom][endpoint]" class="g-input" value="{{ old('storage.custom.endpoint', $storage['custom']['endpoint']) }}" placeholder="https://s3.example.com" autocomplete="off">
                                        @include('guide::manage.settings.error', ['key' => 'storage.custom.endpoint'])
                                    </div>
                                    <div class="g-field">
                                        <label class="g-label" for="custom-region">Region</label>
                                        <input type="text" id="custom-region" name="storage[custom][region]" class="g-input" value="{{ old('storage.custom.region', $storage['custom']['region']) }}" placeholder="us-east-1" autocomplete="off">
                                        @include('guide::manage.settings.error', ['key' => 'storage.custom.region'])
                                    </div>
                                    <div class="g-field">
                                        <label class="g-label" for="custom-bucket">Bucket</label>
                                        <input type="text" id="custom-bucket" name="storage[custom][bucket]" class="g-input" value="{{ old('storage.custom.bucket', $storage['custom']['bucket']) }}" autocomplete="off" spellcheck="false">
                                        @include('guide::manage.settings.error', ['key' => 'storage.custom.bucket'])
                                    </div>
                                    <div class="g-field">
                                        <label class="g-label" for="custom-key">Access key</label>
                                        <input type="password" id="custom-key" name="storage[custom][key]" class="g-input" autocomplete="new-password"
                                               placeholder="{{ $storage['custom']['has_key'] ? 'Saved. Leave empty to keep it.' : '' }}">
                                        @include('guide::manage.settings.error', ['key' => 'storage.custom.key'])
                                    </div>
                                    <div class="g-field">
                                        <label class="g-label" for="custom-secret">Secret key</label>
                                        <input type="password" id="custom-secret" name="storage[custom][secret]" class="g-input" autocomplete="new-password"
                                               placeholder="{{ $storage['custom']['has_secret'] ? 'Saved. Leave empty to keep it.' : '' }}">
                                    </div>
                                </div>
                                <label class="gs-switch">
                                    <input type="checkbox" name="storage[custom][path_style]" value="1" @checked(old('storage.custom.path_style', $storage['custom']['path_style']))>
                                    <span>Path-style addresses (needed for MinIO)</span>
                                </label>
                            </div>
                        </div>
                        <div class="gs-actions is-inline">
                            <button type="button" class="g-btn" data-gs-test-storage="{{ route('guide.settings.storage-test') }}">
                                <x-guide::icon name="hdd-network" /> Test connection
                            </button>
                            <p class="gs-result" data-gs-test-result role="status"></p>
                        </div>
                        @if ($storage['custom']['bucket'] && $storage['mode'] !== 'custom' && ($storage['counts'][\Cheezious\Guide\Support\Settings::CUSTOM_DISK] ?? 0) === 0)
                            <p class="g-help">
                                A separate bucket ({{ $storage['custom']['bucket'] }}) is still saved but not used.
                                <button type="submit" name="reset" value="storage.custom" class="gs-link">Forget it</button>
                            </p>
                        @endif
                    </fieldset>

                    <fieldset class="gs-group">
                        <legend>Picture limits</legend>
                        <div class="gs-grid">
                            <div class="g-field">
                                <label class="g-label" for="max-mb">Largest picture</label>
                                <div class="gs-unit"><input type="number" id="max-mb" name="media[max_mb]" class="g-input" min="1" max="20" value="{{ old('media.max_mb', (int) round(config('guide.media.max_kb') / 1024)) }}"><span>MB</span></div>
                                @if (\Cheezious\Guide\Services\GuideMediaService::cappedByServer())
                                    <p class="g-help">This server takes files up to {{ \Cheezious\Guide\Http\Requests\GuideMediaRequest::size(\Cheezious\Guide\Services\GuideMediaService::maxKb()) }} (PHP upload_max_filesize and post_max_size), so that is the real limit.</p>
                                @endif
                                @include('guide::manage.settings.changed', ['key' => 'media.max_kb'])
                                @include('guide::manage.settings.error', ['key' => 'media.max_mb'])
                            </div>
                            <div class="g-field">
                                <label class="g-label" for="max-side">Widest or tallest picture</label>
                                <div class="gs-unit"><input type="number" id="max-side" name="media[max_side]" class="g-input" min="500" max="10000" step="100" value="{{ old('media.max_side', config('guide.media.max_side')) }}"><span>pixels</span></div>
                                @include('guide::manage.settings.changed', ['key' => 'media.max_side'])
                                @include('guide::manage.settings.error', ['key' => 'media.max_side'])
                            </div>
                        </div>
                    </fieldset>

                    <div class="gs-actions">
                        <button type="submit" class="g-btn is-primary"><x-guide::icon name="check-lg" /> Save storage</button>
                        <span class="gs-dirty" data-gs-dirty hidden>Not saved yet</span>
                        <p class="g-help">Saving tries the storage first and stops if a test file cannot be saved.</p>
                    </div>
                </form>

                {{-- History and cleanup --}}
                <form id="history" class="gs-section" method="POST" action="{{ route('guide.settings.update', 'history') }}" data-gs-section data-gs-form novalidate>
                    @csrf
                    @method('PUT')
                    <button type="submit" class="g-sr-only" tabindex="-1" aria-hidden="true">Save</button>

                    <header class="gs-section-head">
                        <h2>History and cleanup</h2>
                        <p>Every publish keeps a copy of the page, so writers can put an older version back. Older copies beyond the limit are deleted when a page is published.</p>
                    </header>

                    <div class="gs-grid">
                        <div class="g-field">
                            <label class="g-label" for="revisions-kept">Versions kept per page</label>
                            <input type="number" id="revisions-kept" name="revisions_kept" class="g-input" min="1" max="100" value="{{ old('revisions_kept', config('guide.revisions_kept')) }}">
                            @include('guide::manage.settings.changed', ['key' => 'revisions_kept'])
                            @include('guide::manage.settings.error', ['key' => 'revisions_kept'])
                        </div>
                        <div class="g-field">
                            <label class="g-label" for="prune-days">Delete unused pictures after</label>
                            <div class="gs-unit"><input type="number" id="prune-days" name="prune_after_days" class="g-input" min="1" max="30" value="{{ old('prune_after_days', config('guide.prune_after_days', 1)) }}"><span>days</span></div>
                            <p class="g-help">A new picture may not be in a saved draft yet, so it is left alone for a while.</p>
                            @include('guide::manage.settings.changed', ['key' => 'prune_after_days'])
                            @include('guide::manage.settings.error', ['key' => 'prune_after_days'])
                        </div>
                    </div>
                    <label class="gs-switch">
                        <input type="checkbox" name="prune_media" value="1" @checked(old('prune_media', config('guide.prune_media')))>
                        <span>Delete pictures no page uses, every day</span>
                    </label>
                    <p class="g-help">Runs with the app's scheduler. A picture counts as used while a published page, a draft or a kept version shows it.</p>
                    @include('guide::manage.settings.changed', ['key' => 'prune_media'])

                    <div class="gs-actions">
                        <button type="submit" class="g-btn is-primary"><x-guide::icon name="check-lg" /> Save</button>
                        <button type="submit" form="gs-cleanup" class="g-btn" @disabled($unusedPictures === 0)>
                            <x-guide::icon name="trash" />
                            {{ $unusedPictures === 0 ? 'No unused pictures' : 'Delete '.$unusedPictures.' unused '.\Illuminate\Support\Str::plural('picture', $unusedPictures).' now' }}
                        </button>
                        <span class="gs-dirty" data-gs-dirty hidden>Not saved yet</span>
                    </div>
                </form>
                <form id="gs-cleanup" method="POST" action="{{ route('guide.settings.cleanup') }}" hidden data-gs-confirm-form="Delete the pictures no page, draft or kept version uses? This cannot be undone.">
                    @csrf
                </form>

                {{-- Public pages --}}
                <form id="public" class="gs-section" method="POST" action="{{ route('guide.settings.update', 'public') }}" data-gs-section data-gs-form novalidate>
                    @csrf
                    @method('PUT')
                    <button type="submit" class="g-sr-only" tabindex="-1" aria-hidden="true">Save</button>

                    <header class="gs-section-head">
                        <h2>Public pages</h2>
                        <p>Writers can make a page readable without logging in, for help with logging in itself. Visitors see only the parts of those pages meant for everyone.</p>
                    </header>

                    <label class="gs-switch">
                        <input type="checkbox" name="public[enabled]" value="1" @checked(old('public.enabled', config('guide.public.enabled')))>
                        <span>Allow public pages</span>
                    </label>
                    <p class="g-help">When off, every page needs a log in, including pages marked public.</p>
                    @include('guide::manage.settings.changed', ['key' => 'public.enabled'])

                    @if ($publicPages->isNotEmpty())
                        <ul class="gs-list">
                            @foreach ($publicPages as $page)
                                <li><a href="{{ route('guide.show', [$page->chapter->slug, $page->slug]) }}">{{ $page->title }}</a> <span class="g-help">in {{ $page->chapter->title }}</span></li>
                            @endforeach
                        </ul>
                    @else
                        <p class="g-help">No page is public now.</p>
                    @endif

                    <div class="gs-grid">
                        <div class="g-field">
                            <label class="g-label" for="per-minute">Pages a visitor may open per minute</label>
                            <input type="number" id="per-minute" name="public[per_minute]" class="g-input" min="10" max="5000" value="{{ old('public.per_minute', config('guide.public.per_minute')) }}">
                            <p class="g-help">Stops one visitor from overloading the app. People who are logged in have no limit.</p>
                            @include('guide::manage.settings.changed', ['key' => 'public.per_minute'])
                            @include('guide::manage.settings.error', ['key' => 'public.per_minute'])
                        </div>
                    </div>
                    <label class="gs-switch">
                        <input type="checkbox" name="public[noindex]" value="1" @checked(old('public.noindex', config('guide.public.noindex')))>
                        <span>Keep the guide out of search engines</span>
                    </label>
                    @include('guide::manage.settings.changed', ['key' => 'public.noindex'])

                    <div class="gs-actions">
                        <button type="submit" class="g-btn is-primary"><x-guide::icon name="check-lg" /> Save</button>
                        <button type="submit" name="reset" value="*" class="g-btn" data-gs-confirm="Put the public page settings back to what config/guide.php says?">Reset to config</button>
                        <span class="gs-dirty" data-gs-dirty hidden>Not saved yet</span>
                    </div>
                </form>

                {{-- "Go to" screens --}}
                <form id="screens" class="gs-section" method="POST" action="{{ route('guide.settings.update', 'screens') }}" data-gs-section data-gs-form novalidate>
                    @csrf
                    @method('PUT')
                    <button type="submit" class="g-sr-only" tabindex="-1" aria-hidden="true">Save</button>

                    <header class="gs-section-head">
                        <h2>"Go to" screens</h2>
                        <p>Screens writers can link to with a "Go to" button. Only screens that open without choosing a record are listed; the ones in the app's menu come first, with their menu names.</p>
                    </header>

                    <div class="gs-screens-bar">
                        <label class="g-sr-only" for="screens-filter">Find a screen</label>
                        <input type="search" id="screens-filter" class="g-input" placeholder="Find a screen" data-gs-filter autocomplete="off">
                        <p class="g-help" data-gs-chosen-count aria-live="polite"></p>
                    </div>

                    <div class="gs-table-wrap is-tall">
                        <table class="gs-table gs-screens">
                            <thead>
                                <tr>
                                    <th scope="col"><span class="g-sr-only">Use</span></th>
                                    <th scope="col">Name on the button</th>
                                    <th scope="col">Screen</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($screens as $route => $screen)
                                    <tr data-gs-screen="{{ \Illuminate\Support\Str::lower($route.' '.$screen['label']) }}">
                                        <td>
                                            <input type="hidden" name="screens[{{ $loop->index }}][route]" value="{{ $route }}">
                                            <input type="checkbox" class="gs-check-input" name="screens[{{ $loop->index }}][on]" value="1" @checked(old('screens.'.$loop->index.'.on', $screen['on'])) aria-label="Use {{ $route }}" data-gs-screen-on>
                                        </td>
                                        <td><input type="text" class="g-input is-small" name="screens[{{ $loop->index }}][label]" value="{{ old('screens.'.$loop->index.'.label', $screen['label']) }}" maxlength="60" aria-label="Name for {{ $route }}"></td>
                                        <td>
                                            <code>{{ $route }}</code>
                                            @if ($screen['menu'])
                                                <span class="g-badge is-muted">In the menu</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @include('guide::manage.settings.changed', ['key' => 'screens'])

                    <div class="gs-actions">
                        <button type="submit" class="g-btn is-primary"><x-guide::icon name="check-lg" /> Save screens</button>
                        <span class="gs-dirty" data-gs-dirty hidden>Not saved yet</span>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
