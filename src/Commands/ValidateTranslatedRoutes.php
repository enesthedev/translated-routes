<?php

namespace Enes\TranslatedRoutes\Commands;

use Enes\TranslatedRoutes\TranslatedRoutes;
use Illuminate\Console\Command;
use Illuminate\Routing\Router;

class ValidateTranslatedRoutes extends Command
{
    public $signature = 'translated-routes:validate';

    public $description = 'Check route translations: missing keys, invalid values, untranslated routes and unused keys';

    public function handle(Router $router, TranslatedRoutes $translator): int
    {
        $translations = $translator->all();

        if ($translations === []) {
            $this->error('No supported locales configured (translated-routes.supported_locales).');

            return self::FAILURE;
        }

        $errors = [];
        $warnings = [];

        // 1. Every value is a URI, or a list of URIs (current first, then previous ones).
        foreach ($translations as $locale => $routes) {
            foreach ($routes as $key => $value) {
                $valid = is_string($value)
                    || (is_array($value) && $value !== [] && array_is_list($value) && count(array_filter($value, 'is_string')) === count($value));

                if (! $valid) {
                    $errors[] = "[{$locale}] '{$key}' must map to a string or a list of strings, ".get_debug_type($value).' given.';
                }
            }
        }

        // 2. Every key must exist in every locale.
        $allKeys = array_unique(array_merge(...array_map(fn ($r) => array_map('strval', array_keys($r)), array_values($translations))));
        foreach ($translations as $locale => $routes) {
            foreach ($allKeys as $key) {
                if (! array_key_exists($key, $routes)) {
                    $errors[] = "[{$locale}] missing key '{$key}'.";
                }
            }
        }

        // 3. Every translated route needs a translation (exact or wildcard) in every locale.
        $usedKeys = [];
        foreach ($router->getRoutes()->getRoutes() as $route) {
            $key = $route->getAction(TranslatedRoutes::ACTION_KEY);

            if (is_string($key)) {
                $usedKeys[$key] = true;
            }
        }

        foreach (array_keys($usedKeys) as $key) {
            foreach (array_keys($translations) as $locale) {
                if (! $translator->has($key, $locale)) {
                    $errors[] = "[{$locale}] route '{$key}' has no translation.";
                }
            }
        }

        // 4. Exact keys no translated route uses (wildcards are skipped).
        if ($usedKeys !== []) {
            foreach ($allKeys as $key) {
                if (! str_contains($key, '*') && ! isset($usedKeys[$key])) {
                    $warnings[] = "'{$key}' is not used by any translated route.";
                }
            }
        }

        foreach ($errors as $error) {
            $this->error($error);
        }

        foreach ($warnings as $warning) {
            $this->warn($warning);
        }

        if ($errors !== []) {
            $this->error(count($errors).' error(s) found.');

            return self::FAILURE;
        }

        $this->info('Route translations are valid.');

        return self::SUCCESS;
    }
}
