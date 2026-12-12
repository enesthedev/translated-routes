<?php

namespace Enes\TranslatedRoutes;

use DateTimeInterface;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\File;

/**
 * An XML sitemap where every page lists its URLs in all locales (xhtml:link alternates),
 * the format Google reads hreflang from. No dependency beyond Laravel.
 */
class Sitemap
{
    /** @var list<array{alternates: array<string, string>, lastmod: ?string}> */
    protected array $pages = [];

    public function __construct(protected TranslatedRoutes $translator) {}

    public static function make(): static
    {
        return app(static::class);
    }

    /**
     * Add a translated named route (the name without the locale suffix) with its parameters.
     *
     * @param  array<string, mixed>  $parameters
     */
    public function add(string $name, array $parameters = [], DateTimeInterface|string|null $lastmod = null): static
    {
        $route = app('router')->getRoutes()->getByName("{$name}.{$this->translator->defaultLocale()}");

        if ($route === null) {
            throw new \InvalidArgumentException("[{$name}] is not a translated route name.");
        }

        return $this->addRoute($route, $parameters, $lastmod);
    }

    /**
     * Add every translated GET route that needs no parameters (your static pages).
     */
    public function addTranslatedRoutes(): static
    {
        foreach (app('router')->getRoutes()->getRoutes() as $route) {
            if (
                $route->getAction(TranslatedRoutes::ACTION_LOCALE) === $this->translator->defaultLocale()
                && in_array('GET', $route->methods(), true)
                && ! preg_match('/\{[^}?]+\}/', $route->uri())
            ) {
                $this->addRoute($route);
            }
        }

        return $this;
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    protected function addRoute(Route $route, array $parameters = [], DateTimeInterface|string|null $lastmod = null): static
    {
        $alternates = $this->translator->alternates($route, $parameters);

        if ($alternates !== []) {
            $this->pages[] = [
                'alternates' => $alternates,
                'lastmod' => $lastmod instanceof DateTimeInterface ? $lastmod->format(DateTimeInterface::ATOM) : $lastmod,
            ];
        }

        return $this;
    }

    public function toXml(): string
    {
        $xml = [
            '<?xml version="1.0" encoding="UTF-8"?>',
            '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">',
        ];

        foreach ($this->pages as $page) {
            foreach ($page['alternates'] as $url) {
                $xml[] = '  <url>';
                $xml[] = '    <loc>'.$this->escape($url).'</loc>';

                if ($page['lastmod'] !== null) {
                    $xml[] = '    <lastmod>'.$this->escape($page['lastmod']).'</lastmod>';
                }

                foreach ($page['alternates'] as $locale => $alternate) {
                    $xml[] = '    <xhtml:link rel="alternate" hreflang="'.$this->escape($locale).'" href="'.$this->escape($alternate).'"/>';
                }

                $default = $page['alternates'][$this->translator->defaultLocale()] ?? null;
                if ($default !== null) {
                    $xml[] = '    <xhtml:link rel="alternate" hreflang="x-default" href="'.$this->escape($default).'"/>';
                }

                $xml[] = '  </url>';
            }
        }

        $xml[] = '</urlset>';

        return implode("\n", $xml)."\n";
    }

    public function writeTo(string $path): void
    {
        File::ensureDirectoryExists(dirname($path));
        File::put($path, $this->toXml());
    }

    protected function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
