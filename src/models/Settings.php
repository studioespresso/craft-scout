<?php

namespace rias\scout\models;

use CraftCms\Cms\Plugin\PluginSettings;
use CraftCms\Cms\Support\Env;
use CraftCms\Cms\Support\Facades\Deprecator;
use Exception;
use Illuminate\Support\Collection;
use rias\scout\engines\AlgoliaEngine;
use rias\scout\engines\Engine;
use rias\scout\ScoutIndex;

class Settings extends PluginSettings
{
    public string $pluginName = 'Scout';

    public bool $sync = true;

    public bool $indexRelations = true;

    public bool $queue = true;

    public int $ttr = 300;

    /** @var int Ignored: Laravel queues have no job priority */
    public int $priority = 1024;

    /** @var string */
    public $engine = AlgoliaEngine::class;

    /** @var ScoutIndex[] */
    public array $indices = [];

    /* @var string */
    public string $application_id = '';

    /* @var string */
    public string $admin_api_key = '';

    /* @var string */
    public string $search_api_key = '';

    /* @var int */
    public int $connect_timeout = 1;

    /* @var int */
    public int $batch_size = 1000;

    public bool $useOriginalRecordIfSplitValueIsArrayOfOne = true;

    /** @var string[] An array of ::class strings */
    public array $relatedElementTypes = [];

    public bool $allowPropagation = false;

    /**
     * Indices hold closures and element queries, and only come from the config file: never store them.
     */
    public function validationData(): array
    {
        $data = parent::validationData();
        unset($data['indices']);

        return $data;
    }

    public function getRules(): array
    {
        return [
            'connect_timeout' => ['required', 'integer'],
            'batch_size' => ['integer', 'min:1'],
            'ttr' => ['integer'],
            'priority' => ['integer'],
            'sync' => ['boolean'],
            'queue' => ['boolean'],
            'useOriginalRecordIfSplitValueIsArrayOfOne' => ['boolean'],
            'application_id' => ['required', 'string'],
            'admin_api_key' => ['required', 'string'],
            'search_api_key' => ['nullable', 'string'],
        ];
    }

    public function getQueue(): bool
    {
        if (! $this->queue) {
            Deprecator::log(__CLASS__.'queue', 'Disabling the `queue` option will no longer be supported in the next version of Scout');
        }

        return $this->queue;
    }

    public function getIndices(): Collection
    {
        return new Collection($this->indices);
    }

    public function getEngines(): Collection
    {
        return $this->getIndices()->map(function (ScoutIndex $scoutIndex) {
            return $this->getEngine($scoutIndex);
        });
    }

    public function getEngine(ScoutIndex $scoutIndex): Engine
    {
        $engine = app()->make($this->engine, ['scoutIndex' => $scoutIndex]);

        if (! $engine instanceof Engine) {
            throw new Exception("Invalid engine {$this->engine}, must implement ".Engine::class);
        }

        return $engine;
    }

    public function getApplicationId(): string
    {
        return (string) Env::parse($this->application_id);
    }

    public function getAdminApiKey(): string
    {
        return (string) Env::parse($this->admin_api_key);
    }

    public function getSearchApiKey(): string
    {
        return (string) Env::parse($this->search_api_key);
    }
}
