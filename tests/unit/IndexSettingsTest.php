<?php

namespace rias\scout\tests\Unit;

use Orchestra\Testbench\TestCase;
use rias\scout\IndexSettings;

class IndexSettingsTest extends TestCase
{
    public function test_it_can_accept_settings_in_the_create_method(): void
    {
        $indexSettings = IndexSettings::create([
            'forwardToReplicas' => false,
            'settings' => ['minWordSizefor1Typo' => 4, 'minWordSizefor2Typos' => 10],
        ]);

        $this->assertFalse($indexSettings->forwardToReplicas);
        $this->assertSame(['minWordSizefor1Typo' => 4, 'minWordSizefor2Typos' => 10], $indexSettings->settings);
    }

    public function test_it_fluently_sets_settings(): void
    {
        $indexSettings = IndexSettings::create()
            ->forwardToReplicas(false)
            ->minWordSizefor1Typo(4)
            ->minWordSizefor2Typos(10);

        $this->assertFalse($indexSettings->forwardToReplicas);
        $this->assertSame(['minWordSizefor1Typo' => 4, 'minWordSizefor2Typos' => 10], $indexSettings->settings);
    }

    public function test_it_can_set_arbitrary_settings_like_relevancy_strictness(): void
    {
        $this->assertSame(['relevancyStrictness' => 100], IndexSettings::create()->relevancyStrictness(100)->settings);
    }

    public function test_it_can_set_multiple_settings_at_once_with_set_settings(): void
    {
        $settings = ['relevancyStrictness' => 100, 'customRanking' => ['desc(cat_status.title)']];

        $this->assertSame($settings, IndexSettings::create()->setSettings($settings)->settings);
    }

    public function test_set_settings_merges_with_and_overrides_existing_settings(): void
    {
        $indexSettings = IndexSettings::create()
            ->minWordSizefor1Typo(4)
            ->relevancyStrictness(50)
            ->setSettings(['relevancyStrictness' => 100, 'customRanking' => ['desc(price)']]);

        $this->assertSame(['minWordSizefor1Typo' => 4, 'relevancyStrictness' => 100, 'customRanking' => ['desc(price)']], $indexSettings->settings);
    }
}
