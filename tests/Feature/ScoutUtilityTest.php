<?php

namespace rias\scout\tests\Feature;

use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\Utility\Utilities;
use rias\scout\ScoutIndex;
use rias\scout\tests\TestCase;
use rias\scout\utilities\ScoutUtility;

class ScoutUtilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->configureScout([
            'indices' => [
                ScoutIndex::create('Blog')->criteria(fn ($query) => $query),
                ScoutIndex::create('Blog_with_one_site')->criteria(fn ($query) => $query->siteId(Sites::getPrimarySite()->id)),
                ScoutIndex::create('Blog_replica')->replicaIndex(true),
            ],
        ]);
    }

    public function test_it_has_a_name(): void
    {
        $this->assertSame('Scout Indices', ScoutUtility::displayName());
    }

    public function test_it_has_an_icon(): void
    {
        $this->assertSame('magnifying-glass', ScoutUtility::icon());
    }

    public function test_it_returns_html(): void
    {
        $html = ScoutUtility::contentHtml();

        $this->assertStringContainsString('Blog_with_one_site', $html);
        $this->assertStringContainsString(Sites::getPrimarySite()->name, $html);
        $this->assertStringContainsString('All sites', $html);
        $this->assertStringContainsString('Replica index', $html);
        $this->assertStringContainsString('/scout/index/refresh', $html);
    }

    public function test_it_has_an_id(): void
    {
        $this->assertSame('scout-indices', ScoutUtility::id());
        $this->assertSame(ScoutUtility::class, app(Utilities::class)->getUtilityTypeById('scout-indices'));
    }
}
