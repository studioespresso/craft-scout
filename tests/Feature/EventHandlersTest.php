<?php

namespace rias\scout\tests\Feature;

use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Section\Data\Section;
use CraftCms\Cms\Support\Facades\Drafts;
use CraftCms\Cms\Support\Facades\Elements;
use Illuminate\Support\Facades\Cache;
use rias\scout\ScoutIndex;
use rias\scout\tests\Support\CreatesContent;
use rias\scout\tests\TestCase;

class EventHandlersTest extends TestCase
{
    use CreatesContent;

    private Section $section;

    private Entry $element;

    private Entry $element2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->section = $this->createSection('news', fields: [$this->createEntriesField()]);

        $this->configureScout([
            'indices' => [
                ScoutIndex::create('Blog')
                    ->elementType(Entry::class)
                    ->criteria(fn ($query) => $query)
                    ->transformer(fn ($entry) => ['title' => $entry->title]),
            ],
        ]);

        $this->element = $this->createEntry($this->section, 'A new beginning.');
        $this->element2 = $this->createEntry($this->section, 'Second element.');
        Cache::flush();
    }

    private function relateElements(): void
    {
        $this->element->setFieldValue('entryField', [$this->element2->id]);
        $this->assertTrue(Elements::saveElement($this->element));
        Cache::flush();
    }

    public function test_it_attaches_to_the_element_save_event_once(): void
    {
        Elements::saveElement($this->element);

        $this->assertSame(1, Cache::get("scout-Blog-{$this->element->id}-updateCalled"));
    }

    public function test_it_also_updates_related_elements(): void
    {
        $this->relateElements();

        Elements::saveElement($this->element);

        $this->assertSame(1, Cache::get("scout-Blog-{$this->element->id}-updateCalled"));
        $this->assertSame(1, Cache::get("scout-Blog-{$this->element2->id}-updateCalled"));
    }

    public function test_it_doesnt_update_related_elements_when_index_relations_is_false(): void
    {
        $this->relateElements();
        $this->configureScout(['indexRelations' => false]);

        Elements::saveElement($this->element);

        $this->assertSame(1, Cache::get("scout-Blog-{$this->element->id}-updateCalled"));
        $this->assertNull(Cache::get("scout-Blog-{$this->element2->id}-updateCalled"));
    }

    public function test_it_doesnt_do_anything_when_sync_is_false(): void
    {
        $this->configureScout(['sync' => false]);

        Elements::saveElement($this->element);
        Elements::deleteElement($this->element);

        $this->assertNull(Cache::get("scout-Blog-{$this->element->id}-updateCalled"));
        $this->assertNull(Cache::get("scout-Blog-{$this->element->id}-deleteCalled"));
    }

    public function test_it_attaches_to_the_slug_and_uri_update_event(): void
    {
        Elements::updateElementSlugAndUri($this->element);

        $this->assertSame(1, Cache::get("scout-Blog-{$this->element->id}-updateCalled"));
    }

    public function test_it_attaches_to_the_element_restore_event(): void
    {
        Elements::deleteElement($this->element);
        $this->assertNull(Cache::get("scout-Blog-{$this->element->id}-updateCalled"));

        Elements::restoreElement($this->element);

        $this->assertSame(1, Cache::get("scout-Blog-{$this->element->id}-updateCalled"));
    }

    public function test_it_attaches_to_the_element_after_delete_event(): void
    {
        Elements::deleteElement($this->element);

        $this->assertSame(1, Cache::get("scout-Blog-{$this->element->id}-deleteCalled"));
    }

    public function test_drafts_are_not_indexed(): void
    {
        $draft = Drafts::createDraft($this->element);

        Elements::saveElement($draft);

        $this->assertNull(Cache::get("scout-Blog-{$draft->id}-updateCalled"));
        $this->assertNull(Cache::get("scout-Blog-{$this->element->id}-updateCalled"));
    }

    public function test_it_also_updates_related_elements_before_delete(): void
    {
        $this->relateElements();

        Elements::deleteElement($this->element);

        $this->assertSame(1, Cache::get("scout-Blog-{$this->element->id}-deleteCalled"));
        // Captured before the delete, while the relation still existed
        $this->assertSame(1, Cache::get("scout-Blog-{$this->element2->id}-updateCalled"));
    }

    public function test_queued_delete_updates_related_elements(): void
    {
        $this->relateElements();
        $this->configureScout(['queue' => true]);

        // The sync queue runs DeindexElement right away, before the element is actually deleted
        Elements::deleteElement($this->element);

        $this->assertSame(1, Cache::get("scout-Blog-{$this->element->id}-deleteCalled"));
        $this->assertSame(1, Cache::get("scout-Blog-{$this->element2->id}-updateCalled"));
    }

    public function test_it_attaches_to_the_element_resave_event(): void
    {
        // Bulk resaving saves every element, so it keeps the index in sync like single saves do (#373)
        Elements::resaveElements(Entry::find()->section('news')->site('*'));

        $this->assertSame(1, Cache::get("scout-Blog-{$this->element->id}-updateCalled"));
        $this->assertSame(1, Cache::get("scout-Blog-{$this->element2->id}-updateCalled"));
    }
}
