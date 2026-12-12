<?php

namespace Enes\TranslatedRoutes\Tests;

use Enes\TranslatedRoutes\TranslatedRoutesServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

class TestCase extends Orchestra
{
    protected function getPackageProviders($app)
    {
        return [TranslatedRoutesServiceProvider::class];
    }

    protected function defineEnvironment($app)
    {
        $app->useLangPath(__DIR__.'/fixtures/lang');
        $app['config']->set('app.locale', 'en');
    }
}
