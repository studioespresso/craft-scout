<?php

namespace rias\scout\tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use rias\scout\IndexSettings;
use rias\scout\ScoutIndex;
use rias\scout\tests\TestCase;

class ConsoleSettingsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->configureScout([
            'indices' => [
                ScoutIndex::create('blog_nl')->indexSettings(IndexSettings::create()->minWordSizefor1Typo(10)->minWordSizefor2Typos(20)),
                ScoutIndex::create('blog_fr')->indexSettings(IndexSettings::create()->minWordSizefor1Typo(30)->minWordSizefor2Typos(40)),
                ScoutIndex::create('blog_without_settings'),
            ],
        ]);
    }

    public function test_it_can_update_settings(): void
    {
        $this->artisan('scout:settings:update')
            ->expectsOutputToContain('Updated index settings for blog_nl')
            ->expectsOutputToContain('Updated index settings for blog_fr')
            ->expectsOutputToContain('Skipped blog_without_settings, no index settings configured')
            ->assertExitCode(0);

        $this->assertSame(['minWordSizefor1Typo' => 10, 'minWordSizefor2Typos' => 20], Cache::get('indexSettings-blog_nl'));
        $this->assertSame(['minWordSizefor1Typo' => 30, 'minWordSizefor2Typos' => 40], Cache::get('indexSettings-blog_fr'));
    }

    public function test_it_can_update_settings_for_a_specific_index(): void
    {
        $this->artisan('scout:settings:update', ['index' => 'blog_nl'])
            ->expectsOutputToContain('Updated index settings for blog_nl')
            ->doesntExpectOutputToContain('blog_fr')
            ->assertExitCode(0);

        $this->assertSame(['minWordSizefor1Typo' => 10, 'minWordSizefor2Typos' => 20], Cache::get('indexSettings-blog_nl'));
        $this->assertNull(Cache::get('indexSettings-blog_fr'));
    }

    public function test_it_can_dump_settings(): void
    {
        $this->artisan('scout:settings:update');

        $this->assertSame(0, Artisan::call('scout:settings:dump'));

        $this->assertSame([
            'blog_nl' => ['minWordSizefor1Typo' => 10, 'minWordSizefor2Typos' => 20],
            'blog_fr' => ['minWordSizefor1Typo' => 30, 'minWordSizefor2Typos' => 40],
            'blog_without_settings' => [],
        ], json_decode(Artisan::output(), true));
    }

    public function test_it_can_dump_settings_of_a_specific_index(): void
    {
        $this->artisan('scout:settings:update');

        $this->assertSame(0, Artisan::call('scout:settings:dump', ['index' => 'blog_nl']));

        $this->assertSame(['blog_nl' => ['minWordSizefor1Typo' => 10, 'minWordSizefor2Typos' => 20]], json_decode(Artisan::output(), true));
    }
}
