<?php

namespace rias\scout\events;

use CraftCms\Cms\Element\Element;

/**
 * Dispatched when Scout checks whether an element should be indexed. Set `shouldBeSearchable` to false to keep
 * certain elements or element types out of the indices:
 *
 * ```php
 * Event::listen(ShouldBeSearchableEvent::class, function (ShouldBeSearchableEvent $event) { … });
 * ```
 */
class ShouldBeSearchableEvent
{
    public function __construct(
        /** Element that is being saved. */
        public Element $element,
        /** Whether or not the element should be marked as searchable. */
        public bool $shouldBeSearchable = true,
    ) {}
}
