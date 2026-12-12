<?php

use Enes\TranslatedRoutes\Facades\TranslatedRoutes;
use Enes\TranslatedRoutes\TranslatedRoutesServiceProvider;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;

it('keeps a missing-route resolver another package set before it (Folio)', function () {
    URL::resolveMissingNamedRoutesUsing(fn (string $name) => $name === 'folio-page' ? 'http://localhost/folio' : null);
    app()->register(TranslatedRoutesServiceProvider::class, force: true);
    Route::get('about', fn () => 'ok')->name('about')->translate();

    expect(route('folio-page'))->toBe('http://localhost/folio')
        ->and(route('about', absolute: false))->toBe('/about-us');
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
