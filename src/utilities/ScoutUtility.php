<?php

namespace rias\scout\utilities;

use Algolia\AlgoliaSearch\Exceptions\NotFoundException;
use CraftCms\Cms\Element\Queries\ElementQuery;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\Utility\Utility;
use Illuminate\Support\Arr;
use rias\scout\engines\Engine;
use rias\scout\Scout;

use function CraftCms\Cms\t;
use function CraftCms\Cms\template;

class ScoutUtility extends Utility
{
    public static function displayName(): string
    {
        return t('Scout Indices', category: 'scout');
    }

    public static function id(): string
    {
        return 'scout-indices';
    }

    public static function icon(): string
    {
        return 'magnifying-glass';
    }

    public static function contentHtml(): string
    {
        $engines = Scout::$plugin->getSettings()->getEngines();

        $stats = $engines->map(function (Engine $engine) {
            $stats = [
                'name' => $engine->scoutIndex->indexName,
                'replicaIndex' => $engine->scoutIndex->replicaIndex,
                'hasSettings' => $engine->scoutIndex->indexSettings ?? null,
            ];

            if (! $engine->scoutIndex->replicaIndex) {
                $engineCriteria = collect(Arr::wrap($engine->scoutIndex->criteria));

                $criteriaSites = $engineCriteria->map(function ($criteria) {
                    return $criteria->siteId;
                })->flatten()->unique()->values()->toArray();

                if (count($criteriaSites) === 1 && $criteriaSites[0] === '*') {
                    $sites = 'all';
                } else {
                    $sites = collect($criteriaSites)
                        ->map(fn ($siteId) => Sites::getSiteById((int) $siteId))
                        ->filter()->values()->all();
                }

                // Cloned: Craft 6 element queries can't be reused once they have run
                $totalElements = $engineCriteria->sum(fn (ElementQuery $criteria) => (clone $criteria)->count());

                $elementType = $engine->scoutIndex->enforceElementType ? $engine->scoutIndex->elementType : 'Mixed Element Types';

                try {
                    $totalRecords = $engine->getTotalRecords();
                    $indexEmpty = false;
                } catch (NotFoundException $e) {
                    $totalRecords = 0;
                    $indexEmpty = true;
                }

                $stats = array_merge($stats, [
                    'elementType' => $elementType,
                    'sites' => $sites,
                    'indexed' => $totalRecords,
                    'indexEmpty' => $indexEmpty,
                    'elements' => $totalElements,
                ]);
            }

            return $stats;
        });

        return template('scout/utility', [
            'stats' => $stats,
        ]);
    }
}
