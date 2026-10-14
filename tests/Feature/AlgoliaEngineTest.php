<?php

namespace rias\scout\tests\Feature;

use Algolia\AlgoliaSearch\Api\SearchClient;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\User\Elements\User;
use rias\scout\engines\AlgoliaEngine;
use rias\scout\IndexSettings;
use rias\scout\Scout;
use rias\scout\ScoutIndex;
use rias\scout\tests\Support\FakeSearchClient;
use rias\scout\tests\TestCase;

class AlgoliaEngineTest extends TestCase
{
    private ScoutIndex $scoutIndex;

    private AlgoliaEngine $engine;

    private FakeSearchClient $searchClient;

    private Entry $model;

    private Entry $splitModel;

    private Entry $splitModel2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->searchClient = new FakeSearchClient;
        $this->app->instance(SearchClient::class, $this->searchClient);

        $this->scoutIndex = ScoutIndex::create('Blog')
            ->elementType(Entry::class)
            ->transformer(function ($entry) {
                if ($entry->title === 'split') {
                    return ['title' => $entry->title, 'article' => ['Paragraph 1', 'Paragraph 2']];
                }

                return ['title' => $entry->title];
            })
            ->splitElementsOn(['article']);

        $this->engine = new AlgoliaEngine($this->scoutIndex, $this->searchClient);

        $this->model = $this->entry(1, 'Scout is amazing');
        $this->splitModel = $this->entry(2, 'split');
        $this->splitModel2 = $this->entry(3, 'split');
    }

    private function entry(int $id, string $title): Entry
    {
        $entry = new Entry;
        $entry->id = $id;
        $entry->siteId = 1;
        $entry->title = $title;

        return $entry;
    }

    public function test_it_can_index_an_element(): void
    {
        $this->scoutIndex->splitElementsOn([]);

        $this->engine->update($this->model);

        $this->assertCount(1, $this->searchClient->indexedModels);
        $this->assertSame('Scout is amazing', $this->searchClient->indexedModels[$this->model->id]['title']);
    }

    public function test_it_can_index_a_split_element(): void
    {
        $this->engine->update($this->splitModel);

        $this->assertCount(2, $this->searchClient->indexedModels);
        $this->assertSame('split', $this->searchClient->indexedModels["{$this->splitModel->id}_0"]['title']);
        $this->assertSame('Paragraph 2', $this->searchClient->indexedModels["{$this->splitModel->id}_1"]['article']);
        $this->assertSame($this->splitModel->id, $this->searchClient->indexedModels["{$this->splitModel->id}_0"]['distinctID']);
        $this->assertSame($this->splitModel->id, $this->searchClient->indexedModels["{$this->splitModel->id}_1"]['distinctID']);
    }

    public function test_it_sets_the_object_id(): void
    {
        $this->engine->update($this->model);

        $this->assertCount(1, $this->searchClient->indexedModels);
        $this->assertSame($this->model->id, $this->searchClient->indexedModels[$this->model->id]['objectID']);
    }

    public function test_it_only_indexes_the_configured_element_type(): void
    {
        $this->engine->update(new User(['id' => 9]));

        $this->assertCount(0, $this->searchClient->indexedModels);
    }

    public function test_it_wont_index_an_element_if_it_returns_an_empty_array_from_the_transformer(): void
    {
        $this->scoutIndex->transformer(fn () => []);

        $engine = Scout::$plugin->getSettings()->getEngine($this->scoutIndex);
        $engine->update($this->model);

        $this->assertInstanceOf(AlgoliaEngine::class, $engine);
        $this->assertCount(0, $this->searchClient->indexedModels);
    }

    public function test_it_wont_crash_if_you_call_update_with_an_empty_array(): void
    {
        $this->engine->update([]);

        $this->assertCount(0, $this->searchClient->indexedModels);
    }

    public function test_it_can_delete_an_element_from_the_index(): void
    {
        $this->scoutIndex->splitElementsOn([]);

        $this->engine->update($this->model);
        $this->assertCount(1, $this->searchClient->indexedModels);

        $this->engine->delete($this->model);
        $this->assertCount(0, $this->searchClient->indexedModels);
    }

    public function test_it_can_delete_a_split_element(): void
    {
        $this->engine->update($this->splitModel);
        $this->assertCount(2, $this->searchClient->indexedModels);

        $this->engine->delete($this->splitModel);
        $this->assertCount(0, $this->searchClient->indexedModels);
    }

    public function test_it_can_delete_multiple_split_elements(): void
    {
        $this->engine->update($this->splitModel);
        $this->engine->update($this->splitModel2);
        $this->assertCount(4, $this->searchClient->indexedModels);

        $this->engine->delete([$this->splitModel, $this->splitModel2]);
        $this->assertCount(0, $this->searchClient->indexedModels);
    }

    public function test_it_does_nothing_with_empty_array(): void
    {
        $this->engine->update($this->splitModel);
        $this->assertCount(2, $this->searchClient->indexedModels);

        $this->engine->delete([]);
        $this->assertCount(2, $this->searchClient->indexedModels);
    }

    public function test_it_can_flush_the_index(): void
    {
        $this->engine->update($this->model);
        $this->assertCount(1, $this->searchClient->indexedModels);

        $this->engine->flush();
        $this->assertCount(0, $this->searchClient->indexedModels);
    }

    public function test_it_can_get_the_scout_index(): void
    {
        $this->assertSame($this->scoutIndex, $this->engine->scoutIndex);
    }

    public function test_it_can_update_settings(): void
    {
        $this->engine->updateSettings(IndexSettings::create()->minWordSizefor2Typos(10));

        $this->assertSame(['minWordSizefor2Typos' => 10], $this->searchClient->settings);
        $this->assertTrue($this->searchClient->forwardToReplicas);
        $this->assertSame(['Blog'], $this->searchClient->indexNames);
    }

    public function test_it_can_get_settings(): void
    {
        $this->engine->updateSettings(IndexSettings::create()->minWordSizefor2Typos(10));

        $this->assertSame(['minWordSizefor2Typos' => 10], $this->engine->getSettings());
    }

    public function test_it_can_get_total_records(): void
    {
        $this->assertSame(0, $this->engine->getTotalRecords());
    }

    public function test_replica_indices_are_never_written(): void
    {
        $this->scoutIndex->replicaIndex(true);

        $this->engine->update($this->model);
        $this->assertCount(0, $this->searchClient->indexedModels);
    }
}
