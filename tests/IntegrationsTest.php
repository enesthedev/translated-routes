<?php

use Enes\TranslatedRoutes\Facades\TranslatedRoutes;
use Enes\TranslatedRoutes\TranslatedRoutesServiceProvider;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Exception\RouteNotFoundException;

it('keeps a missing-route resolver another package set before it (Folio)', function () {
    URL::resolveMissingNamedRoutesUsing(fn (string $name) => $name === 'folio-page' ? 'http://localhost/folio' : null);
    app()->register(TranslatedRoutesServiceProvider::class, force: true);
    Route::get('about', fn () => 'ok')->name('about')->translate();

    expect(route('folio-page'))->toBe('http://localhost/folio')
        ->and(route('about', absolute: false))->toBe('/about-us');
});

it('keeps every missing-route resolver when another package sets one after it', function (string $uri, int $status) {
    URL::resolveMissingNamedRoutesUsing(fn (string $name) => $name === 'folio-page' ? 'http://localhost/folio' : null);
    app()->register(TranslatedRoutesServiceProvider::class, force: true);
    URL::resolveMissingNamedRoutesUsing(fn (string $name) => $name === 'late-page' ? 'http://localhost/late' : null);

    $urls = fn () => [route('about', absolute: false), route('folio-page'), route('late-page'), Route::has('nope')];
    Route::get('about', $urls)->name('about')->translate();
    Route::get('plain', $urls);
    app(ExceptionHandler::class)->renderable(fn (NotFoundHttpException $e) => response()->json($urls(), 404));

    $about = $uri === '/tr/hakkimizda' ? '/tr/hakkimizda' : '/about-us';

    foreach (range(1, 2) as $request) {
        $this->get($uri)->assertStatus($status)
            ->assertExactJson([$about, 'http://localhost/folio', 'http://localhost/late', false]);
    }

    expect(fn () => route('nope'))->toThrow(RouteNotFoundException::class);
})->with([['/tr/hakkimizda', 200], ['/plain', 200], ['/missing', 404]]);

it('keeps localized names in commands when another package sets a resolver after it', function () {
    Route::get('about', fn () => 'ok')->name('about')->translate();
    URL::resolveMissingNamedRoutesUsing(fn (string $name) => $name === 'late-page' ? 'http://localhost/late' : null);

    event(new CommandStarting('queue:work', new ArrayInput([]), new NullOutput));

    expect(route('about', absolute: false))->toBe('/about-us')
        ->and(route('late-page'))->toBe('http://localhost/late');

    // A second event must not wrap our own resolver again.
    $current = Closure::bind(fn () => static::previousResolver(app('url')), null, TranslatedRoutesServiceProvider::class);
    $resolver = $current();
    event(new CommandStarting('queue:work', new ArrayInput([]), new NullOutput));

    expect($current())->toBe($resolver);
});

it('still boots and resolves localized names when Laravel no longer has the resolver property', function () {
    $previous = Closure::bind(fn (object $url) => static::previousResolver($url), null, TranslatedRoutesServiceProvider::class);

    expect($previous(new stdClass))->toBeNull()
        ->and($previous(app('url')))->toBeCallable();
});

it('gives the page URLs, not the update route, on a Livewire update request', function () {
    Route::get('about', fn () => 'ok')->translate();
    Route::post('livewire-test/update', fn () => TranslatedRoutes::alternates(absolute: false));

    $snapshot = json_encode(['memo' => ['path' => 'tr/hakkimizda', 'method' => 'GET']]);

    $this->postJson('/livewire-test/update', ['components' => [['snapshot' => $snapshot]]], ['X-Livewire' => 'true'])
        ->assertExactJson(['en' => '/about-us', 'tr' => '/tr/hakkimizda']);
})->skip(! class_exists(Livewire\Livewire::class), 'livewire/livewire is not installed.');
