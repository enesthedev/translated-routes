<?php

use Enes\TranslatedRoutes\Sitemap;
use Illuminate\Support\Facades\Route;

it('adds pages with parameters and a lastmod', function () {
    Route::get('blog/{slug}', fn () => 'ok')->name('blog')->translate();

    $xml = Sitemap::make()->add('blog', ['slug' => 'a&b'], new DateTimeImmutable('2026-01-02T03:04:05+00:00'))->toXml();

    expect($xml)->toContain('<loc>http://localhost/blog/a&amp;b</loc>')
        ->toContain('<loc>http://localhost/tr/gunluk/a&amp;b</loc>')
        ->toContain('<lastmod>2026-01-02T03:04:05+00:00</lastmod>')
        ->toContain('hreflang="tr" href="http://localhost/tr/gunluk/a&amp;b"');
    expect(simplexml_load_string($xml))->not->toBeFalse();
});

it('rejects a name that is not a translated route', function () {
    Route::get('plain', fn () => 'ok')->name('plain');

    Sitemap::make()->add('plain');
})->throws(InvalidArgumentException::class);
