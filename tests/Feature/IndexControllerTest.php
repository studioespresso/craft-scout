<?php

namespace rias\scout\tests\Feature;

use CraftCms\Cms\Support\Flash;
use CraftCms\Cms\User\Elements\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use rias\scout\IndexSettings;
use rias\scout\jobs\ImportIndex;
use rias\scout\ScoutIndex;
use rias\scout\tests\Support\CreatesContent;
use rias\scout\tests\TestCase;

class IndexControllerTest extends TestCase
{
    use CreatesContent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureScout([
            'indices' => [
                ScoutIndex::create('blog_nl')
                    ->criteria(fn ($query) => $query)
                    ->indexSettings(IndexSettings::create()->hitsPerPage(5)),
                ScoutIndex::create('blog_en')->criteria(fn ($query) => $query),
            ],
        ]);

        $this->createEntry($this->createSection('news'));
        Cache::flush();
    }

    private function postAction(string $action, string $index = 'blog_nl'): TestResponse
    {
        return $this->actingAs(User::find()->admin()->one())->post("/admin/actions/scout/index/$action", ['index' => $index]);
    }

    public function test_it_can_flush_an_index(): void
    {
        $this->postAction('flush')->assertRedirectContains('/admin/utilities/scout-indices');

        $this->assertSame(1, Cache::get('scout-blog_nl-flushCalled'));
        $this->assertNull(Cache::get('scout-blog_en-flushCalled'));
    }

    public function test_it_can_import_an_index(): void
    {
        $this->postAction('import')->assertRedirectContains('/admin/utilities/scout-indices');

        $this->assertContains('Updated 1 element(s) in blog_nl', array_column(Flash::all(), 'message'));

        $this->assertSame(1, Cache::get('scout-blog_nl-updateCalled'));
        $this->assertNull(Cache::get('scout-blog_en-updateCalled'));
    }

    public function test_it_can_import_an_index_queued(): void
    {
        Queue::fake();
        $this->configureScout(['queue' => true]);

        $this->postAction('import')->assertRedirectContains('/admin/utilities/scout-indices');

        $this->assertNull(Cache::get('scout-blog_nl-updateCalled'));
        Queue::assertPushed(ImportIndex::class, fn (ImportIndex $job) => $job->indexName === 'blog_nl' && $job->getDescription() === 'Indexing element(s) in “blog_nl”');
    }

    public function test_it_can_refresh_an_index(): void
    {
        $this->postAction('refresh')->assertRedirectContains('/admin/utilities/scout-indices');

        $this->assertSame(1, Cache::get('scout-blog_nl-flushCalled'));
        $this->assertSame(1, Cache::get('scout-blog_nl-updateCalled'));
        $this->assertNull(Cache::get('scout-blog_en-flushCalled'));
        $this->assertNull(Cache::get('scout-blog_en-updateCalled'));
    }

    public function test_it_can_update_and_dump_settings(): void
    {
        $this->postAction('update-settings')->assertRedirectContains('/admin/utilities/scout-indices');

        $this->postAction('dump-settings')
            ->assertOk()
            ->assertDownload('scout-blog_nl-settings.json');
        $this->assertSame(['hitsPerPage' => 5], Cache::get('indexSettings-blog_nl'));
    }

    public function test_an_unknown_index_is_a_404(): void
    {
        $this->postAction('flush', 'nope')->assertNotFound();
    }

    public function test_guests_cant_use_it(): void
    {
        $this->post('/admin/actions/scout/index/flush', ['index' => 'blog_nl'])->assertRedirect();

        $this->assertNull(Cache::get('scout-blog_nl-flushCalled'));
    }

    public function test_users_without_the_utility_permission_cant_use_it(): void
    {
        $user = $this->createUser('editor');

        $this->actingAs($user)->post('/admin/actions/scout/index/flush', ['index' => 'blog_nl'])->assertForbidden();

        $this->assertNull(Cache::get('scout-blog_nl-flushCalled'));
    }

    public function test_updating_settings_skips_an_index_without_settings(): void
    {
        $this->postAction('update-settings', 'blog_en')->assertRedirectContains('/admin/utilities/scout-indices');

        $this->assertNull(Cache::get('indexSettings-blog_en'));
        $this->assertContains('Skipped blog_en, no index settings configured', array_column(Flash::all(), 'message'));
    }
}
