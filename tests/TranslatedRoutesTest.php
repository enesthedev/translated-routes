<?php

use Enes\TranslatedRoutes\Facades\TranslatedRoutes;
use Enes\TranslatedRoutes\Sitemap;
use Illuminate\Routing\CompiledRouteCollection;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Symfony\Component\Routing\Exception\RouteNotFoundException;

describe('translate()', function () {
    beforeEach(fn () => App::setLocale('tr'));

    it('returns the exact translation for the current locale', function () {
        expect(TranslatedRoutes::translate('about'))->toBe('hakkimizda')
            ->and(TranslatedRoutes::translate('settings'))->toBe('ayarlar');
    });

    it('accepts an explicit locale', function () {
        expect(TranslatedRoutes::translate('about', 'en'))->toBe('about-us');
    });

    it('returns the key when there is no translation', function () {
        expect(TranslatedRoutes::translate('missing'))->toBe('missing')
            ->and(TranslatedRoutes::has('missing'))->toBeFalse()
            ->and(TranslatedRoutes::has('about'))->toBeTrue();
    });

    it('reads previous URIs from a list value', function () {
        expect(TranslatedRoutes::previous('about'))->toBe(['hakkinda'])
            ->and(TranslatedRoutes::previous('settings'))->toBe([]);
    });

    it('replaces wildcards segment by segment', function () {
        expect(TranslatedRoutes::translate('docs/install'))->toBe('belgeler/install')
            ->and(TranslatedRoutes::translate('user/{id}/profile'))->toBe('kullanici/{id}/profil');
    });

    it('matches a wildcard against exactly one segment', function () {
        expect(TranslatedRoutes::translate('docs/a/b'))->toBe('docs/a/b')
            ->and(TranslatedRoutes::translate('user/a/b/profile'))->toBe('user/a/b/profile')
            ->and(TranslatedRoutes::translate('docs/'))->toBe('docs/');
    });

    it('treats regex characters in keys literally', function () {
        expect(TranslatedRoutes::translate('v1.0/x'))->toBe('surum/x')
            ->and(TranslatedRoutes::translate('v1x0/x'))->toBe('v1x0/x');
    });

    it('does not interpret $0 or backslashes in the matched segment', function () {
        expect(TranslatedRoutes::translate('docs/$0x'))->toBe('belgeler/$0x')
            ->and(TranslatedRoutes::translate('docs/\\1'))->toBe('belgeler/\\1');
    });

    it('reads a single lang/routes.php file for all locales', function () {
        app()->useLangPath(__DIR__.'/fixtures/single');
        TranslatedRoutes::flush();

        expect(TranslatedRoutes::translate('about'))->toBe('hakkimizda')
            ->and(TranslatedRoutes::all())->toBe([
                'en' => ['about' => 'about-us'],
                'tr' => ['about' => 'hakkimizda'],
            ]);
    });
});

describe('->translate()', function () {
    it('registers the route once per locale, with the default locale unprefixed', function () {
        Route::get('about', fn () => app()->getLocale())->name('about')->translate();

        $this->get('/about-us')->assertOk()->assertSee('en');
        $this->get('/tr/hakkimizda')->assertOk()->assertSee('tr');
        $this->get('/about')->assertNotFound();
        $this->get('/en/about-us')->assertNotFound();

        expect(Route::has('about.en'))->toBeTrue()
            ->and(Route::has('about.tr'))->toBeTrue()
            ->and(Route::has('about'))->toBeFalse();
    });

    it('lets route() resolve the base name in the current locale', function () {
        Route::get('about', fn () => route('about', absolute: false))->name('about')->translate();

        expect(route('about', absolute: false))->toBe('/about-us');
        $this->get('/tr/hakkimizda')->assertSee('/tr/hakkimizda');
    });

    it('localizes the home page', function () {
        Route::get('/', fn () => app()->getLocale())->translate();

        $this->get('/')->assertSee('en');
        $this->get('/tr')->assertSee('tr');
    });

    it('prefixes every locale when hide_default_locale is off', function () {
        config()->set('translated-routes.hide_default_locale', false);
        Route::get('about', fn () => 'ok')->translate();

        $this->get('/en/about-us')->assertOk();
        $this->get('/about-us')->assertNotFound();
    });

    it('drops the prefix of whichever locale is the default', function () {
        config()->set('translated-routes.default_locale', 'tr');
        app()->instance(Enes\TranslatedRoutes\TranslatedRoutes::class, new Enes\TranslatedRoutes\TranslatedRoutes);
        TranslatedRoutes::clearResolvedInstances();
        Route::get('about', fn () => App::getLocale())->translate();

        $this->get('/hakkimizda')->assertContent('tr');
        $this->get('/en/about-us')->assertContent('en');
        $this->get('/tr/hakkimizda')->assertNotFound();
        $this->get('/about-us')->assertNotFound();
    });

    it('keeps group prefixes out of the key', function () {
        Route::prefix('admin')->group(function () {
            Route::get('settings', fn () => 'admin')->translate();
        });

        $this->get('/admin/settings')->assertOk();
        $this->get('/tr/admin/ayarlar')->assertOk()->assertSee('admin');
    });

    it('serves an untranslated key under each locale prefix', function () {
        Route::get('untouched', fn () => app()->getLocale())->translate();

        $this->get('/untouched')->assertSee('en');
        $this->get('/tr/untouched')->assertSee('tr');
    });

    it('keeps a translated route when a route with its original URI is added later', function () {
        Route::get('about', fn () => 'translated')->translate();
        Route::get('about', fn () => 'original');

        $this->get('/about-us')->assertSee('translated');
        $this->get('/about')->assertSee('original');
    });

    it('waits for boot to end, so ->name() may come after ->translate()', function () {
        TranslatedRoutes::defer();
        Route::get('about', fn () => 'ok')->translate()->name('about');
        TranslatedRoutes::expandPending();

        expect(Route::has('about.tr'))->toBeTrue();
        $this->get('/tr/hakkimizda')->assertOk();
    });

    it('skips a deferred route that a later route replaced', function () {
        TranslatedRoutes::defer();
        Route::get('settings', fn () => 'old')->translate();
        Route::get('settings', fn () => 'new');
        TranslatedRoutes::expandPending();

        $this->get('/settings')->assertSee('new');
        $this->get('/tr/ayarlar')->assertNotFound();
    });
});

describe('Route::translateGroup()', function () {
    it('localizes every route of the group and applies its attributes', function () {
        Route::translateGroup(['prefix' => 'app', 'as' => 'app.'], function () {
            Route::get('settings', fn () => 'settings')->name('settings');
        });

        $this->get('/app/settings')->assertOk();
        $this->get('/tr/app/ayarlar')->assertOk();
        expect(route('app.settings.tr', absolute: false))->toBe('/tr/app/ayarlar');
    });

    it('also localizes a route that re-registers an existing method and URI', function () {
        Route::get('settings', fn () => 'old');

        Route::translateGroup([], function () {
            Route::get('settings', fn () => 'new');
        });

        $this->get('/tr/ayarlar')->assertOk()->assertSee('new');
    });

    it('translates a route only once when ->translate() is used inside the group', function () {
        Route::translateGroup([], function () {
            Route::get('chain-a', fn () => 'once')->translate();
        });

        $this->get('/tr/chain-b')->assertOk();
        $this->get('/tr/chain-c')->assertNotFound();
    });

    it('localizes nested groups and leaves routes outside the group alone', function () {
        Route::get('about', fn () => 'plain');

        Route::translateGroup(['prefix' => 'app'], function () {
            Route::translateGroup([], function () {
                Route::get('settings', fn () => 'nested')->name('settings');
            });
        });

        $this->get('/tr/app/ayarlar')->assertOk()->assertSee('nested');
        $this->get('/about')->assertOk()->assertSee('plain');
        $this->get('/tr/hakkimizda')->assertNotFound();
        expect(Route::getRoutes()->getByName('settings.tr')?->getAction())->not->toHaveKey('translation_pending');
    });

    it('keeps declaration order, so a later catch-all does not swallow translated routes', function () {
        TranslatedRoutes::defer();
        Route::get('about', fn () => 'about')->translate();
        Route::get('{page}', fn (string $page) => "page {$page}");
        TranslatedRoutes::expandPending();

        $this->get('/about-us')->assertOk()->assertContent('about');
        $this->get('/tr/hakkimizda')->assertOk()->assertContent('about');
        $this->get('/other')->assertContent('page other');
    });
});

describe('unprefixed default locale', function () {
    it('does not let a route starting with a parameter match another locale prefix', function () {
        Route::get('{category}/{slug}', fn () => 'post '.App::getLocale())->translate();
        Route::get('about', fn () => 'about '.App::getLocale())->translate();

        $this->get('/tr/hakkimizda')->assertContent('about tr');
        $this->get('/news/hello')->assertContent('post en');
        $this->get('/tr/news/hello')->assertContent('post tr');
    });

    it('serves a translated fallback in the locale of the URL', function () {
        Route::fallback(fn () => response('missing '.App::getLocale(), 404))->translate();

        $this->get('/tr/nope/x')->assertNotFound()->assertContent('missing tr');
        $this->get('/nope/x')->assertNotFound()->assertContent('missing en');
    });
});

describe('previous URIs', function () {
    it('redirects a previous URI to the current one with 301', function () {
        Route::get('about', fn () => 'ok')->translate();

        $this->get('/tr/hakkinda')->assertStatus(301)->assertRedirect('http://localhost/tr/hakkimizda');
    });

    it('keeps parameters and the query string', function () {
        Route::get('blog/{slug}', fn (string $slug) => $slug)->translate();

        $this->get('/tr/yazilar/hello?page=2')->assertRedirect('http://localhost/tr/gunluk/hello?page=2');
    });
});

describe('URLs in other locales', function () {
    it('builds a named route URL in any locale', function () {
        Route::get('about', fn () => 'ok')->name('about')->translate();

        expect(localized_route('about', [], 'en', false))->toBe('/about-us')
            ->and(localized_route('about', [], 'tr', false))->toBe('/tr/hakkimizda');
    });

    it('fills parameters', function () {
        Route::get('blog/{slug}', fn () => 'ok')->name('blog')->translate();

        expect(localized_route('blog', ['slug' => 'hello'], 'tr', false))->toBe('/tr/gunluk/hello');
    });

    it('falls back to the normal URL for routes that are not translated', function () {
        Route::get('plain', fn () => 'ok')->name('plain');
        Route::getRoutes()->refreshNameLookups(); // what RouteServiceProvider does after boot

        expect(localized_route('plain', [], 'tr', false))->toBe('/plain');
    });

    it('throws for an unknown route name', function () {
        localized_route('nope');
    })->throws(RouteNotFoundException::class);

    it('lists the alternates of the current page, named or not', function () {
        Route::get('blog/{slug}', fn () => TranslatedRoutes::alternates())->translate();

        $this->get('/tr/gunluk/hello')->assertExactJson([
            'en' => 'http://localhost/blog/hello',
            'tr' => 'http://localhost/tr/gunluk/hello',
        ]);
    });

    it('renders hreflang tags with x-default through @hreflang', function () {
        Route::get('about', fn () => Blade::render('@hreflang'))->translate();

        $this->get('/tr/hakkimizda')
            ->assertSee('<link rel="alternate" hreflang="en" href="http://localhost/about-us">', false)
            ->assertSee('<link rel="alternate" hreflang="tr" href="http://localhost/tr/hakkimizda">', false)
            ->assertSee('<link rel="alternate" hreflang="x-default" href="http://localhost/about-us">', false);
    });

    it('renders nothing for a page that is not translated', function () {
        Route::get('plain', fn () => '['.Blade::render('@hreflang').']');

        $this->get('/plain')->assertSee('[]', false);
    });

    it('still works after the routes are compiled for route:cache', function () {
        Route::get('{category}/{slug}', fn () => 'post '.app()->getLocale())->translate();
        Route::get('about', fn () => app()->getLocale())->name('about')->translate();

        $router = app('router');
        $router->setCompiledRoutes($router->getRoutes()->compile());

        expect($router->getRoutes())->toBeInstanceOf(CompiledRouteCollection::class)
            ->and(localized_route('about', [], 'tr', false))->toBe('/tr/hakkimizda');
        $this->get('/tr/hakkimizda')->assertSee('tr');
        $this->get('/tr/hakkinda')->assertRedirect('http://localhost/tr/hakkimizda');
        $this->get('/news/hello')->assertContent('post en');
    });
});

describe('non_localized_url()', function () {
    it('removes a leading locale segment only', function (string $url, string $expected) {
        expect(non_localized_url($url))->toBe($expected);
    })->with([
        ['/tr', '/'],
        ['/tr/about', '/about'],
        ['/en/about/', '/about/'],
        ['/tr?x=1', '/?x=1'],
        ['tr/about', 'about'],
        ['https://example.com/tr/about', 'https://example.com/about'],
        ['/blog/tr/post', '/blog/tr/post'],
        ['/products/en', '/products/en'],
        ['/track', '/track'],
        ['/', '/'],
    ]);
});

it('describes the locales, with the alternates of the current page', function () {
    Route::get('about', fn () => TranslatedRoutes::getLocaleData())->translate();

    $this->get('/tr/hakkimizda')->assertExactJson([
        'current' => 'tr',
        'default' => 'en',
        'supported' => [
            'en' => ['code' => 'en', 'name' => 'English', 'native' => 'English', 'active' => false],
            'tr' => ['code' => 'tr', 'name' => 'Turkish', 'native' => 'Türkçe', 'active' => true],
        ],
        'alternates' => [
            'en' => 'http://localhost/about-us',
            'tr' => 'http://localhost/tr/hakkimizda',
        ],
    ]);
});

it('keeps route defaults that are not URI parameters out of alternates, hreflang, redirects and the sitemap', function () {
    // Route::inertia() and Route::view() store their component or view as route defaults.
    Route::get('about', fn () => TranslatedRoutes::alternates(absolute: false))
        ->defaults('component', 'Welcome')->name('about')->translate();
    Route::get('blog/{slug}', fn () => (string) TranslatedRoutes::hreflang())
        ->defaults('component', 'Post')->name('blog.show')->translate();

    $this->get('/tr/hakkimizda')->assertExactJson(['en' => '/about-us', 'tr' => '/tr/hakkimizda']);
    expect($this->get('/tr/gunluk/hello')->getContent())
        ->toContain('href="http://localhost/blog/hello"')
        ->not->toContain('component');
    $this->get('/tr/yazilar/hello?page=2')->assertRedirect('http://localhost/tr/gunluk/hello?page=2');
    expect(Sitemap::make()->addTranslatedRoutes()->add('blog.show', ['slug' => 'hello'])->toXml())
        ->not->toContain('component');
});
