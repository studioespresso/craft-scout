<?php

namespace rias\scout\tests\Feature;

use Algolia\AlgoliaSearch\Api\SearchClient;
use CraftCms\Cms\Element\Element;
use CraftCms\Cms\Utility\Utilities;
use rias\scout\engines\AlgoliaEngine;
use rias\scout\engines\Engine;
use rias\scout\models\Settings;
use rias\scout\Scout;
use rias\scout\ScoutIndex;
use rias\scout\tests\Support\InvalidEngine;
use rias\scout\tests\TestCase;
use rias\scout\utilities\ScoutUtility;

class ScoutTest extends TestCase
{
    public function test_it_adds_the_searchable_methods_to_elements(): void
    {
        foreach (['searchable', 'unsearchable', 'shouldBeSearchable', 'getIndices', 'searchableUsing', 'validatesCriteria', 'toSearchableArray', 'searchableRelations', 'getRelatedElements'] as $method) {
            $this->assertTrue(Element::hasMacro($method), $method);
        }
    }

    public function test_it_can_get_the_configured_engine(): void
    {
        Scout::$plugin->setSettings(['engine' => AlgoliaEngine::class]);

        $this->assertInstanceOf(Engine::class, Scout::$plugin->getSettings()->getEngine(new ScoutIndex('Blog')));
    }

    public function test_it_throws_an_exception_with_an_invalid_engine(): void
    {
        Scout::$plugin->setSettings(['engine' => InvalidEngine::class]);

        $this->expectExceptionMessage('Invalid engine '.InvalidEngine::class.', must implement '.Engine::class);

        Scout::$plugin->getSettings()->getEngine(new ScoutIndex('Blog'));
    }

    public function test_it_throws_an_exception_when_index_names_are_not_unique(): void
    {
        Scout::$plugin->setSettings(['indices' => [ScoutIndex::create('Blog'), ScoutIndex::create('Blog')]]);

        $this->expectExceptionMessage('Index names must be unique in the Scout config.');

        Scout::$plugin->boot();
    }

    public function test_it_has_rules_for_the_settings(): void
    {
        $settings = Scout::$plugin->getSettings();

        $this->assertFalse($settings->validate());
        $this->assertArrayHasKey('application_id', $settings->errors()->toArray());
        $this->assertArrayHasKey('admin_api_key', $settings->errors()->toArray());

        $settings = new Settings(['application_id' => 'app', 'admin_api_key' => 'key']);
        $this->assertTrue($settings->validate(), json_encode($settings->errors()->toArray()));
    }

    public function test_indices_are_not_part_of_the_stored_settings(): void
    {
        Scout::$plugin->setSettings(['indices' => [ScoutIndex::create('Blog')]]);

        $this->assertArrayNotHasKey('indices', Scout::$plugin->getSettings()->validationData());
        $this->assertArrayHasKey('sync', Scout::$plugin->getSettings()->validationData());
    }

    public function test_it_registers_the_utility(): void
    {
        $this->assertSame(ScoutUtility::class, app(Utilities::class)->getUtilityTypeById('scout-indices'));
    }

    public function test_the_algolia_client_can_be_built_before_algolia_is_configured(): void
    {
        // The v4 client throws on empty credentials; engines get it injected even when Algolia isn't set up yet
        $this->app->forgetInstance(SearchClient::class);

        $this->assertInstanceOf(SearchClient::class, app(SearchClient::class));
        $this->assertInstanceOf(AlgoliaEngine::class, Scout::$plugin->getSettings()->getEngine(new ScoutIndex('Blog')));
    }
}
