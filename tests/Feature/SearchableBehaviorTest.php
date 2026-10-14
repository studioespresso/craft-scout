<?php

namespace rias\scout\tests\Feature;

use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Section\Data\Section;
use CraftCms\Cms\Support\Facades\Elements;
use CraftCms\Cms\User\Elements\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use rias\scout\behaviors\SearchableBehavior;
use rias\scout\engines\Engine;
use rias\scout\jobs\MakeSearchable;
use rias\scout\ScoutIndex;
use rias\scout\tests\Support\CreatesContent;
use rias\scout\tests\Support\FakeEngine;
use rias\scout\tests\TestCase;

class SearchableBehaviorTest extends TestCase
{
    use CreatesContent;

    private Section $section;

    private Entry $element;

    protected function setUp(): void
    {
        parent::setUp();

        $site2 = $this->createSite('second');
        $site3 = $this->createSite('third');
        $this->section = $this->createSection('news', fields: [$this->createEntriesField()]);

        $this->configureScout([
            'indices' => [
                ScoutIndex::create('Blog')
                    ->elementType(Entry::class)
                    ->criteria(fn ($query) => $query->sectionId($this->section->id)),
                ScoutIndex::create('no-blog')
                    ->elementType(Entry::class)
                    ->criteria(fn ($query) => $query->sectionId(100)),
                ScoutIndex::create('all-sites')
                    ->elementType(Entry::class)
                    ->criteria(fn ($query) => $query->site('*')),
                ScoutIndex::create('many-sites')
                    ->elementType(Entry::class)
                    ->criteria(fn ($query) => $query->siteId([1, $site2->id, $site3->id])),
                // Another element type: never applies to entries
                ScoutIndex::create('users')
                    ->elementType(User::class)
                    ->criteria(fn ($query) => $query->siteId($site2->id)),
            ],
        ]);

        $this->element = $this->createEntry($this->section, 'A new beginning.');
        Cache::flush();
    }

    private function behavior(): SearchableBehavior
    {
        return SearchableBehavior::of($this->element);
    }

    public function test_it_can_get_related_elements(): void
    {
        $this->element->setFieldValue('entryField', [$this->element->id]);
        Elements::saveElement($this->element);

        $related = $this->behavior()->getRelatedElements();

        $this->assertInstanceOf(Collection::class, $related);
        $this->assertSame($this->element->id, $related[0]->id);
    }

    public function test_related_element_types_can_be_configured(): void
    {
        $this->element->setFieldValue('entryField', [$this->element->id]);
        Elements::saveElement($this->element);
        $this->configureScout(['relatedElementTypes' => [User::class]]);

        $this->assertCount(0, $this->behavior()->getRelatedElements());
    }

    public function test_it_can_get_indices_that_it_applies_to(): void
    {
        $indices = $this->behavior()->getIndices();

        $this->assertCount(4, $indices);
        $this->assertSame('Blog', $indices->first()->indexName);
    }

    public function test_it_can_test_if_it_validates_an_index(): void
    {
        $indices = $this->behavior()->getIndices()
            ->filter(fn (ScoutIndex $scoutIndex) => $this->behavior()->validatesCriteria($scoutIndex));

        $this->assertCount(3, $indices);
        $this->assertSame('Blog', $indices->first()->indexName);
    }

    public function test_it_can_get_initialized_engines_that_it_applies_to(): void
    {
        $engines = $this->behavior()->searchableUsing();

        $this->assertCount(4, $engines);
        $this->assertInstanceOf(Engine::class, $engines->first());
        $this->assertInstanceOf(FakeEngine::class, $engines->first());
    }

    public function test_it_can_index_itself(): void
    {
        $this->assertFalse(Cache::has("scout-Blog-{$this->element->id}"));

        $this->element->searchable();

        $this->assertTrue(Cache::has("scout-Blog-{$this->element->id}"));
        // The index whose criteria don't match removes it instead
        $this->assertSame(1, Cache::get("scout-no-blog-{$this->element->id}-deleteCalled"));
    }

    public function test_it_can_index_itself_queued(): void
    {
        Queue::fake();
        $this->configureScout(['queue' => true]);

        $this->element->searchable();

        $this->assertFalse(Cache::has("scout-Blog-{$this->element->id}"));
        $job = null;
        Queue::assertPushed(MakeSearchable::class, function (MakeSearchable $pushed) use (&$job) {
            if ($pushed->indexName !== 'Blog') {
                return false;
            }
            $job = $pushed;

            return true;
        });
        $this->assertSame(sprintf('Indexing “%s” in “Blog”', $this->element->title), $job->getDescription());

        $job->handle();

        $this->assertTrue(Cache::has("scout-Blog-{$this->element->id}"));
    }

    public function test_it_can_unindex_itself(): void
    {
        Cache::forever("scout-Blog-{$this->element->id}", true);

        $this->element->unsearchable();

        $this->assertFalse(Cache::has("scout-Blog-{$this->element->id}"));
    }

    public function test_it_can_transform_to_a_searchable_array(): void
    {
        $this->assertSame(
            'A new beginning.',
            $this->element->toSearchableArray($this->behavior()->getIndices()->first())['title']
        );
    }

    public function test_it_is_not_searchable_when_it_is_propagating(): void
    {
        $this->element->propagating = true;

        $this->assertFalse($this->element->shouldBeSearchable());
    }

    public function test_it_is_searchable_while_propagating_when_allowed(): void
    {
        $this->configureScout(['allowPropagation' => true]);
        $this->element->propagating = true;

        $this->assertTrue($this->element->shouldBeSearchable());
    }

    public function test_it_is_searchable_when_using_multiple_sites(): void
    {
        $indexNames = $this->behavior()->getIndices()
            ->filter(fn (ScoutIndex $scoutIndex) => $this->behavior()->validatesCriteria($scoutIndex))
            ->map(fn (ScoutIndex $scoutIndex) => $scoutIndex->indexName);

        $this->assertContains('all-sites', $indexNames);
        $this->assertContains('many-sites', $indexNames);
    }
}
