<?php

namespace rias\scout\tests\Support;

use Algolia\AlgoliaSearch\Api\SearchClient;

/**
 * An Algolia v4 client that keeps records in memory. Records the index each call targeted.
 */
class FakeSearchClient extends SearchClient
{
    public array $indexedModels = [];

    public array $settings = [];

    public ?bool $forwardToReplicas = null;

    /** @var string[] index names in call order */
    public array $indexNames = [];

    public function __construct() {}

    public function saveObjects($indexName, $objects, $waitForTasks = false, $batchSize = 1000, $requestOptions = [], $chunkedOptions = null)
    {
        $this->indexNames[] = $indexName;
        foreach ($objects as $object) {
            $this->indexedModels[$object['objectID']] = $object;
        }

        return [];
    }

    public function deleteObjects($indexName, $objectIDs, $waitForTasks = false, $batchSize = 1000, $requestOptions = [], $chunkedOptions = null)
    {
        $this->indexNames[] = $indexName;
        foreach ($objectIDs as $objectID) {
            unset($this->indexedModels[$objectID]);
        }

        return [];
    }

    public function deleteBy($indexName, $deleteByParams, $requestOptions = [])
    {
        $this->indexNames[] = $indexName;
        foreach (explode(' OR ', $deleteByParams['filters']) as $orFilter) {
            [$attribute, $value] = explode(':', $orFilter);
            foreach ($this->indexedModels as $index => $indexedModel) {
                if (isset($indexedModel[$attribute]) && $indexedModel[$attribute] == $value) {
                    unset($this->indexedModels[$index]);
                }
            }
        }

        return [];
    }

    public function clearObjects($indexName, $requestOptions = [])
    {
        $this->indexNames[] = $indexName;
        $this->indexedModels = [];

        return [];
    }

    public function setSettings($indexName, $indexSettings, $forwardToReplicas = null, $requestOptions = [])
    {
        $this->indexNames[] = $indexName;
        $this->settings = $indexSettings;
        $this->forwardToReplicas = $forwardToReplicas;

        return [];
    }

    public function getSettings($indexName, $getVersion = null, $requestOptions = [])
    {
        return $this->settings;
    }

    public function searchSingleIndex($indexName, $searchParams = null, $requestOptions = [])
    {
        return ['nbHits' => 0];
    }
}
