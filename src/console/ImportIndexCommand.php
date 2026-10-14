<?php

namespace rias\scout\console;

use CraftCms\Cms\Console\CraftCommand;
use CraftCms\Cms\Element\Queries\ElementQuery;
use Illuminate\Console\Command;
use rias\scout\console\concerns\SelectsEngines;
use rias\scout\engines\Engine;
use rias\scout\jobs\ImportIndex;

class ImportIndexCommand extends Command
{
    use CraftCommand;
    use SelectsEngines;

    protected $signature = 'scout:index:import {index? : Only this index} {--queue : Import in a queue job}';

    protected $description = 'Imports all elements into the Scout indices.';

    protected $aliases = ['scout/index/import'];

    public function handle(): int
    {
        if ($this->unknownIndex()) {
            return self::FAILURE;
        }

        $this->engines(skipReplicas: true)->each(function (Engine $engine) {
            $name = $engine->scoutIndex->indexName;
            if ($this->option('queue')) {
                ImportIndex::dispatch($name);
                $this->components->info("Added ImportIndex job for '{$name}' to the queue");

                return;
            }

            $total = $engine->import(function (int $updated, int $total, ElementQuery $query) use ($name) {
                $this->line("<fg=green>Updated {$updated}/{$total} element(s) ({$query->elementType}) in {$name}</>");
            });
            if ($total === 0) {
                $this->line("No elements to import in {$name}");
            }
        });

        return self::SUCCESS;
    }
}
