<?php

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\ServiceProvider;

beforeEach(function () {
    if (! class_exists(Inertia::class)) {
        $this->markTestSkipped('inertiajs/inertia-laravel is not installed.');
    }

    Route::middleware('share-inertia-locale')->group(function () {
        Route::get('about', fn () => Inertia::render('About'))->translate();
    });
});

function inertiaGet(string $uri, array $headers = [])
{
    return test()->get($uri, ['X-Inertia' => 'true', ...$headers]);
}

it('shares the current locale and the page in every locale', function () {
    inertiaGet('/tr/hakkimizda')
        ->assertJsonPath('props.locale', [
            'current' => 'tr',
            'alternates' => ['en' => 'http://localhost/about-us', 'tr' => 'http://localhost/tr/hakkimizda'],
        ])
        ->assertJsonPath('props.locales.default', 'en')
        ->assertJsonPath('props.locales.supported.1', ['code' => 'tr', 'name' => 'Turkish', 'native' => 'Türkçe']);
});

it('sends the locale list once, not on every navigation', function () {
    inertiaGet('/tr/hakkimizda', ['X-Inertia-Except-Once-Props' => 'locales'])
        ->assertJsonPath('props.locale.current', 'tr')
        ->assertJsonMissingPath('props.locales');
});

it('skips the locale data on partial reloads that do not ask for it', function () {
    inertiaGet('/tr/hakkimizda', ['X-Inertia-Partial-Component' => 'About', 'X-Inertia-Partial-Data' => 'other'])
        ->assertJsonMissingPath('props.locale');
});

it('does not put the Inertia component in the alternate URLs', function () {
    app()->register(ServiceProvider::class); // registers the Route::inertia() macro

    Route::middleware('share-inertia-locale')->group(function () {
        Route::inertia('settings', 'Settings')->name('settings')->translate();
    });

    inertiaGet('/tr/ayarlar')->assertJsonPath('props.locale.alternates', [
        'en' => 'http://localhost/settings',
        'tr' => 'http://localhost/tr/ayarlar',
    ]);
});
