<?php

namespace rias\scout\console;

use CraftCms\Cms\Console\CraftCommand;
use Illuminate\Console\Command;
use rias\scout\console\concerns\SelectsEngines;
use rias\scout\engines\Engine;

class UpdateSettingsCommand extends Command
{
    use CraftCommand;
    use SelectsEngines;

    protected $signature = 'scout:settings:update {index? : Only this index}';

    protected $description = 'Pushes the index settings from the Scout config to the search engine.';

    protected $aliases = ['scout/settings/update', 'scout/settings'];

    public function handle(): int
    {
        $this->engines()->each(function (Engine $engine) {
            if (! $engine->scoutIndex->indexSettings) {
                $this->components->warn("Skipped {$engine->scoutIndex->indexName}, no index settings configured");

                return;
            }
            $engine->updateSettings($engine->scoutIndex->indexSettings);
            $this->components->info("Updated index settings for {$engine->scoutIndex->indexName}");
        });

        return self::SUCCESS;
    }
}
