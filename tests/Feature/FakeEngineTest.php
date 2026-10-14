<?php

namespace rias\scout\tests\Feature;

use CraftCms\Cms\Entry\Elements\Entry;
use Illuminate\Support\Facades\Cache;
use rias\scout\ScoutIndex;
use rias\scout\tests\Support\FakeEngine;
use rias\scout\tests\TestCase;

/**
 * Checks the test double the other tests rely on.
 */
class FakeEngineTest extends TestCase
{
    private FakeEngine $engine;

    private Entry $model;

    protected function setUp(): void
    {
        parent::setUp();

        $this->engine = app()->make(FakeEngine::class, ['scoutIndex' => new ScoutIndex('Blog')]);
        $this->model = new Entry(['id' => 1, 'siteId' => 1]);
    }

    public function test_it_can_index_an_element(): void
    {
        $this->engine->update($this->model);

        $this->assertTrue(Cache::has('scout-Blog-1'));
    }

    public function test_it_can_delete_an_element_from_the_index(): void
    {
        Cache::forever('scout-Blog-1', 1);

        $this->engine->delete($this->model);

        $this->assertFalse(Cache::has('scout-Blog-1'));
    }

    public function test_it_can_flush_the_index(): void
    {
        $this->engine->flush();

        $this->assertSame(1, Cache::get('scout-Blog-flushCalled'));
    }
}
