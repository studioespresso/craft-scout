<?php

namespace rias\scout\tests\Support;

use Algolia\AlgoliaSearch\Api\SearchClient;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use rias\scout\engines\Engine;
use rias\scout\IndexSettings;
use rias\scout\ScoutIndex;

/**
 * Records what Scout asks of the engine in the (array) cache: `scout-{index}-{id}` while an element is indexed,
 * plus call counters.
 */
class FakeEngine extends Engine
{
    public function __construct(ScoutIndex $scoutIndex, SearchClient $algolia)
    {
        $this->scoutIndex = $scoutIndex;
    }

    public function update($models)
    {
        $index = $this->scoutIndex->indexName;
        Cache::increment("scout-$index-updateCalled");

        foreach (Arr::wrap($models) as $model) {
            Cache::increment("scout-$index-{$model->id}-updateCalled");
            Cache::forever("scout-$index-{$model->id}", $model->id);
        }
    }

    public function delete($models)
    {
        $index = $this->scoutIndex->indexName;

        foreach (Arr::wrap($models) as $model) {
            Cache::increment("scout-$index-{$model->id}-deleteCalled");
            Cache::forget("scout-$index-{$model->id}");
        }
    }

    public function flush()
    {
        Cache::increment("scout-{$this->scoutIndex->indexName}-flushCalled");
    }

    public function updateSettings(IndexSettings $indexSettings)
    {
        Cache::forever("indexSettings-{$this->scoutIndex->indexName}", $indexSettings->settings);
    }

    public function getSettings(): array
    {
        return Cache::get("indexSettings-{$this->scoutIndex->indexName}") ?: [];
    }

    public function getTotalRecords(): int
    {
        return 0;
    }
}
