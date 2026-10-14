<?php

namespace rias\scout\console;

use CraftCms\Cms\Console\CraftCommand;
use Illuminate\Console\Command;
use rias\scout\console\concerns\SelectsEngines;

class RefreshIndexCommand extends Command
{
    use CraftCommand;
    use SelectsEngines;

    protected $signature = 'scout:index:refresh {index? : Only this index} {--force : Don’t ask for confirmation} {--queue : Import in a queue job}';

    protected $description = 'Flushes the Scout indices and imports all elements again.';

    protected $aliases = ['scout/index/refresh', 'scout/index'];

    public function handle(): int
    {
        if ($this->unknownIndex()) {
            return self::FAILURE;
        }

        $index = array_filter(['index' => $this->argument('index')]);
        $this->call(FlushIndexCommand::class, [...$index, '--force' => $this->option('force')]);

        return $this->call(ImportIndexCommand::class, [...$index, '--queue' => $this->option('queue')]);
    }
}
