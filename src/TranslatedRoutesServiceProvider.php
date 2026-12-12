<?php

namespace Enes\TranslatedRoutes;

use Closure;
use Enes\TranslatedRoutes\Commands\ExportTranslatedRoutes;
use Enes\TranslatedRoutes\Commands\ListTranslatedRoutes;
use Enes\TranslatedRoutes\Commands\SitemapCommand;
use Enes\TranslatedRoutes\Commands\TranslatedRoutesCommand;
use Enes\TranslatedRoutes\Commands\ValidateTranslatedRoutes;
use Enes\TranslatedRoutes\Middleware\ShareInertiaData;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Routing\UrlGenerator;
use Illuminate\Support\Facades\App;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\Compilers\BladeCompiler;

class TranslatedRoutesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/translated-routes.php', 'translated-routes');

        $this->app->singleton(TranslatedRoutes::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/translated-routes.php' => config_path('translated-routes.php'),
            ], 'translated-routes-config');

            $this->commands([
                TranslatedRoutesCommand::class,
                ValidateTranslatedRoutes::class,
                ListTranslatedRoutes::class,
                ExportTranslatedRoutes::class,
                SitemapCommand::class,
            ]);
        }

        $translator = $this->app->make(TranslatedRoutes::class);

        // Read it now: once a request sets its locale, config('app.locale') follows that locale.
        $translator->defaultLocale();

        // Route files load while the app boots: expand ->translate() once they are all in,
        // so the order of ->translate() and ->name()/->middleware() does not matter.
        if (! $this->app->isBooted()) {
            $translator->defer();
            $this->app->booted(fn () => $translator->expandPending());
        }

        $this->registerMacros();

        // The URL decides the locale: /tr/... sets "tr" before middleware and controllers run.
        $this->app->make('events')->listen(RouteMatched::class, function (RouteMatched $event) {
            $locale = $event->route->getAction(TranslatedRoutes::ACTION_LOCALE);

            if (is_string($locale)) {
                App::setLocale($locale);
            }
        });

        // route('about') resolves to "about.{current locale}" when only the localized names exist.
        // Laravel keeps one resolver (Folio sets one too): register after every provider booted
        // and hand other names to the resolver that was there.
        $this->app->booted(function () {
            /** @var UrlGenerator $url */
            $url = $this->app->make('url');

            $previous = static::previousResolver($url);

            $url->resolveMissingNamedRoutesUsing(function (string $name, mixed $parameters, bool $absolute) use ($url, $previous) {
                $localized = $name.'.'.App::getLocale();

                if ($this->app->make(Router::class)->has($localized)) {
                    return $url->route($localized, $parameters, $absolute);
                }

                return $previous ? $previous($name, $parameters, $absolute) : null;
            });
        });

        $this->callAfterResolving('blade.compiler', function (BladeCompiler $blade) {
            $blade->directive('hreflang', fn () => '<?php echo app(\\'.TranslatedRoutes::class.'::class)->hreflang(); ?>');
        });

        $this->app->make(Router::class)->aliasMiddleware('share-inertia-locale', ShareInertiaData::class);
    }

    /**
     * The resolver set before ours, if Laravel still keeps it where we look. Laravel has no
     * getter, so this reads a protected property; if that ever moves, route('about') keeps
     * working and only the hand-off to the other package's resolver is lost. The laravel-next
     * CI job runs the suite against Laravel's development branch to catch that early.
     */
    protected static function previousResolver(object $url): ?callable
    {
        if (! property_exists($url, 'missingNamedRouteResolver')) {
            return null;
        }

        $resolver = (fn () => $this->missingNamedRouteResolver)->call($url);

        return is_callable($resolver) ? $resolver : null;
    }

    protected function registerMacros(): void
    {
        Route::macro('translate', function () {
            /** @var Route $this */
            return app(TranslatedRoutes::class)->localize($this);
        });

        Router::macro('translateGroup', function (array $attributes, Closure|array|string $routes) {
            app(TranslatedRoutes::class)->group($attributes, $routes);
        });
    }
}
