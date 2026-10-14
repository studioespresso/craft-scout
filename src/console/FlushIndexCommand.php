<?php

namespace rias\scout\console;

use CraftCms\Cms\Console\CraftCommand;
use Illuminate\Console\Command;
use rias\scout\console\concerns\SelectsEngines;
use rias\scout\engines\Engine;

class FlushIndexCommand extends Command
{
    use CraftCommand;
    use SelectsEngines;

    protected $signature = 'scout:index:flush {index? : Only this index} {--force : Don’t ask for confirmation}';

    protected $description = 'Removes all records from the Scout indices.';

    protected $aliases = ['scout/index/flush'];

    public function handle(): int
    {
        if ($this->unknownIndex()) {
            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm('Are you sure you want to flush Scout?')) {
            return self::SUCCESS;
        }

        $this->engines(skipReplicas: true)->each(function (Engine $engine) {
            $engine->flush();
            $this->components->info("Flushed index {$engine->scoutIndex->indexName}");
        });

        return self::SUCCESS;
    }
}
