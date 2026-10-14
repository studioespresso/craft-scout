<?php

namespace rias\scout\console;

use CraftCms\Cms\Console\CraftCommand;
use Illuminate\Console\Command;
use rias\scout\console\concerns\SelectsEngines;
use rias\scout\engines\Engine;

class DumpSettingsCommand extends Command
{
    use CraftCommand;
    use SelectsEngines;

    protected $signature = 'scout:settings:dump {index? : Only this index}';

    protected $description = 'Shows the index settings stored in the search engine, as JSON.';

    protected $aliases = ['scout/settings/dump'];

    public function handle(): int
    {
        $dump = $this->engines()
            ->mapWithKeys(fn (Engine $engine) => [$engine->scoutIndex->indexName => $engine->getSettings()])
            ->all();

        $this->line((string) json_encode($dump, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        return self::SUCCESS;
    }
}
