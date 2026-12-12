<?php

namespace Enes\TranslatedRoutes\Commands;

use Enes\TranslatedRoutes\Sitemap;
use Illuminate\Console\Command;

class SitemapCommand extends Command
{
    public $signature = 'translated-routes:sitemap
                        {--output= : Output file path (default: public/sitemap.xml)}';

    public $description = 'Write a sitemap of the translated pages that take no parameters, with hreflang alternates';

    public function handle(): int
    {
        $output = $this->option('output');
        $output = is_string($output) && $output !== '' ? $output : public_path('sitemap.xml');

        Sitemap::make()->addTranslatedRoutes()->writeTo($output);

        $this->info("Sitemap written to: {$output}");

        return self::SUCCESS;
    }
}
