# Scout for Craft CMS

Craft Scout provides a simple solution for adding full-text search to your entries. Scout will automatically keep your search indices in sync with your entries.

![Scout](https://www.studioespresso.co/assets/Scout-Github-Banner.png)

## Requirements

Version 7.x requires Craft CMS 6 (which runs on Laravel) and PHP 8.5. For Craft 5, use version 6.x.

## Installation

Open your terminal and go to your Craft project:

```bash
# go to the project directory
cd /path/to/my-craft-project.dev

# tell Composer to install the plugin
composer require studioespresso/craft-scout:^7.0@beta

# tell Craft to install the plugin
php craft plugin:install scout
```

## Setup

To define your indices, copy the [scout.php](config/scout.php) file to `config/craft/scout.php` (or run `php artisan vendor:publish --tag=scout`). Values set there override the plugin settings in the control panel.

> [!NOTE]
> Index definitions contain closures and element queries, so a project using Scout can't run `php artisan config:cache`.

```php
<?php

return [
    /*
     * Scout listens to numerous Element events to keep them updated in
     * their respective indices. You can disable these and update
     * your indices manually using the commands.
     */
    'sync' => true,

    /*
     * 
     * @depcretio
     * By default Scout handles all indexing in a queued job, you can disable
     * this so the indices are updated as soon as the elements are updated
     * 
     * Disabling the `queue` option will no longer be supported in the next version of Scout
     * 
     */
    'queue' => true,

    /*
     * The connection timeout (in seconds), increase this only if necessary
     */
    'connect_timeout' => 1,

    /*
     * The batch size Scout uses when importing a large amount of elements
     */
    'batch_size' => 1000,
    
    /*
     * By default Scout will index elements related to the element being save (that are in the same index). 
     * Disabling this can improve performance on larger sites that have lots of relations.
     */
    'indexRelations' => true,
    
    /**
     * The element types to look for when indexRelations is enabled.
     * By default, all Craft elements are checked for relations.
     * Use this to avoid unnecessary queries to Elements that aren't
     * used by your indices or to check custom Elements that may be
     * related to your indices
     */
    'relatedElementTypes' => [],

    /*
     * The Algolia Application ID, this id can be found in your Algolia Account
     * https://www.algolia.com/api-keys. This id is used to update records.
     */
    'application_id' => '$ALGOLIA_APPLICATION_ID',

    /*
     * The Algolia Admin API key, this key can be found in your Algolia Account
     * https://www.algolia.com/api-keys. This key is used to update records.
     */
    'admin_api_key'  => '$ALGOLIA_ADMIN_API_KEY',

    /*
     * The Algolia search API key, this key can be found in your Algolia Account
     * https://www.algolia.com/api-keys. This search key is not used in Scout
     * but can be used through the Scout variable in your template files.
     */
    'search_api_key' => '$ALGOLIA_SEARCH_API_KEY', //optional
    
    /*
     * A collection of indices that Scout should sync to, these can be configured
     * by using the \rias\scout\ScoutIndex::create('IndexName') command. Each
     * index should define an ElementType, criteria and a transformer.
     */
    'indices'       => [],
];
```

### Example Index Configuration

```php
<?php

return [
    'indices'       => [
        \rias\scout\ScoutIndex::create('Blog')
            // Scout uses this by default, so this is optional
            ->elementType(\CraftCms\Cms\Entry\Elements\Entry::class)
            // If you don't define a siteId, the primary site is used
            ->criteria(function (\CraftCms\Cms\Element\Queries\EntryQuery $query) {
                return $query->section('blog');
            })
            /*
             * The element gets passed into the transform function, you can omit this
             * and Scout will use the \rias\scout\ElementTransformer class instead
            */
            ->transformer(function (\CraftCms\Cms\Entry\Elements\Entry $entry) {
                return [
                    'title' => $entry->title,
                    'body' => $entry->body,
                ];
            })
            /*
             * You can use this to define index settings that get synced when you call
             * the php craft scout/settings/update console command. This way you can
             * keep your index settings in source control. The IndexSettings
             * object provides autocompletion for all Algolia's settings
            */
            ->indexSettings(
                \rias\scout\IndexSettings::create()
                    ->minWordSizefor1Typo(4)
            )
    ],
];
```

#### `->elementType(string $class)`
The element type that this index contains, by default Scout uses `CraftCms\Cms\Entry\Elements\Entry::class`. Craft 5 class names like `craft\elements\Entry` still work (Craft 6 aliases them).

Craft's default element type classes are:

- `CraftCms\Cms\Asset\Elements\Asset`
- `CraftCms\Cms\Entry\Elements\Entry`
- `CraftCms\Cms\User\Elements\User`
- `CraftCms\Cms\Address\Elements\Address`

Categories, tags and global sets (`craft\elements\Category`…) are available when the Yii2 adapter's support for them is enabled.

#### `->criteria(callable $query)`
This function accepts an `ElementQuery` and should also return an `ElementQuery`

```php
->criteria(function (ElementQuery $query) {
    return $query->section('blog');
});
```

#### `->transformer(callable|string|array|TransformerAbstract $transformer)`
The [transformer](http://fractal.thephpleague.com/transformers/) that should be used to define the data that should be sent to Algolia for each element. If you don’t set this, the default transformer will be used, which includes all of the element’s direct attribute values, but no custom field values.

```php
// Can be set to a function
->transformer(function(\CraftCms\Cms\Entry\Elements\Entry $entry) {
    return [
        'title' => $entry->title,
        'id' => $entry->id,
        'url' => $entry->url,
    ];
}),

// Or a string/array that defines a Transformer class configuration
->transformer('MyTransformerClassName'),

// Or a Transformer class instance
->transformer(new MyTransformerClassName()),

```
Your custom transformer class would look something like this:
```php
<?php

use CraftCms\Cms\Entry\Elements\Entry;
use League\Fractal\TransformerAbstract;

class MyTransformerClassName extends TransformerAbstract
{
    public function transform(Entry $entry)
    {
        return [
            // ...
        ];
    }
}
```

#### `->splitElementsOn(array $keys)`
[For long documents](https://www.algolia.com/doc/guides/sending-and-managing-data/prepare-your-data/how-to/indexing-long-documents/) it is advised to divide the element into multiple rows to keep each row within row data size. This can be done using `splitElementsOn()`.
> Make sure to return an array in your transformer for these keys.

```php
->splitElementsOn([
    'summary',
    'matrixFieldHandle'
])
```

> *Important* - `distinctID` (available after indexing) must be set up as an attribute for faceting for deletion of objects to work when using splitElementsOn.

#### `->indexSettings(IndexSettings $settings)`

You can use this to define index settings that get synced when you call the `php craft scout/settings/update` console command. 
This way you can keep your index settings in source control. 
The IndexSettings object provides autocompletion for all Algolia's settings

> [!NOTE]  
> Note that settings are not synced automatically, but only when the `php craft scout/settings/update` console command is run.

```php
->indexSettings(
    \rias\scout\IndexSettings::create()
        ->minWordSizefor1Typo(4)
)
```

### Replicas

Replicas can be created with the `replicas` function on `IndexSettings`. To configure replicas, include them in the `indices` array and set their `replicaIndex` to `true` so that they are not included in any syncing operations.

Replica indices can have their configuration updated using the `php craft scout/settings/update` console command.

```php
<?php

return [
    'indices' => [
        \rias\scout\ScoutIndex::create('Products')
            // ...
            ->indexSettings(
                \rias\scout\IndexSettings::create()
                    ->minWordSizefor1Typo(4)
                    ->replicas(['virtual(Products_desc)'])
            )
    ],
    [
        \rias\scout\ScoutIndex::create('Products_desc')
            ->replicaIndex(true)
            ->indexSettings(IndexSettings::create()->customRanking(['desc(price)'])),
    ],
];
```

## Twig variables
You can access the Algolia settings set in your config file through the following Twig variables.

```twig
{{ craft.scout.pluginName }}
{{ craft.scout.algoliaApplicationId }}
{{ craft.scout.algoliaAdminApiKey }}
{{ craft.scout.algoliaSearchApiKey }}
```

## Console commands
Scout provides console commands for managing your indices. They're available as `scout:index:import` etc. (also through `php artisan`); the Craft 5 names like `scout/index/import` still work.

### Importing
To import one or all indices you can run the following console command

```
php craft scout/index/import <indexName?>
```

The `indexName` argument is not required, all your mappings will be imported when you omit it.

### Flushing/Clearing
Clearing an index is as easy as running a command in your console.

```
php craft scout/index/flush <indexName?>
```

As with the import command, `indexName` is not required.

When flushing, Scout will ask you to confirm that you really want to clear all the data in your index. You can bypass the confirmation by appending a `--force` flag.

### Refreshing
Does a flush/clear first and then imports the index again.

```
php craft scout/index/refresh <indexName?>
```

## Skipping an Element

You can omit an element from being indexed by returning an **empty array** from the `transform` method:

```php
ScoutIndex::create()
    ->transform(function (Entry $entry) {
        // Check if entry is valid for indexing
        $isValid = yourCustomValidation($entry);
        
        // If entry fails validation, return empty array
        if (! $isValid) {
            return [];
        }
    
        // Return normal data attributes
        return [
            'name' => $entry->title,
            ...
            'lorem' => $entry->lorem,
            'ipsum' => $entry->ipsum,
        ];
    });
```

## Events

### ShouldBeSearchableEvent

This event allows you to customize which elements or element types get checked on save (or more specifically, every time `shouldBeSearchable()` is called on an element).

```php
use Illuminate\Support\Facades\Event;
use rias\scout\events\ShouldBeSearchableEvent;

Event::listen(function (ShouldBeSearchableEvent $event) {
    $event->shouldBeSearchable = false;
});
```

The event has a properties: 
- $element (the element being saved)
- $shouldBeSearchable (wether or not the element should be searchable, defaults to `true`)

An example use-case for this would be to check the type of the element that's being saved and settings `shouldBeSearchable` to `false` when it's a nested entry.

### AfterIndexImport

This event runs at the end of every index import (the `ImportIndex` queue job, `scout:index:import` and the utility's Import/Refresh buttons), when every item has been processed.

```php
use Illuminate\Support\Facades\Event;
use rias\scout\events\AfterIndexImport;

Event::listen(function (AfterIndexImport $event) {
    // Your code here
});
```

The event has one property:
- $indexName (the name of the index that just finished importing

An example use-case for this would be to keep a log or dateLastImported if you're running imports on a schedule.


---

## Development

```bash
composer install
composer test    # PHPUnit: unit tests, plus feature tests on a real Craft install (in-memory SQLite, Craft's PluginTestCase)
composer ci      # Pint + Larastan
```

The feature tests use `tests/Support/FakeEngine` (records engine calls in the cache) and `FakeSearchClient` (an in-memory Algolia client). `CRAFT_EPHEMERAL` is set in `phpunit.xml.dist` so Craft doesn't write project config YAML into the testbench app between runs.

## Upgrading to 7.x (Craft 6)

- Move `config/scout.php` to `config/craft/scout.php`. Craft 5's per-environment format (`'*'`, `'production'` keys) isn't supported: use `env()`. `$ENV_VAR` strings for the Algolia keys still work.
- Events are Laravel events now: `Event::listen(ShouldBeSearchableEvent::class, …)` instead of `Event::on(SearchableBehavior::class, SearchableBehavior::EVENT_SHOULD_BE_SEARCHABLE, …)`, and `Event::listen(AfterIndexImport::class, …)` instead of `ImportIndex::EVENT_AFTER_INDEX_IMPORT`.
- Craft 6 has no behaviors: `entry.searchable()`, `entry.shouldBeSearchable()` and the other Scout methods are element macros, so they keep working. In PHP code that needs types, use `SearchableBehavior::of($element)->searchable()`.
- The `priority` setting is ignored; `ttr` sets the jobs' timeout.
- Element queries in your index criteria can't be reused once they've run in Craft 6. If your own code runs a `$scoutIndex->criteria` query, `clone` it first.

## Upgrading from 1.x

The configuration has changed from how Scout v1 did its configuration. Please see the [setup](#setup) section below on how to configure Scout.

The following changes are the most notable:
- The `mappings` configuration key has been changed to `indices` and there is a new way to configure the indices
- The `criteria` is now a callable that returns an `ElementQuery`. Every Index should define a `siteId` in the criteria, otherwise the primary site is chosen.
- New `queue` and `batch` options added to the settings
- Old confuguration keys on the mappings have been replaced by functions on the `rias\scout\ScoutIndex` object.

----

Brought to you by [Studio Espresso](https://www.studioespresso.dev/) and [Rias](https://rias.be)
