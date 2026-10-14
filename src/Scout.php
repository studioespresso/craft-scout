<?php

namespace rias\scout;

use Algolia\AlgoliaSearch\Api\SearchClient;
use Algolia\AlgoliaSearch\Configuration\SearchConfig;
use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Cms\Element\Element;
use CraftCms\Cms\Element\ElementHelper;
use CraftCms\Cms\Element\Events\ElementDeleted;
use CraftCms\Cms\Element\Events\ElementDeleting;
use CraftCms\Cms\Element\Events\ElementRestored;
use CraftCms\Cms\Element\Events\ElementSaved;
use CraftCms\Cms\Element\Events\ElementSlugAndUriUpdated;
use CraftCms\Cms\Form\Controls\Lightswitch;
use CraftCms\Cms\Form\Controls\Number;
use CraftCms\Cms\Form\Controls\Text;
use CraftCms\Cms\Form\Enums\ControlMode;
use CraftCms\Cms\Form\Form;
use CraftCms\Cms\Form\FormContext;
use CraftCms\Cms\Form\Nodes\Field;
use CraftCms\Cms\Plugin\Plugin;
use CraftCms\Cms\Plugin\PluginSettings;
use CraftCms\Cms\Twig\Variables\CraftVariable;
use Exception;
use Illuminate\Support\Facades\Event;
use rias\scout\behaviors\SearchableBehavior;
use rias\scout\console\DumpSettingsCommand;
use rias\scout\console\FlushIndexCommand;
use rias\scout\console\ImportIndexCommand;
use rias\scout\console\RefreshIndexCommand;
use rias\scout\console\UpdateSettingsCommand;
use rias\scout\events\ShouldBeSearchableEvent;
use rias\scout\jobs\DeindexElement;
use rias\scout\jobs\IndexElement;
use rias\scout\models\Settings;
use rias\scout\utilities\ScoutUtility;
use rias\scout\variables\ScoutVariable;
use WeakMap;

use function CraftCms\Cms\t;

/**
 * @method Settings getSettings()
 */
class Scout extends Plugin
{
    public const EDITION_STANDARD = 'standard';

    public const EDITION_PRO = 'pro';

    public static function editions(): array
    {
        return [
            self::EDITION_STANDARD,
            self::EDITION_PRO,
        ];
    }

    public static Scout $plugin;

    public bool $hasCpSettings = true;

    protected array $commands = [
        FlushIndexCommand::class,
        ImportIndexCommand::class,
        RefreshIndexCommand::class,
        UpdateSettingsCommand::class,
        DumpSettingsCommand::class,
    ];

    protected array $utilities = [
        ScoutUtility::class,
    ];

    public function boot(): void
    {
        self::$plugin = $this;

        $this->app->singleton(SearchClient::class, function () {
            $settings = $this->getSettings();

            // The v4 client validates the credentials when the config is created and throws if either is empty.
            // The client is injected into every engine, so resolving an engine on a site that hasn't configured
            // Algolia yet (or uses a custom engine) would throw before any request is made. Placeholders let the
            // client be constructed; an actual API call still fails.
            $config = SearchConfig::create(
                $settings->getApplicationId() ?: 'scout-application-id-not-configured',
                $settings->getAdminApiKey() ?: 'scout-admin-api-key-not-configured'
            );

            $config->setConnectTimeout($settings->connect_timeout);

            return SearchClient::createWithConfig($config);
        });

        $this->validateConfig();
        SearchableBehavior::register();
        CraftVariable::macro('scout', fn () => new ScoutVariable);
        $this->registerEventHandlers();
    }

    protected static function createSettings(): ?PluginSettings
    {
        return new Settings;
    }

    public function settingsForm(FormContext $context = new FormContext): ?Form
    {
        $overrides = array_keys((array) config('craft.scout', []));
        $field = function (string $label, string $instructions, Text|Number|Lightswitch $control) use ($overrides) {
            $overridden = in_array($control->path(), $overrides, true);

            return Field::make(t($label, category: 'scout'), $control->mode($overridden ? ControlMode::ReadOnly : ControlMode::Editable))
                ->instructions(t($instructions, category: 'scout'))
                ->warning($overridden ? t('This is being overridden by the `{setting}` setting in `config/craft/scout.php`.', ['setting' => $control->path()], 'scout') : null);
        };

        return Form::make([
            $field('Sync', 'Should Scout sync its indices automatically', Lightswitch::make('sync')),
            $field('Queue', 'Should Scout use a queue for syncing', Lightswitch::make('queue')),
            $field('Connection timeout', 'The connection timeout to Algolia in seconds', Number::make('connect_timeout')->min(1)),
            $field('Batch size', 'This is used when running an import on a full index.', Number::make('batch_size')->min(1)),
            $field('Application ID', 'The Algolia Application ID can be found in your [Algolia Account](https://www.algolia.com/api-keys). Can be an environment variable, like `$ALGOLIA_APPLICATION_ID`.', Text::make('application_id')),
            $field('Admin API Key', 'The Algolia Admin API Key can be found in your [Algolia Account](https://www.algolia.com/api-keys). Can be an environment variable, like `$ALGOLIA_ADMIN_API_KEY`.', Text::make('admin_api_key')),
            $field('Search API Key', 'The Algolia Search API Key can be found in your [Algolia Account](https://www.algolia.com/api-keys). Can be an environment variable, like `$ALGOLIA_SEARCH_API_KEY`.', Text::make('search_api_key')),
        ]);
    }

    private function validateConfig(): void
    {
        $indices = $this->getSettings()->getIndices();

        if ($indices->unique('indexName')->count() !== $indices->count()) {
            throw new Exception('Index names must be unique in the Scout config.');
        }
    }

    private function registerEventHandlers(): void
    {
        Event::listen(
            [ElementSaved::class, ElementRestored::class, ElementSlugAndUriUpdated::class],
            function (ElementSaved|ElementRestored|ElementSlugAndUriUpdated $event) {
                $baseElement = ElementHelper::rootElementIfCanonical($event->element);
                if (! $baseElement instanceof Element || ! SearchableBehavior::of($baseElement)->shouldBeSearchable()) {
                    return;
                }

                if ($this->getSettings()->queue) {
                    IndexElement::dispatch($baseElement->id, $baseElement->siteId);
                } else {
                    SearchableBehavior::of($baseElement)->searchable();
                }
            }
        );

        Event::listen(ShouldBeSearchableEvent::class, function (ShouldBeSearchableEvent $event) {
            // (matched by name: Commerce isn't a dependency)
            if ($event->element::class === 'craft\commerce\elements\Order' && ! $event->element->dateOrdered) {
                $event->shouldBeSearchable = false;
            }
        });

        // Related elements, captured before a deletion (without the queue) while the relations still exist
        $beforeDeleteRelated = new WeakMap;

        Event::listen(ElementDeleting::class, function (ElementDeleting $event) use ($beforeDeleteRelated) {
            $element = $event->element;
            if (! $element instanceof Element || ! SearchableBehavior::of($element)->shouldBeSearchable()) {
                return;
            }

            if ($this->getSettings()->queue) {
                DeindexElement::dispatch($element->id, $element->siteId);

                return;
            }

            if ($this->getSettings()->indexRelations) {
                $beforeDeleteRelated[$element] = SearchableBehavior::of($element)->getRelatedElements();
            }
        });

        Event::listen(ElementDeleted::class, function (ElementDeleted $event) use ($beforeDeleteRelated) {
            // Skip this step if we already queued a DeindexElement job
            if ($this->getSettings()->queue || ! $event->element instanceof Element) {
                return;
            }

            SearchableBehavior::of($event->element)->unsearchable();

            foreach ($beforeDeleteRelated[$event->element] ?? [] as $relatedElement) {
                SearchableBehavior::of($relatedElement)->searchable(false);
            }
            unset($beforeDeleteRelated[$event->element]);
        });
    }

    /**
     * Normalizes a class name, resolving aliases such as `craft\elements\Entry`.
     *
     * @param  class-string<ElementInterface>  $class
     * @return class-string<ElementInterface>
     */
    public static function className(string $class): string
    {
        return class_exists($class) ? (new \ReflectionClass($class))->getName() : $class;
    }
}
