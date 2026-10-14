<?php

namespace rias\scout\tests\Feature;

use CraftCms\Cms\Element\Queries\ElementQuery;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Queue\Job;
use CraftCms\Cms\User\Elements\User;
use rias\scout\ElementTransformer;
use rias\scout\IndexSettings;
use rias\scout\ScoutIndex;
use rias\scout\tests\TestCase;

class ScoutIndexTest extends TestCase
{
    public function test_it_sets_the_name(): void
    {
        $this->assertSame('Blog', (new ScoutIndex('Blog'))->indexName);
    }

    public function test_it_sets_the_element_type(): void
    {
        $index = (new ScoutIndex('Blog'))->elementType(User::class);

        $this->assertSame(User::class, $index->elementType);
        $this->assertSame(User::class, $index->getElementType());
    }

    public function test_it_has_entry_as_a_default_element_type(): void
    {
        $this->assertSame(Entry::class, (new ScoutIndex('Blog'))->elementType);
    }

    public function test_it_resolves_legacy_class_aliases(): void
    {
        // Craft 5 configs use `craft\elements\Entry`, which Craft 6 aliases to its own Entry class
        $index = (new ScoutIndex('Blog'))->elementType('craft\elements\Entry');

        $this->assertSame(Entry::class, $index->getElementType());
    }

    public function test_it_throws_an_error_on_an_invalid_element_type(): void
    {
        $this->expectExceptionMessage('Invalid Element Type '.Job::class);

        (new ScoutIndex('Blog'))->elementType(Job::class);
    }

    public function test_it_sets_the_transformer(): void
    {
        $index = new ScoutIndex('Blog');
        $this->assertNull($index->transformer);

        $index->transformer(ElementTransformer::class);

        $this->assertSame(ElementTransformer::class, $index->transformer);
    }

    public function test_it_uses_element_transformer_by_default(): void
    {
        $this->assertInstanceOf(ElementTransformer::class, (new ScoutIndex('Blog'))->getTransformer());
    }

    public function test_it_can_use_the_container_to_create_a_transformer(): void
    {
        $this->assertInstanceOf(ElementTransformer::class, (new ScoutIndex('Blog'))->transformer('\rias\scout\ElementTransformer')->getTransformer());
        $this->assertInstanceOf(ElementTransformer::class, (new ScoutIndex('Blog'))->transformer(['class' => ElementTransformer::class])->getTransformer());
    }

    public function test_it_sets_index_settings(): void
    {
        $index = new ScoutIndex('Blog');
        $indexSettings = new IndexSettings;
        $this->assertNull($index->indexSettings);

        $index->indexSettings($indexSettings);

        $this->assertSame($indexSettings, $index->indexSettings);
    }

    public function test_it_throws_an_exception_if_no_query_is_returned_from_criteria(): void
    {
        $index = (new ScoutIndex('Blog'))->criteria(function ($query) {});

        $this->expectExceptionMessage('You must return a valid ElementQuery from the criteria function.');

        $index->criteria;
    }

    public function test_it_checks_any_site_if_the_criteria_has_no_site_id(): void
    {
        $index = (new ScoutIndex('Blog'))->criteria(fn ($query) => $query);

        $this->assertSame('*', $index->criteria->siteId);
    }

    public function test_it_checks_any_site_without_criteria(): void
    {
        $this->assertSame('*', (new ScoutIndex('Blog'))->criteria->siteId);
    }

    public function test_get_elements_accepts_several_queries_and_mixes_element_types(): void
    {
        $index = (new ScoutIndex('Mixed'))->getElements(fn () => [Entry::find(), User::find()]);

        $this->assertFalse($index->enforceElementType);
        $this->assertContainsOnlyInstancesOf(ElementQuery::class, $index->criteria);
        $this->assertEqualsCanonicalizing([Entry::class, User::class], $index->getElementType());
    }

    public function test_get_elements_rejects_anything_but_element_queries(): void
    {
        $this->expectExceptionMessage('You must return a valid ElementQuery or array of ElementQuery objects from the getElements function.');

        // Validated lazily, when the criteria is first used
        (new ScoutIndex('Mixed'))->getElements(fn () => ['nope'])->criteria;
    }

    /**
     * getElements() must not run its callback while the config file is read: Craft hasn't booted then (#375).
     */
    public function test_it_defers_the_get_elements_callback_until_the_criteria_is_accessed(): void
    {
        $invoked = false;
        $index = (new ScoutIndex('Blog'))->getElements(function () use (&$invoked) {
            $invoked = true;

            return [Entry::find()->siteId(1)];
        });

        $this->assertFalse($invoked, 'getElements() callback should not run before the criteria is accessed.');

        $this->assertContainsOnlyInstancesOf(ElementQuery::class, $index->criteria);
        $this->assertTrue($invoked);
    }
}
