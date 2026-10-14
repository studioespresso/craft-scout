<?php

namespace rias\scout\jobs;

use CraftCms\Cms\Element\Element;
use CraftCms\Cms\Queue\Job;
use CraftCms\Cms\Support\Facades\Elements;
use rias\scout\behaviors\SearchableBehavior;
use rias\scout\Scout;

class IndexElement extends Job
{
    public function __construct(public int $id = 0, public ?int $siteId = null)
    {
        parent::__construct();
        $this->timeout = Scout::$plugin->getSettings()->ttr;
    }

    public function handle(): void
    {
        $element = Elements::getElementById($this->id, null, $this->siteId);

        if (! $element instanceof Element) {
            return;
        }

        SearchableBehavior::of($element)->searchable();

        // Only process the related elements if Scout is directed to
        if (! Scout::$plugin->getSettings()->indexRelations) {
            return;
        }

        SearchableBehavior::of($element)->getRelatedElements()->each(function (Element $relatedElement) {
            SearchableBehavior::of($relatedElement)->searchable(false);
        });
    }

    protected function defaultDescription(): string
    {
        return 'Indexing element';
    }
}
