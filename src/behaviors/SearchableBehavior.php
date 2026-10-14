<?php

namespace rias\scout\behaviors;

use CraftCms\Cms\Asset\Elements\Asset;
use CraftCms\Cms\Element\Element;
use CraftCms\Cms\Element\ElementHelper;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Support\Facades\Plugins;
use CraftCms\Cms\User\Elements\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use League\Fractal\Manager;
use League\Fractal\Resource\Item;
use rias\scout\engines\Engine;
use rias\scout\events\ShouldBeSearchableEvent;
use rias\scout\jobs\MakeSearchable;
use rias\scout\Scout;
use rias\scout\ScoutIndex;
use rias\scout\serializer\AlgoliaSerializer;

/**
 * Scout's element methods (`entry.searchable()`, `entry.shouldBeSearchable()`…). Craft 6 has no behaviors, so
 * [[register()]] adds each public method as an `Element` macro that calls it on a wrapper around the element.
 */
class SearchableBehavior
{
    private const METHODS = [
        'validatesCriteria',
        'getIndices',
        'searchableUsing',
        'searchable',
        'unsearchable',
        'toSearchableArray',
        'searchableRelations',
        'getRelatedElements',
        'shouldBeSearchable',
    ];

    public function __construct(public Element $owner) {}

    /**
     * Typed access to the macros, for code (and static analysis) that knows nothing about them.
     */
    public static function of(Element $element): self
    {
        return new self($element);
    }

    public static function register(): void
    {
        foreach (self::METHODS as $method) {
            Element::macro($method, function (...$args) use ($method) {
                /** @var Element $this */
                return (new SearchableBehavior($this))->$method(...$args);
            });
        }
    }

    public function validatesCriteria(ScoutIndex $scoutIndex): bool
    {
        foreach (Arr::wrap($scoutIndex->criteria) as $query) {
            if ((clone $query)->id($this->owner->id)->exists()) {
                return true;
            }
        }

        return false;
    }

    public function getIndices(): Collection
    {
        $class = $this->owner::class;

        return Scout::$plugin
            ->getSettings()
            ->getIndices()
            ->filter(function (ScoutIndex $scoutIndex) use ($class) {
                if ($scoutIndex->replicaIndex) {
                    return false;
                }

                $criteriaSiteIds = collect(Arr::wrap($scoutIndex->criteria))
                    ->map(fn ($criteria) => Arr::wrap($criteria->siteId))
                    ->flatten()->unique()->values()->toArray();

                $siteIds = array_map(fn ($siteId) => (int) $siteId, $criteriaSiteIds);

                return in_array($class, Arr::wrap($scoutIndex->getElementType()), true)
                    && ($criteriaSiteIds[0] === '*' || in_array((int) $this->owner->siteId, $siteIds, true));
            });
    }

    public function searchableUsing(): Collection
    {
        return $this->getIndices()->map(function (ScoutIndex $scoutIndex) {
            return Scout::$plugin->getSettings()->getEngine($scoutIndex);
        });
    }

    public function searchable(bool $propagate = true): void
    {
        if (! $this->shouldBeSearchable()) {
            return;
        }

        $this->searchableUsing()->each(function (Engine $engine) use ($propagate) {
            if (! $this->validatesCriteria($engine->scoutIndex)) {
                $engine->delete($this->owner);

                return;
            }

            if (Scout::$plugin->getSettings()->getQueue()) {
                MakeSearchable::dispatch($this->owner->id, $this->owner->siteId, $engine->scoutIndex->indexName, $propagate);

                return;
            }

            if ($propagate) {
                $this->searchableRelations();
            }

            $engine->update($this->owner);
        });
    }

    public function unsearchable(): void
    {
        if (! Scout::$plugin->getSettings()->sync) {
            return;
        }

        $this->searchableUsing()->each->delete($this->owner);
    }

    public function toSearchableArray(ScoutIndex $scoutIndex): array
    {
        return (new Manager)
            ->setSerializer(new AlgoliaSerializer)
            ->createData(new Item($this->owner, $scoutIndex->getTransformer()))
            ->toArray() ?? [];
    }

    public function searchableRelations(): void
    {
        if (! Scout::$plugin->getSettings()->indexRelations) {
            return;
        }

        $this->getRelatedElements()->each(function (Element $relatedElement) {
            SearchableBehavior::of($relatedElement)->searchable(false);
        });
    }

    public function getRelatedElements(): Collection
    {
        $settings = Scout::$plugin->getSettings();

        if (! $settings->sync) {
            return new Collection;
        }

        $types = $settings->relatedElementTypes ?: [
            Asset::class,
            Entry::class,
            User::class,
            ...self::legacyElementTypes(),
            ...(Plugins::isPluginEnabled('commerce') ? ['craft\commerce\elements\Product', 'craft\commerce\elements\Variant'] : []),
        ];

        return Collection::make($types)
            ->filter(fn (string $className) => class_exists($className))
            ->flatMap(fn (string $className) => $className::find()->relatedTo($this->owner)->site('*')->all())
            ->values();
    }

    /**
     * Categories, tags and global sets come from the Yii2 adapter, and only have tables after its
     * `add-…-support` commands ran.
     *
     * @return string[]
     */
    private static function legacyElementTypes(): array
    {
        return once(fn () => array_keys(array_filter([
            'craft\elements\Category' => 'categories',
            'craft\elements\Tag' => 'tags',
            'craft\elements\GlobalSet' => 'globalsets',
        ], fn (string $table, string $class) => class_exists($class) && Schema::hasTable($table), ARRAY_FILTER_USE_BOTH)));
    }

    public function shouldBeSearchable(): bool
    {
        if (! Scout::$plugin->getSettings()->sync) {
            return false;
        }

        if ($this->owner->propagating && ! Scout::$plugin->getSettings()->allowPropagation) {
            return false;
        }

        if (ElementHelper::isDraftOrRevision($this->owner)) {
            return false;
        }

        event($event = new ShouldBeSearchableEvent($this->owner));

        return $event->shouldBeSearchable;
    }
}
