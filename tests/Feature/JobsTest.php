<?php

namespace rias\scout\tests\Feature;

use CraftCms\Cms\Support\Facades\Elements;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use rias\scout\events\AfterIndexImport;
use rias\scout\jobs\DeindexElement;
use rias\scout\jobs\ImportIndex;
use rias\scout\jobs\IndexElement;
use rias\scout\jobs\MakeSearchable;
use rias\scout\ScoutIndex;
use rias\scout\tests\Support\CreatesContent;
use rias\scout\tests\TestCase;

/**
 * Ported from MakeSearchableTest and ImportIndexTest, plus the other jobs.
 */
class JobsTest extends TestCase
{
    use CreatesContent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureScout([
            'indices' => [ScoutIndex::create('Blog')->criteria(fn ($query) => $query->section('news'))],
        ]);
    }

    public function test_make_searchable_doesnt_crash_when_it_cant_find_the_element_anymore(): void
    {
        $job = new MakeSearchable(100, 1, 'Blog');

        $job->handle();

        $this->assertSame('', $job->getDescription());
        $this->assertNull(Cache::get('scout-Blog-updateCalled'));
    }

    public function test_disabling_an_element_removes_it_from_the_index(): void
    {
        $entry = $this->createEntry($this->createSection('news'));
        $this->assertTrue(Cache::has("scout-Blog-{$entry->id}"));

        $entry->enabled = false;
        Elements::saveElement($entry);

        // It no longer matches the criteria, so it's deleted instead of updated
        $this->assertFalse(Cache::has("scout-Blog-{$entry->id}"));
        $this->assertSame(1, Cache::get("scout-Blog-{$entry->id}-deleteCalled"));
    }

    public function test_import_index_doesnt_crash_when_scout_doesnt_find_the_index(): void
    {
        $job = new ImportIndex('Unknown');

        $job->handle();

        $this->assertSame('Indexing element(s) in “Unknown”', $job->getDescription());
    }

    public function test_import_index_calls_update_on_the_engine_in_batches(): void
    {
        $section = $this->createSection('news');
        $this->createEntry($section, 'One');
        $this->createEntry($section, 'Two');
        $this->createEntry($section, 'Three');
        Cache::flush();
        Event::fake([AfterIndexImport::class]);
        $this->configureScout(['batch_size' => 2]);

        (new ImportIndex('Blog'))->handle();

        $this->assertSame(2, Cache::get('scout-Blog-updateCalled'));
        Event::assertDispatched(AfterIndexImport::class, fn (AfterIndexImport $event) => $event->indexName === 'Blog');
    }

    public function test_index_element_indexes_the_element(): void
    {
        $entry = $this->createEntry($this->createSection('news'));
        Cache::flush();

        (new IndexElement($entry->id, $entry->siteId))->handle();

        $this->assertTrue(Cache::has("scout-Blog-{$entry->id}"));
    }

    public function test_deindex_element_removes_a_trashed_element(): void
    {
        $entry = $this->createEntry($this->createSection('news'));
        $this->configureScout(['sync' => false]);
        Elements::deleteElement($entry);
        $this->configureScout(['sync' => true]);
        Cache::forever("scout-Blog-{$entry->id}", $entry->id);

        (new DeindexElement($entry->id, $entry->siteId))->handle();

        $this->assertFalse(Cache::has("scout-Blog-{$entry->id}"));
    }

    public function test_jobs_use_the_ttr_setting_as_their_timeout(): void
    {
        $this->configureScout(['ttr' => 42]);

        $this->assertSame(42, (new ImportIndex('Blog'))->timeout);
        $this->assertSame(42, (new MakeSearchable(1, 1, 'Blog'))->timeout);
    }
}
