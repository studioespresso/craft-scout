<?php

namespace rias\scout\tests;

use CraftCms\Aliases\AliasesServiceProvider;
use CraftCms\Cms\Plugin\Testing\PluginTestCase;
use CraftCms\DependencyAwareCache\CacheServiceProvider;
use CraftCms\Yii2Adapter\Yii2ServiceProvider;
use Illuminate\Routing\Route;
use Illuminate\Routing\RouteCollection;
use Inertia\ServiceProvider;
use rias\scout\Scout;
use rias\scout\tests\Support\FakeEngine;

abstract class TestCase extends PluginTestCase
{
    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $app['config']->set('database.default', 'sqlite');
        $app['config']->set('database.connections.sqlite.database', ':memory:');
        $app['config']->set('cache.default', 'array');
        $app['config']->set('queue.default', 'sync');
    }

    protected function getPackageProviders($app): array
    {
        return [
            ServiceProvider::class,
            AliasesServiceProvider::class,
            CacheServiceProvider::class,
            ...parent::getPackageProviders($app),
            // Legacy class aliases (`craft\elements\Entry`), categories, tags and global sets
            Yii2ServiceProvider::class,
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        // PluginTestCase installs the plugin after Craft registered its catch-all routes
        // (`{cpTrigger}/{actionTrigger}/{any}`), which would shadow the plugin's action routes. In a real app
        // plugins load first; restore that order.
        $routes = $this->app['router']->getRoutes()->getRoutes();
        usort($routes, fn (Route $a, Route $b) => str_contains($a->uri(), '{any}') <=> str_contains($b->uri(), '{any}'));
        $collection = new RouteCollection;
        foreach ($routes as $route) {
            $collection->add($route);
        }
        $this->app['router']->setRoutes($collection);
    }

    protected function scout(): Scout
    {
        return Scout::$plugin;
    }

    /**
     * Replaces the plugin settings for this test (the app, and so the plugin, is fresh for every test).
     *
     * @param  array<string, mixed>  $settings
     */
    protected function configureScout(array $settings): Scout
    {
        Scout::$plugin->setSettings([
            'engine' => FakeEngine::class,
            'queue' => false,
            ...$settings,
        ]);

        return Scout::$plugin;
    }
}
