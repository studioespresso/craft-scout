<?php

namespace rias\scout\tests\Feature;

use rias\scout\Scout;
use rias\scout\tests\TestCase;

use function CraftCms\Cms\renderString;

class ScoutVariableTest extends TestCase
{
    public function test_it_returns_the_application_id(): void
    {
        Scout::$plugin->setSettings(['application_id' => '1234']);

        $this->assertSame('1234', renderString('{{ craft.scout.algoliaApplicationId }}'));
    }

    public function test_it_resolves_environment_variables(): void
    {
        putenv('SCOUT_TEST_APP_ID=from-env');
        try {
            Scout::$plugin->setSettings(['application_id' => '$SCOUT_TEST_APP_ID']);

            $this->assertSame('from-env', renderString('{{ craft.scout.algoliaApplicationId }}'));
        } finally {
            putenv('SCOUT_TEST_APP_ID');
        }
    }

    public function test_it_returns_the_admin_api_key(): void
    {
        Scout::$plugin->setSettings(['admin_api_key' => '1234']);

        $this->assertSame('1234', renderString('{{ craft.scout.algoliaAdminApiKey }}'));
    }

    public function test_it_returns_the_search_api_key(): void
    {
        Scout::$plugin->setSettings(['search_api_key' => '1234']);

        $this->assertSame('1234', renderString('{{ craft.scout.algoliaSearchApiKey }}'));
    }

    public function test_it_can_get_the_plugin_name(): void
    {
        $this->assertSame('Scout', renderString('{{ craft.scout.pluginName }}'));
    }
}
