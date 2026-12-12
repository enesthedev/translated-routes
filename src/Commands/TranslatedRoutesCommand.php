<?php

namespace Enes\TranslatedRoutes\Commands;

use Enes\TranslatedRoutes\TranslatedRoutes;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\File;

class TranslatedRoutesCommand extends Command
{
    public $signature = 'translated-routes:install';

    public $description = 'Create lang/{locale}/routes.php for every supported locale';

    /** @var array<string, array<string, string>> */
    protected const EXAMPLES = [
        'en' => [
            'about' => 'about-us',
            'contact' => 'contact',
            'blog/{slug}' => 'blog/{slug}',
        ],
        'tr' => [
            'about' => 'hakkimizda',
            'contact' => 'iletisim',
            'blog/{slug}' => 'gunluk/{slug}',
        ],
    ];

    public function handle(TranslatedRoutes $translator): int
    {
        $locales = $translator->locales();

        if ($locales === []) {
            $this->error('No supported locales found in config/translated-routes.php.');

            return self::FAILURE;
        }

        foreach ($locales as $locale) {
            $path = App::langPath("{$locale}/routes.php");

            if (File::exists($path) && ! $this->confirm("{$path} already exists. Overwrite?", false)) {
                continue;
            }

            File::ensureDirectoryExists(dirname($path));
            File::put($path, $this->content(self::EXAMPLES[$locale] ?? self::EXAMPLES['en']));
            $this->info("Created: {$path}");
        }

        return self::SUCCESS;
    }

    /**
     * @param  array<string, string>  $routes
     */
    protected function content(array $routes): string
    {
        $lines = [
            '<?php',
            '',
            '// Key: the route URI as written in routes/web.php, without group prefixes.',
            '// Value: the URI in this locale. Use * for one path segment: \'docs/*\' => \'belgeler/*\'.',
            '// Renamed a URI? Keep the old one: \'about\' => [\'hakkimizda\', \'hakkinda\'] 301-redirects /hakkinda.',
            '',
            'return [',
        ];

        foreach ($routes as $key => $value) {
            $lines[] = '    '.var_export($key, true).' => '.var_export($value, true).',';
        }

        $lines[] = '];';

        return implode("\n", $lines)."\n";
    }
}
