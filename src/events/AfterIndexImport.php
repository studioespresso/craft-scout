<?php

namespace rias\scout\events;

/**
 * Dispatched at the end of an index import, after every element has been imported.
 */
class AfterIndexImport
{
    public function __construct(
        /** The index that has been imported */
        public string $indexName,
    ) {}
}
