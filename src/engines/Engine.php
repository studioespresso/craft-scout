<?php

namespace rias\scout\engines;

use Algolia\AlgoliaSearch\Api\SearchClient;
use CraftCms\Cms\Element\Queries\ElementQuery;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use rias\scout\events\AfterIndexImport;
use rias\scout\IndexSettings;
use rias\scout\Scout;
use rias\scout\ScoutIndex;

abstract class Engine
{
    /** @var ScoutIndex */
    public $scoutIndex;

    abstract public function __construct(ScoutIndex $scoutIndex, SearchClient $algolia);

    abstract public function update($models);

    abstract public function delete($models);

    abstract public function flush();

    abstract public function updateSettings(IndexSettings $indexSettings);

    abstract public function getSettings(): array;

    abstract public function getTotalRecords(): int;

    /**
     * Imports every element matching the index criteria, in batches of `batch_size`.
     *
     * @param  (callable(int $updated, int $total, ElementQuery $query): void)|null  $progress  called after each batch
     * @return int the number of elements
     */
    public function import(?callable $progress = null): int
    {
        // Clones: Craft 6 element queries can't be reused once they have run
        $queries = array_map(fn (ElementQuery $query) => clone $query, Arr::wrap($this->scoutIndex->criteria));
        $total = array_sum(array_map(fn (ElementQuery $query) => (clone $query)->count(), $queries));
        $updated = 0;

        foreach ($queries as $query) {
            $query->chunk(Scout::$plugin->getSettings()->batch_size, function (Collection $elements) use (&$updated, $total, $query, $progress) {
                $this->update($elements->all());
                $updated += $elements->count();
                if ($progress) {
                    $progress($updated, $total, $query);
                }
            });
        }

        event(new AfterIndexImport($this->scoutIndex->indexName));

        return $total;
    }

    public function splitObjects(array $objects): array
    {
        $objectsToSave = [];
        $objectsToDelete = [];

        foreach ($objects as $object) {
            $splittedObjects = $this->splitObject($object);

            if (count($splittedObjects) <= 1) {
                if (Scout::$plugin->getSettings()->useOriginalRecordIfSplitValueIsArrayOfOne) {
                    $object['distinctID'] = $object['objectID'];
                    $objectsToSave[] = $object;
                } else {
                    $objectToSave = $splittedObjects[0] ?? $object;
                    $objectToSave['distinctID'] = $objectToSave['objectID'];
                    $objectsToSave[] = $objectToSave;
                }
            } else {
                foreach ($splittedObjects as $part => $splittedObject) {
                    $splittedObject['distinctID'] = $splittedObject['objectID'];
                    $splittedObject['objectID'] = "{$splittedObject['objectID']}_{$part}";
                    $objectsToSave[] = $splittedObject;
                }
            }
            $objectsToDelete[] = $object;
        }

        return [
            'save' => $objectsToSave,
            'delete' => $objectsToDelete,
        ];
    }

    public function splitObject(array $data): array
    {
        $pieces = [];
        foreach ($this->scoutIndex->splitElementsOn as $splitElementOn) {
            $pieces[$splitElementOn] = [];
            if (isset($data[$splitElementOn]) && is_array($data[$splitElementOn])) {
                $pieces[$splitElementOn] = $data[$splitElementOn];
            }
        }

        $objects = [[]];
        foreach (array_filter($pieces) as $splittedBy => $values) {
            $temp = [];
            foreach ($objects as $object) {
                foreach ($values as $value) {
                    $temp[] = array_merge($object, [$splittedBy => $value]);
                }
            }
            $objects = $temp;
        }

        return array_map(function ($object) use ($data) {
            return array_merge($data, $object);
        }, $objects);
    }
}
