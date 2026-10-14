<?php

/*
 * Config scout.php
 *
 * This file exists only as a template for the Scout settings.
 * It does nothing on its own.
 *
 * Don't edit this file, instead copy it to 'config/craft/scout.php' (or run
 * `php artisan vendor:publish --tag=scout`) and make your changes there to
 * override default settings. Use env() for values that differ per environment.
 *
 * Index definitions contain closures, so `php artisan config:cache` can't be used.
 */

return [
    /*
     * Scout listens to numerous Element events to keep them updated in
     * their respective indices. You can disable these and update
     * your indices manually using the commands.
     */
    'sync' => true,

    /*
     * By default Scout handles all indexing in a queued job, you can disable
     * this so the indices are updated as soon as the elements are updated
     */
    'queue' => true,

    /*
     * If queue is enabled, the number of seconds Scout's jobs may run before timing out.
     */
    'ttr' => 300,

    /*
     * Ignored since Scout 6: Laravel queues have no job priority.
     */
    'priority' => 1024,

    /*
     * The connection timeout (in seconds), increase this only if necessary
     */
    'connect_timeout' => 1,

    /*
     * The batch size Scout uses when importing a large amount of elements
     */
    'batch_size' => 1000,

    /*
     * The Algolia Application ID, this id can be found in your Algolia Account
     * https://www.algolia.com/api-keys. This id is used to update records.
     */
    'application_id' => '$ALGOLIA_APPLICATION_ID',

    /*
     * The Algolia Admin API key, this key can be found in your Algolia Account
     * https://www.algolia.com/api-keys. This key is used to update records.
     */
    'admin_api_key' => '$ALGOLIA_ADMIN_API_KEY',

    /*
     * The Algolia search API key, this key can be found in your Algolia Account
     * https://www.algolia.com/api-keys. This search key is not used in Scout
     * but can be used through the Scout variable in your template files.
     */
    'search_api_key' => '$ALGOLIA_SEARCH_API_KEY', // optional

    /*
     * A collection of indices that Scout should sync to, these can be configured
     * by using the \rias\scout\ScoutIndex::create('IndexName') command. Each
     * index should define an ElementType, criteria and a transformer.
     */
    'indices' => [],

    /**
     * Elements can create multiple records by using `splitElementsOn()`,
     * which split the element on specified array values. If the array has just one item,
     * no splitting occurs. The legacy and default behavior is to simply use the
     * original, unchanged record, which means the value is still wrapped in an array.
     * Make this false to use the single item itself.
     */
    'useOriginalRecordIfSplitValueIsArrayOfOne' => true,

    /**
     * The element types to look for when indexRelations is enabled.
     * By default, all Craft elements are checked for relations.
     * Use this to avoid unnecessary queries to Elements that aren't
     * used by your indices or to check custom Elements that may be
     * related to your indices
     */
    'relatedElementTypes' => [],
];
