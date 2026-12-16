<?php

namespace Cheezious\Guide\Tests\Feature;

use Cheezious\Guide\Tests\TestCase;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * An app without a log in page (a new app before auth is added): Laravel fails while
 * sending a guest to it, so the guide answers guests itself.
 */
class NoLogInPageTest extends TestCase
{
    use RefreshDatabase;

    protected function defineRoutes($router): void
    {
        // No route named login
    }

    protected function tearDown(): void
    {
        Authenticate::redirectUsing(fn () => null);
        AuthenticationException::redirectUsing(fn () => null);
        parent::tearDown();
    }

    public function test_guests_are_told_to_log_in_instead_of_an_error(): void
    {
        $this->get(route('guide.index'))->assertForbidden()->assertSee('Log in to read the guide.');
        $this->get(route('guide.manage'))->assertForbidden()->assertSee('Log in to use the guide.');
        $this->actingAs($this->userWithPermissions(['create_guide']))->get(route('guide.manage'))->assertOk();
    }

    public function test_an_app_that_sends_guests_elsewhere_keeps_doing_so(): void
    {
        // What $middleware->redirectGuestsTo('/signin') sets up
        Authenticate::redirectUsing(fn () => '/signin');
        AuthenticationException::redirectUsing(fn () => '/signin');

        $this->get(route('guide.index'))->assertRedirect('/signin');
        $this->get(route('guide.manage'))->assertRedirect('/signin');
    }
}
