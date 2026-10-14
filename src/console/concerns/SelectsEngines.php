<?php

namespace rias\scout\console\concerns;

use Illuminate\Support\Collection;
use rias\scout\engines\Engine;
use rias\scout\Scout;

trait SelectsEngines
{
    /**
     * Reports an `index` argument that matches no index. An empty argument targets every index.
     */
    protected function unknownIndex(): bool
    {
        $index = (string) $this->argument('index');
        if ($index === '' || $this->engines()->isNotEmpty()) {
            return false;
        }

        $this->components->error("No index found with name '{$index}'");

        return true;
    }

    /**
     * The engines of every index, or only of the `index` argument when given.
     *
     * @return Collection<int, Engine>
     */
    protected function engines(bool $skipReplicas = false): Collection
    {
        $index = (string) $this->argument('index');

        return Scout::$plugin->getSettings()->getEngines()->filter(
            fn (Engine $engine) => ! ($skipReplicas && $engine->scoutIndex->replicaIndex)
                && ($index === '' || $engine->scoutIndex->indexName === $index)
        );
    }
}
