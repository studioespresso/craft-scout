<?php

namespace rias\scout\tests\Feature;

use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Support\Facades\Elements;
use CraftCms\Cms\User\Elements\User;
use Illuminate\Support\Facades\Cache;
use rias\scout\behaviors\SearchableBehavior;
use rias\scout\ScoutIndex;
use rias\scout\tests\Support\CreatesContent;
use rias\scout\tests\TestCase;

/**
 * One index fed by several element queries (`getElements()`). Craft 5 used entries and categories; categories
 * need the Yii2 adapter in Craft 6, so this uses entries and users.
 */
class MultiElementEventHandlersTest extends TestCase
{
    use CreatesContent;

    private Entry $element;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $section = $this->createSection('news');

        $this->configureScout([
            'indices' => [
                ScoutIndex::create('Items')
                    ->getElements(fn () => [Entry::find()->section('news'), User::find()])
                    ->transformer(fn ($element) => ['title' => $element->title ?? $element->username]),
            ],
        ]);

        $this->element = $this->createEntry($section, 'A new beginning.');
        $this->user = $this->createUser('scout');
        Cache::flush();
    }

    public function test_it_can_test_if_it_validates_an_index(): void
    {
        $indices = SearchableBehavior::of($this->element)->getIndices()
            ->filter(fn (ScoutIndex $scoutIndex) => SearchableBehavior::of($this->element)->validatesCriteria($scoutIndex));

        $this->assertCount(1, $indices);
        $this->assertSame('Items', $indices->first()->indexName);
    }

    public function test_it_indexes_entries_and_users(): void
    {
        Elements::saveElement($this->element);
        Elements::saveElement($this->user);

        $this->assertSame(1, Cache::get("scout-Items-{$this->element->id}-updateCalled"));
        $this->assertSame(1, Cache::get("scout-Items-{$this->user->id}-updateCalled"));
    }

    public function test_it_indexes_queued_entries_and_users(): void
    {
        $this->configureScout(['queue' => true]);

        Elements::saveElement($this->element);
        Elements::saveElement($this->user);

        $this->assertSame(1, Cache::get("scout-Items-{$this->element->id}-updateCalled"));
        $this->assertSame(1, Cache::get("scout-Items-{$this->user->id}-updateCalled"));
    }
}
