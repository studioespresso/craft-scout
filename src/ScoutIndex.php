<?php

namespace rias\scout;

use CraftCms\Cms\Element\Element;
use CraftCms\Cms\Element\Queries\ElementQuery;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Support\Facades\Sites;
use Exception;
use Illuminate\Support\Arr;
use League\Fractal\TransformerAbstract;

/**
 * @property-read ElementQuery|ElementQuery[] $criteria
 */
class ScoutIndex
{
    /** @var string */
    public $indexName;

    /** @var IndexSettings */
    public $indexSettings;

    /** @var class-string */
    public $elementType = Entry::class;

    /** @var bool */
    public $enforceElementType = true;

    /** @var callable|string|array|TransformerAbstract */
    public $transformer;

    /** @var array */
    public $splitElementsOn = [];

    /** @var bool */
    public $replicaIndex = false;

    /** @var callable|ElementQuery|ElementQuery[] */
    private $criteria;

    /** @var callable|null Deferred element-query callback set via getElements() */
    private $elements;

    public function __construct(string $indexName)
    {
        $this->indexName = $indexName;
    }

    /**
     * `$scoutIndex->criteria`, kept from Craft 5 (Yii objects exposed getters as properties).
     */
    public function __get(string $name): mixed
    {
        if ($name === 'criteria') {
            return $this->getCriteria();
        }

        throw new Exception('Getting unknown property: '.self::class.'::'.$name);
    }

    public function __isset(string $name): bool
    {
        return $name === 'criteria';
    }

    public static function create(string $indexName): self
    {
        return new self($indexName);
    }

    public function elementType(string $class): self
    {
        // Legacy aliases (`craft\elements\Entry`) only exist once the Yii2 adapter has booted, after config files load
        if (class_exists($class) && ! is_subclass_of($class, Element::class)) {
            throw new Exception("Invalid Element Type {$class}");
        }

        $this->elementType = $class;

        return $this;
    }

    /**
     * @throws Exception
     */
    /**
     * Stores the callable that returns the element queries to index. It's called lazily (see [[resolveElements()]]),
     * not while the config file is read: Craft hasn't booted then, so site lookups would fail.
     */
    public function getElements(callable $getElements): self
    {
        $this->enforceElementType = false;
        $this->elements = $getElements;

        return $this;
    }

    /**
     * @return ElementQuery[]
     *
     * @throws Exception
     */
    private function resolveElements(): array
    {
        $elementQueries = call_user_func($this->elements);

        if ($elementQueries instanceof ElementQuery) {
            $elementQueries = [$elementQueries];
        }

        // loop through $elementQueries and check that they are all ElementQuery objects
        foreach ($elementQueries as $elementQuery) {
            if (! $elementQuery instanceof ElementQuery) {
                throw new Exception('You must return a valid ElementQuery or array of ElementQuery objects from the getElements function.');
            }

            if (is_null($elementQuery->siteId)) {
                $elementQuery->siteId = Sites::getPrimarySite()->id;
            }
        }

        $this->elements = null;

        return $this->criteria = $elementQueries;
    }

    public function criteria(callable $criteria): self
    {
        $this->criteria = $criteria;

        return $this;
    }

    public function getElementType(): string|array
    {
        if ($this->enforceElementType) {
            return Scout::className($this->elementType);
        }

        $criteria = $this->getCriteria();

        if (is_array($criteria)) {
            return collect($criteria)
                ->map(fn (ElementQuery $criteria) => Arr::wrap($criteria->elementType))
                ->flatten()->map(fn (string $class) => Scout::className($class))->unique()->values()->toArray();
        }

        return Scout::className($this->elementType);
    }

    /**
     * Leverage magic method calling to get the $criteria property, allowing
     * lazy calling the Criteria callable.
     *
     * Don't run or change the returned queries directly: Craft 6 element queries can't be reused once they have
     * run. Clone them first.
     */
    public function getCriteria(): ElementQuery|array
    {
        if (isset($this->elements)) {
            return $this->resolveElements();
        }

        if (! isset($this->criteria)) {
            $this->criteria = $this->elementType::find();
            $this->criteria->siteId = '*';

            return $this->criteria;
        }

        if (is_callable($this->criteria)) {
            $elementQuery = call_user_func(
                $this->criteria,
                $this->elementType::find()
            );

            if (! $elementQuery instanceof ElementQuery) {
                throw new Exception('You must return a valid ElementQuery from the criteria function.');
            }

            if (is_null($elementQuery->siteId)) {
                $elementQuery->siteId = '*';
            }

            $this->criteria = $elementQuery;
        }

        return $this->criteria;
    }

    /*
     * @param $transformer callable|string|array|TransformerAbstract
     */
    public function transformer($transformer): self
    {
        $this->transformer = $transformer;

        return $this;
    }

    public function splitElementsOn(array $splitElementsOn): self
    {
        $this->splitElementsOn = $splitElementsOn;

        return $this;
    }

    /**
     * @return callable|TransformerAbstract|object
     */
    public function getTransformer()
    {
        if (is_null($this->transformer)) {
            $this->transformer = new ElementTransformer;
        }

        if (is_callable($this->transformer) || $this->transformer instanceof TransformerAbstract) {
            return $this->transformer;
        }

        return is_array($this->transformer)
            ? app()->make($this->transformer['class'], array_diff_key($this->transformer, ['class' => true]))
            : app()->make($this->transformer);
    }

    public function indexSettings(IndexSettings $indexSettings): self
    {
        $this->indexSettings = $indexSettings;

        return $this;
    }

    /**
     * @param  bool  $replicaIndex  Whether to mark this index as a replica index and skip syncing.
     * @return $this
     */
    public function replicaIndex(bool $replicaIndex): self
    {
        $this->replicaIndex = $replicaIndex;

        return $this;
    }
}
