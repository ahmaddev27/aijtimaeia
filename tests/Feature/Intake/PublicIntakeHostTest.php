<?php

use App\Http\Routing\IntakeRoutes;
use App\Services\SettingsService;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Router;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Tests\Support\FakeViteManifest;
use Tests\Support\PublicIntakeKit as Kit;

uses(RefreshDatabase::class);

const PUBLIC_INTAKE_PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

beforeEach(function () {
    FakeViteManifest::install();
    ['governorate' => $this->governorate, 'person' => $this->person, 'ticket' => $this->ticket] = Kit::make();
});

afterEach(fn () => FakeViteManifest::remove());

describe('host separation', function () {
    it('serves no internal route on the public host', function (string $path) {
        $this->get(Kit::url($path))->assertNotFound();
    })->with(['login', 'dashboard', 'persons', 'admin/users', 'case-studies']);

    it('serves no internal route on the public host for a post either', function () {
        $this->post(Kit::url('login'), ['username' => 'x', 'password' => 'y'])->assertNotFound();
    });

    it('serves no public route on the main host', function (string $path) {
        $this->get(Kit::MAIN_HOST.'/'.$path)->assertNotFound();
    })->with(['verify', 'request', 'done', 'letterhead']);

    it('does not answer the public start page on the main host root', function () {
        $this->get(Kit::MAIN_HOST.'/')->assertDontSee('intake/start', false);
    });

    it('answers the public start page on the public host', function () {
        $this->get(Kit::url('/'))->assertOk()->assertInertia(fn ($page) => $page->component('intake/start'));
    });

    it('registers nothing while the domain is empty', function (?string $domain) {
        $router = new Router(app(Dispatcher::class), app());

        expect(IntakeRoutes::register($router, $domain))->toBeFalse()->and($router->getRoutes()->count())->toBe(0);
    })->with([[null], [''], ['   ']]);

    it('registers the six routes on the named host only', function () {
        $router = new Router(app(Dispatcher::class), app());

        expect(IntakeRoutes::register($router, 'intake.test'))->toBeTrue()
            ->and($router->getRoutes()->count())->toBe(6)
            ->and(collect($router->getRoutes()->getRoutes())->map->getDomain()->unique()->all())->toBe(['intake.test']);
    });

    it('takes none of the internal middleware', function () {
        $route = Route::getRoutes()->getByName('intake.public.start');

        expect($route->gatherMiddleware())->toContain('intake')->not->toContain('auth')->not->toContain('web');
        expect(collect($route->gatherMiddleware())->filter(fn ($m) => is_string($m) && str_starts_with($m, 'permission')))->toBeEmpty();
    });
});

describe('what the pages share', function () {
    it('shares nothing internal on any page', function (string $path, array $session) {
        $response = $this->withSession($session)->get(Kit::url($path))->assertOk();
        $page = $response->viewData('page');

        expect(array_diff(array_keys($page['props']), ['errors', 'letterhead_url', 'verify_url', 'submit_url', 'options']))->toBeEmpty()
            ->and($page['version'])->toBeNull()
            ->and(json_encode($page))->not->toContain('permissions')->not->toContain('sidebar')->not->toContain('auth');
    })->with([
        'start' => ['/', []],
        'done' => ['done', ['intake.done' => true]],
    ]);

    it('shares nothing internal on the form after a check', function () {
        $page = $this->withSession(Kit::verified($this->ticket, $this->person))->get(Kit::url('request'))->assertOk()->viewData('page');

        expect(array_diff(array_keys($page['props']), ['errors', 'letterhead_url', 'submit_url', 'options']))->toBeEmpty()
            ->and($page['version'])->toBeNull()
            ->and(json_encode($page['props']))->not->toContain($this->person->full_name)->not->toContain($this->person->national_id);
    });

    it('opens the form empty: the page holds no field values of the registry', function () {
        $props = $this->withSession(Kit::verified($this->ticket, $this->person))->get(Kit::url('request'))->viewData('page')['props'];

        expect($props)->not->toHaveKeys(['person', 'values', 'defaults']);
    });

    it('sends a visitor without a check from the form back to the start and from the thank-you page too', function () {
        $this->get(Kit::url('request'))->assertRedirect(Kit::url('/'));
        $this->get(Kit::url('done'))->assertRedirect(Kit::url('/'));
    });

    it('names no application in the page source and offers no manifest', function () {
        $html = $this->get(Kit::url('/'))->getContent();

        expect($html)->toContain('noindex')->not->toContain('manifest')->not->toContain(config('app.name'));
    });
});

describe('headers', function () {
    it('sends no-store, the CSP and the hardening headers on every public page', function (string $path, array $session) {
        $response = $this->withSession($session)->get(Kit::url($path));

        expect($response->headers->get('Cache-Control'))->toContain('no-store')
            ->and($response->headers->get('Content-Security-Policy'))->toContain("default-src 'self'")->toContain('nonce-')
            ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
            ->and($response->headers->get('X-Frame-Options'))->toBe('DENY');
    })->with([
        'start' => ['/', []],
        'done' => ['done', ['intake.done' => true]],
    ]);

    it('sends the same headers on the form after a check', function () {
        $response = $this->withSession(Kit::verified($this->ticket, $this->person))->get(Kit::url('request'))->assertOk();

        expect($response->headers->get('Cache-Control'))->toContain('no-store')
            ->and($response->headers->get('Content-Security-Policy'))->toContain('nonce-');
    });

    it('sends no-store on a redirect and on a refused check too', function () {
        $this->get(Kit::url('request'))->assertHeader('Cache-Control')->assertRedirect();
        expect($this->post(Kit::url('verify'), ['code' => '1', 'national_id' => '1'])->headers->get('Cache-Control'))->toContain('no-store');
    });
});

describe('the letterhead', function () {
    it('is hidden while none is set', function () {
        $this->get(Kit::url('letterhead'))->assertNotFound();
        $this->get(Kit::url('/'))->assertInertia(fn ($page) => $page->where('letterhead_url', null));
    });

    it('is served from the settings when set, as an image that is never cached', function () {
        app(SettingsService::class)->setHeaderImage(PUBLIC_INTAKE_PNG, null);

        $response = $this->get(Kit::url('letterhead'))->assertOk();

        expect($response->headers->get('Content-Type'))->toContain('image/png')
            ->and($response->headers->get('Cache-Control'))->toContain('no-store')
            ->and($response->getContent())->toBe(base64_decode(substr(PUBLIC_INTAKE_PNG, strlen('data:image/png;base64,'))));
        $this->get(Kit::url('/'))->assertInertia(fn ($page) => $page->where('letterhead_url', '/letterhead'));
    });

    it('serves nothing when the stored value is not an image', function () {
        app(SettingsService::class)->setHeaderImage('data:text/html;base64,PGI+eDwvYj4=', null);

        $this->get(Kit::url('letterhead'))->assertNotFound();
    });
});

describe('CSRF', function () {
    it('has the forgery check in the public middleware group', function () {
        expect(Route::getMiddlewareGroups()['intake'])->toContain(PreventRequestForgery::class);
    });

    it('sends an expired page back to the public start, not to the internal login', function () {
        Route::domain('intake.test')->middleware('intake')->name('intake.public.probe')
            ->post('/_csrf-probe', fn () => throw new TokenMismatchException);

        $this->post(Kit::url('_csrf-probe'))
            ->assertRedirect(Kit::url('/'))
            ->assertSessionHasErrors(['verification' => __('intake_public.errors.session_expired')]);
    });
});
