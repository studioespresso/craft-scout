<?php

namespace rias\scout\jobs;

use CraftCms\Cms\Element\Element;
use CraftCms\Cms\Element\Queries\ElementQuery;
use CraftCms\Cms\Queue\Job;
use Illuminate\Support\Arr;
use rias\scout\behaviors\SearchableBehavior;
use rias\scout\engines\Engine;
use rias\scout\Scout;
use rias\scout\ScoutIndex;

class MakeSearchable extends Job
{
    public function __construct(
        public int $id,
        public ?int $siteId,
        public string $indexName,
        public bool $propagate = true,
    ) {
        parent::__construct();
        $this->timeout = Scout::$plugin->getSettings()->ttr;
    }

    public function handle(): void
    {
        $element = $this->findElement(enabledOnly: true);
        if ($element) {
            // Enabled element found
            $this->getEngine()->update($element);

            if ($this->propagate) {
                SearchableBehavior::of($element)->searchableRelations();
            }

            return;
        }

        // Element not found, checking if it was disabled and needs to be de-indexed.
        $element = $this->findElement(enabledOnly: false);
        if ($element && ! SearchableBehavior::of($element)->shouldBeSearchable()) {
            SearchableBehavior::of($element)->unsearchable();
        }
    }

    protected function defaultDescription(): string
    {
        $element = $this->getIndex() ? $this->findElement(enabledOnly: false) : null;
        if (! $element) {
            return '';
        }

        return sprintf('Indexing “%s” in “%s”', $element->title ?? $element->id, $this->indexName);
    }

    /**
     * Looks the element up by ID instead of storing it on the job, which would serialize the whole element.
     */
    private function findElement(bool $enabledOnly): ?Element
    {
        foreach (Arr::wrap($this->getIndex()?->criteria) as $criteria) {
            /** @var ElementQuery $query Cloned: Craft 6 element queries can't be reused once they have run */
            $query = (clone $criteria)->id($this->id)->siteId($this->siteId);
            if (! $enabledOnly) {
                $query->status(null);
            }
            $element = $query->one();
            if ($element instanceof Element) {
                return $element;
            }
        }

        return null;
    }

    protected function getEngine(): Engine
    {
        return Scout::$plugin->getSettings()->getEngine($this->getIndex());
    }

    protected function getIndex(): ?ScoutIndex
    {
        return Scout::$plugin->getSettings()->getIndices()->first(fn (ScoutIndex $scoutIndex) => $scoutIndex->indexName === $this->indexName);
    }
}
