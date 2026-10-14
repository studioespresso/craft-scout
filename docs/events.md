---
title: Events
---
# Events

## ShouldBeSearchableEvent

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

## AfterIndexImport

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
