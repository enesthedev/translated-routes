<?php

namespace Enes\TranslatedRoutes\Commands;

use Enes\TranslatedRoutes\TranslatedRoutes;
use Illuminate\Console\Command;
use Illuminate\Routing\Router;

class ListTranslatedRoutes extends Command
{
    public $signature = 'translated-routes:list
                        {--locale= : Only the routes of this locale}';

    public $description = 'List the localized routes created by ->translate() and Route::translateGroup()';

    public function handle(Router $router): int
    {
        $only = $this->option('locale');
        $rows = [];

        foreach ($router->getRoutes()->getRoutes() as $route) {
            $locale = $route->getAction(TranslatedRoutes::ACTION_LOCALE);

            if ($locale === null || (is_string($only) && $only !== '' && $locale !== $only)) {
                continue;
            }

            $rows[] = [
                implode('|', $route->methods()),
                $locale,
                $route->getAction(TranslatedRoutes::ACTION_KEY),
                $route->uri(),
                $route->getName() ?? '',
            ];
        }

        if ($rows === []) {
            $this->warn('No translated routes found.');

            return self::SUCCESS;
        }

        $this->table(['Method', 'Locale', 'Key', 'URI', 'Name'], $rows);

        return self::SUCCESS;
    }
}
