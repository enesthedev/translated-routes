<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;

function scratchDir(): string
{
    $dir = sys_get_temp_dir().'/translated-routes-'.uniqid();
    File::ensureDirectoryExists($dir);

    return $dir;
}

describe('translated-routes:list', function () {
    it('lists the localized routes', function () {
        Route::get('about', fn () => 'ok')->name('about')->translate();
        Route::get('plain', fn () => 'ok');

        $this->artisan('translated-routes:list')
            ->expectsTable(
                ['Method', 'Locale', 'Key', 'URI', 'Name'],
                [
                    ['GET|HEAD', 'en', 'about', 'about-us', 'about.en'],
                    ['GET|HEAD', 'tr', 'about', 'tr/hakkimizda', 'about.tr'],
                ],
            )
            ->assertSuccessful();
    });

    it('filters by locale', function () {
        Route::get('about', fn () => 'ok')->name('about')->translate();

        $this->artisan('translated-routes:list', ['--locale' => 'tr'])
            ->expectsTable(
                ['Method', 'Locale', 'Key', 'URI', 'Name'],
                [['GET|HEAD', 'tr', 'about', 'tr/hakkimizda', 'about.tr']],
            )
            ->assertSuccessful();
    });
});

describe('translated-routes:validate', function () {
    it('reports keys missing in a locale and untranslated routes', function () {
        Route::get('contact', fn () => 'ok')->translate();

        $this->artisan('translated-routes:validate')
            ->expectsOutputToContain("[en] missing key 'settings'.")
            ->expectsOutputToContain("[tr] route 'contact' has no translation.")
            ->assertFailed();
    });

    it('reports two keys that translate to the same URI, and skips the home page', function () {
        $dir = scratchDir();
        File::put("{$dir}/routes.php", "<?php return ['en' => ['contact' => 'contact', 'settings' => 'settings'], 'tr' => ['contact' => 'iletisim', 'settings' => 'iletisim']];");
        app()->useLangPath($dir);
        Route::get('/', fn () => 'home')->translate();
        Route::get('contact', fn () => 'ok')->translate();
        Route::get('settings', fn () => 'ok')->translate();

        $this->artisan('translated-routes:validate')
            ->expectsOutputToContain("[tr] 'contact' and 'settings' translate to the same URI 'iletisim'.")
            ->doesntExpectOutputToContain("route '/' has no translation")
            ->assertFailed();
    });

    it('passes when every locale has every key', function () {
        app()->useLangPath(__DIR__.'/fixtures/single');
        Route::get('about', fn () => 'ok')->translate();

        $this->artisan('translated-routes:validate')
            ->expectsOutputToContain('Route translations are valid.')
            ->assertSuccessful();
    });
});

describe('translated-routes:export', function () {
    it('exports JSON for the supported locales', function () {
        $file = scratchDir().'/routes.json';

        $this->artisan('translated-routes:export', ['--output' => $file])->assertSuccessful();

        $data = json_decode(File::get($file), true);
        expect(array_keys($data))->toBe(['en', 'tr'])
            ->and($data['tr']['about'])->toBe('hakkimizda')
            ->and($data['tr']['blog/{slug}'])->toBe('gunluk/{slug}');
    });

    it('escapes keys in TypeScript literals and types every key of every locale', function () {
        $file = scratchDir().'/routes.ts';

        $this->artisan('translated-routes:export', ['--format' => 'ts', '--output' => $file])->assertSuccessful();

        $ts = File::get($file);
        expect($ts)->toContain('"it\'s"')
            ->not->toContain("'it's'")
            ->toContain('"settings"')
            ->toContain('export type Locale = "en" | "tr";')
            ->toContain('locale: Locale = "en" as Locale');
    });

    it('rejects an unknown format', function () {
        $this->artisan('translated-routes:export', ['--format' => 'xml'])->assertFailed();
    });
});

describe('translated-routes:install', function () {
    it('creates a valid routes.php per locale', function () {
        app()->useLangPath(scratchDir());

        $this->artisan('translated-routes:install')->assertSuccessful();

        expect(require lang_path('tr/routes.php'))->toBe([
            'about' => 'hakkimizda',
            'contact' => 'iletisim',
            'blog/{slug}' => 'gunluk/{slug}',
        ])->and(require lang_path('en/routes.php'))->toHaveKey('about', 'about-us');
    });
});

describe('translated-routes:sitemap', function () {
    it('writes the parameterless translated pages with their alternates', function () {
        Route::get('about', fn () => 'ok')->name('about')->translate();
        Route::get('blog/{slug}', fn () => 'ok')->name('blog')->translate();
        $file = scratchDir().'/sitemap.xml';

        $this->artisan('translated-routes:sitemap', ['--output' => $file])->assertSuccessful();

        $xml = File::get($file);
        expect(substr_count($xml, '<url>'))->toBe(2)
            ->and($xml)->toContain('<loc>http://localhost/about-us</loc>')
            ->toContain('<loc>http://localhost/tr/hakkimizda</loc>')
            ->toContain('<xhtml:link rel="alternate" hreflang="x-default" href="http://localhost/about-us"/>')
            ->not->toContain('blog');
        expect(simplexml_load_string($xml))->not->toBeFalse();
    });
});
