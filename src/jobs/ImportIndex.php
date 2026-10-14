<?php

namespace rias\scout\jobs;

use CraftCms\Cms\Queue\Job;
use rias\scout\engines\Engine;
use rias\scout\Scout;

class ImportIndex extends Job
{
    public function __construct(public string $indexName)
    {
        parent::__construct();
        $this->timeout = Scout::$plugin->getSettings()->ttr;
    }

    public function handle(): void
    {
        /** @var Engine|null $engine */
        $engine = Scout::$plugin->getSettings()->getEngines()->first(fn (Engine $engine) => $engine->scoutIndex->indexName === $this->indexName);

        $engine?->import(function (int $updated, int $total) {
            $this->setProgress((int) min(100, $updated / max($total, 1) * 100));
        });
    }

    protected function defaultDescription(): string
    {
        return sprintf('Indexing element(s) in “%s”', $this->indexName);
    }
}
