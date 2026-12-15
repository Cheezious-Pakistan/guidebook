<?php

namespace Cheezious\Guide;

use Cheezious\Guide\Console\PruneGuideMedia;
use Cheezious\Guide\Http\Middleware\AddGuideLinkToLogin;
use Cheezious\Guide\Support\Access;
use Cheezious\Guide\Support\ActivityLog;
use Cheezious\Guide\Support\Layout;
use Cheezious\Guide\Support\Permissions;
use Cheezious\Guide\Support\Settings;
use Cheezious\Guide\Support\Theme;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class GuideServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/guide.php', 'guide');

        foreach ([Access::class, Permissions::class, ActivityLog::class, Layout::class, Settings::class, Theme::class] as $class) {
            $this->app->singleton($class);
        }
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

        RateLimiter::for('guide', fn (Request $request) => $request->user()
            ? Limit::none()
            : Limit::perMinute((int) config('guide.public.per_minute', 240))->by($request->ip()));

        $this->app->make(Kernel::class)->appendMiddlewareToGroup('web', AddGuideLinkToLogin::class);

        if ($this->app->runningInConsole()) {
            $this->commands([PruneGuideMedia::class]);

            $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
                if (config('guide.prune_media', true)) {
                    $schedule->command('guide:prune-media')->daily();
                }
            });
        }
    }
}
