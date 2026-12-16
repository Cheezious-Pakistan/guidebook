<?php

namespace Cheezious\Guide\Tests\Feature;

use Cheezious\Guide\Support\Installed;
use Cheezious\Guide\Tests\TestCase;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * The guide never takes the app down with it: before its migrations have run
 * (a new image serving before its migrate job), with the database away, or
 * when its own code fails, the app's pages are sent as the app made them.
 */
class RobustnessTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Installed::forget();
        parent::tearDown();
    }

    public function test_the_app_works_before_the_guide_is_migrated(): void
    {
        foreach (['guide_page_revisions', 'guide_pages', 'guide_chapters', 'guide_media', 'guide_settings'] as $table) {
            Schema::drop($table);
        }
        Installed::forget();
        Route::middleware(['web', 'auth'])->get('/home', fn () => '<html><head></head><body>Home</body></html>');

        $this->get(route('login'))->assertOk()->assertSee('Log in')->assertDontSee('Read the guide');
        $this->actingAs($this->userWithPermissions(['view_guide']))->get('/home')->assertOk()->assertSee('Home')->assertDontSee('data-guide-help', false);
        $this->artisan('guide:prune-media')->expectsOutputToContain('The guide tables are not there yet')->assertSuccessful();
    }

    public function test_the_guide_appears_as_soon_as_its_tables_are_there(): void
    {
        $this->assertTrue(Installed::guide());

        Installed::forget();
        Schema::rename('guide_pages', 'guide_pages_away');
        $this->assertFalse(Installed::guide(), 'a missing table is asked again, not remembered');

        Schema::rename('guide_pages_away', 'guide_pages');
        $this->assertTrue(Installed::guide());
    }

    public function test_an_error_inside_the_guide_never_breaks_the_log_in_page(): void
    {
        // The public-page lookup fails (a broken table), the page must still come through
        if (DB::getDriverName() === 'mysql') {
            // MySQL commits the test's transaction on any schema change, so the lookup fails another way
            DB::beforeExecuting(function (string $query) {
                if (str_contains($query, 'guide_pages')) {
                    throw new RuntimeException('guide_pages is broken');
                }
            });
        } else {
            DB::statement('ALTER TABLE guide_pages RENAME TO guide_pages_broken');
            DB::statement('CREATE TABLE guide_pages (id integer)');
        }

        $this->get(route('login'))->assertOk()->assertSee('Log in')->assertDontSee('Read the guide');
        // The app's own work in the same transaction goes on (PostgreSQL aborts a transaction after a failed query)
        $this->assertGreaterThanOrEqual(0, DB::table('users')->count());

        // The menu item hides instead of taking the app's layout down
        $this->actingAs($this->userWithPermissions(['view_guide']));
        $this->assertSame('', trim(Blade::render("@guidecan('view_guide') Guide @endguidecan")));
        $this->assertGreaterThanOrEqual(0, DB::table('users')->count());
    }

    public function test_listing_the_schedule_does_not_read_the_database(): void
    {
        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });

        $events = collect(app(Schedule::class)->events())->map->command;

        $this->assertTrue($events->contains(fn ($command) => str_contains((string) $command, 'guide:prune-media --scheduled')));
        $this->assertSame(0, $queries);
    }

    public function test_scheduled_cleanup_follows_the_setting_and_manual_cleanup_always_runs(): void
    {
        config(['guide.prune_media' => false]);

        $this->artisan('guide:prune-media', ['--scheduled' => true])->doesntExpectOutputToContain('deleted')->assertSuccessful();
        $this->artisan('guide:prune-media')->expectsOutputToContain('0 unused guide picture(s) deleted.')->assertSuccessful();
    }
}
