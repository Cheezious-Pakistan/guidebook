<?php

namespace Cheezious\Guide;

use Cheezious\Guide\Console\DoctorCommand;
use Cheezious\Guide\Console\InstallCommand;
use Cheezious\Guide\Console\PruneGuideMedia;
use Cheezious\Guide\Http\Middleware\AddGuideHelpButton;
use Cheezious\Guide\Http\Middleware\AddGuideLinkToLogin;
use Cheezious\Guide\Install\AppScan;
use Cheezious\Guide\Support\Access;
use Cheezious\Guide\Support\ActivityLog;
use Cheezious\Guide\Support\Layout;
use Cheezious\Guide\Support\PermissionGuard;
use Cheezious\Guide\Support\Permissions;
use Cheezious\Guide\Support\Settings;
use Cheezious\Guide\Support\Theme;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Foundation\CachesConfiguration;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class GuideServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/guide.php', 'guide');

        // An app's published config/guide.php may predate newer options inside a group
        // (login_link.position...); fill those in, keeping the app's own values and lists.
        if (! ($this->app instanceof CachesConfiguration && $this->app->configurationIsCached())) {
            $config = $this->app->make('config');
            $config->set('guide', self::withDefaults(require __DIR__.'/../config/guide.php', (array) $config->get('guide', [])));
        }

        foreach ([Access::class, Permissions::class, ActivityLog::class, Layout::class, Theme::class, PermissionGuard::class] as $class) {
            $this->app->singleton($class);
        }

        // Fresh for every request and queued job, so saved settings are never stale
        $this->app->scoped(Settings::class);

        $this->app->bind(AppScan::class, fn ($app) => new AppScan($app->basePath()));
    }

    /** $app with every missing key of $defaults added; lists count as one value. */
    public static function withDefaults(array $defaults, array $app): array
    {
        foreach ($defaults as $key => $value) {
            if (! array_key_exists($key, $app)) {
                $app[$key] = $value;
            } elseif (is_array($value) && is_array($app[$key]) && $value !== [] && ! array_is_list($value) && ! array_is_list($app[$key])) {
                $app[$key] = self::withDefaults($value, $app[$key]);
            }
        }

        return $app;
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'guide');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');

        $this->publishes([__DIR__.'/../config/guide.php' => config_path('guide.php')], 'guide-config');

        // @guidecan('update_guide', ...): admins always pass, like everywhere in the guide
        Blade::if('guidecan', fn (string ...$permissions) => $this->app->make(Access::class)->allows(auth()->user(), ...$permissions));

        // Every guide view knows its layout and who is reading
        View::composer('guide::*', function ($view) {
            $view->with('guideLayout', $this->app->make(Layout::class)->for(auth()->user()));
            $view->with('guideAccess', $this->app->make(Access::class));
        });

        RateLimiter::for('guide', function (Request $request) {
            $this->app->make(Settings::class)->apply();

            return $request->user()
                ? Limit::none()
                : Limit::perMinute((int) config('guide.public.per_minute', 240))->by($request->ip());
        });

        $kernel = $this->app->make(Kernel::class);
        $kernel->appendMiddlewareToGroup('web', AddGuideLinkToLogin::class);
        $kernel->appendMiddlewareToGroup('web', AddGuideHelpButton::class);

        if ($this->app->runningInConsole()) {
            $this->commands([InstallCommand::class, DoctorCommand::class, PruneGuideMedia::class]);

            // Guide permissions survive seeders that delete what they do not list
            Event::listen(CommandStarting::class, [PermissionGuard::class, 'starting']);
            Event::listen(CommandFinished::class, [PermissionGuard::class, 'finished']);

            $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
                $this->app->make(Settings::class)->apply();

                if (config('guide.prune_media', true)) {
                    $schedule->command('guide:prune-media')->daily();
                }
            });
        }
    }
}
