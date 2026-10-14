<?php

namespace rias\scout\tests\Feature;

use CraftCms\Cms\Element\Queries\EntryQuery;
use CraftCms\Cms\Entry\Elements\Entry;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use rias\scout\jobs\ImportIndex;
use rias\scout\ScoutIndex;
use rias\scout\tests\Support\CreatesContent;
use rias\scout\tests\TestCase;

class ConsoleIndexTest extends TestCase
{
    use CreatesContent;

    private const CONFIRMATION = 'Are you sure you want to flush Scout?';

    protected function setUp(): void
    {
        parent::setUp();

        $section = $this->createSection('news');
        $this->createEntry($section, 'NL');
        $this->createEntry($section, 'FR');

        $this->configureScout([
            'indices' => [
                ScoutIndex::create('blog_nl')
                    ->criteria(fn (EntryQuery $query) => $query->status(null)->site('*')->title('NL'))
                    ->transformer(fn (Entry $entry) => ['title' => $entry->title]),
                ScoutIndex::create('blog_fr')
                    ->criteria(fn (EntryQuery $query) => $query->status(null)->site('*')->title('FR'))
                    ->transformer(fn (Entry $entry) => ['title' => $entry->title]),
                ScoutIndex::create('blog_replica')->replicaIndex(true),
            ],
        ]);
        Cache::flush();
    }

    private function assertCalls(int $nlFlush, int $frFlush, int $nlUpdate, int $frUpdate): void
    {
        $this->assertSame([$nlFlush, $frFlush, $nlUpdate, $frUpdate], [
            (int) Cache::get('scout-blog_nl-flushCalled'),
            (int) Cache::get('scout-blog_fr-flushCalled'),
            (int) Cache::get('scout-blog_nl-updateCalled'),
            (int) Cache::get('scout-blog_fr-updateCalled'),
        ]);
        // Replica indices are never flushed or imported
        $this->assertNull(Cache::get('scout-blog_replica-flushCalled'));
    }

    public function test_it_can_flush_all_indices(): void
    {
        $this->artisan('scout:index:flush')
            ->expectsConfirmation(self::CONFIRMATION, 'yes')
            ->expectsOutputToContain('Flushed index blog_nl')
            ->expectsOutputToContain('Flushed index blog_fr')
            ->assertExitCode(0);

        $this->assertCalls(1, 1, 0, 0);
    }

    public function test_it_can_flush_a_specific_index(): void
    {
        $this->artisan('scout:index:flush', ['index' => 'blog_nl'])
            ->expectsConfirmation(self::CONFIRMATION, 'yes')
            ->expectsOutputToContain('Flushed index blog_nl')
            ->doesntExpectOutputToContain('blog_fr')
            ->assertExitCode(0);

        $this->assertCalls(1, 0, 0, 0);
    }

    public function test_it_needs_confirmation_to_flush(): void
    {
        $this->artisan('scout:index:flush')
            ->expectsConfirmation(self::CONFIRMATION, 'no')
            ->assertExitCode(0);

        $this->assertCalls(0, 0, 0, 0);
    }

    public function test_it_can_force_flush(): void
    {
        $this->artisan('scout:index:flush', ['--force' => true])
            ->expectsOutputToContain('Flushed index blog_nl')
            ->expectsOutputToContain('Flushed index blog_fr')
            ->assertExitCode(0);

        $this->assertCalls(1, 1, 0, 0);
    }

    public function test_it_can_import_all_indices(): void
    {
        $this->artisan('scout:index:import')
            ->expectsOutputToContain('Updated 1/1 element(s)')
            ->assertExitCode(0);

        $this->assertCalls(0, 0, 1, 1);
    }

    public function test_it_can_import_a_specific_index(): void
    {
        $this->artisan('scout:index:import', ['index' => 'blog_nl'])
            ->expectsOutputToContain('in blog_nl')
            ->doesntExpectOutputToContain('blog_fr')
            ->assertExitCode(0);

        $this->assertCalls(0, 0, 1, 0);
    }

    public function test_it_can_queue_an_import(): void
    {
        Queue::fake();

        $this->artisan('scout:index:import', ['index' => 'blog_nl', '--queue' => true])
            ->expectsOutputToContain("Added ImportIndex job for 'blog_nl' to the queue")
            ->assertExitCode(0);

        $this->assertCalls(0, 0, 0, 0);
        Queue::assertPushed(ImportIndex::class, fn (ImportIndex $job) => $job->indexName === 'blog_nl');
    }

    public function test_it_can_refresh_all_indices(): void
    {
        $this->artisan('scout:index:refresh')
            ->expectsConfirmation(self::CONFIRMATION, 'yes')
            ->expectsOutputToContain('Flushed index blog_nl')
            ->expectsOutputToContain('Flushed index blog_fr')
            ->expectsOutputToContain('Updated 1/1 element(s)')
            ->assertExitCode(0);

        $this->assertCalls(1, 1, 1, 1);
    }

    public function test_it_can_refresh_a_specific_index(): void
    {
        $this->artisan('scout:index:refresh', ['index' => 'blog_nl'])
            ->expectsConfirmation(self::CONFIRMATION, 'yes')
            ->expectsOutputToContain('Flushed index blog_nl')
            ->expectsOutputToContain('in blog_nl')
            ->assertExitCode(0);

        $this->assertCalls(1, 0, 1, 0);
    }

    public function test_it_can_force_refresh_indices(): void
    {
        $this->artisan('scout:index:refresh', ['--force' => true])
            ->expectsOutputToContain('Flushed index blog_nl')
            ->expectsOutputToContain('Flushed index blog_fr')
            ->assertExitCode(0);

        $this->assertCalls(1, 1, 1, 1);
    }

    public function test_it_errors_when_importing_an_unknown_index(): void
    {
        $this->artisan('scout:index:import', ['index' => 'nope'])
            ->expectsOutputToContain("No index found with name 'nope'")
            ->assertExitCode(1);

        $this->assertCalls(0, 0, 0, 0);
    }

    public function test_it_errors_when_flushing_an_unknown_index(): void
    {
        $this->artisan('scout:index:flush', ['index' => 'nope', '--force' => true])
            ->expectsOutputToContain("No index found with name 'nope'")
            ->assertExitCode(1);

        $this->assertCalls(0, 0, 0, 0);
    }

    public function test_it_errors_when_refreshing_an_unknown_index(): void
    {
        $this->artisan('scout:index:refresh', ['index' => 'nope', '--force' => true])
            ->expectsOutputToContain("No index found with name 'nope'")
            ->assertExitCode(1);

        $this->assertCalls(0, 0, 0, 0);
    }
}
