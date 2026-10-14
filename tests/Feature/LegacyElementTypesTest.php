<?php

namespace rias\scout\tests\Feature;

use Illuminate\Support\Facades\DB;
use rias\scout\behaviors\SearchableBehavior;
use rias\scout\tests\Support\CreatesContent;
use rias\scout\tests\TestCase;

/**
 * Categories, tags and global sets come from the Yii2 adapter and only have tables once their support is added.
 */
class LegacyElementTypesTest extends TestCase
{
    use CreatesContent;

    /** @return string[] the tables queried while collecting related elements */
    private function relatedQueryTables(): array
    {
        $entry = $this->createEntry($this->createSection('news'));
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = $query->sql;
        });

        SearchableBehavior::of($entry)->getRelatedElements();

        return array_values(array_filter(['categories', 'tags', 'globalsets'], fn (string $table) => (bool) preg_grep("/[\"`]{$table}[\"`]/", $queries)));
    }

    public function test_legacy_element_types_are_skipped_without_their_tables(): void
    {
        $this->assertSame([], $this->relatedQueryTables());
    }

    public function test_related_categories_are_checked_once_categories_are_supported(): void
    {
        $this->artisan('craft:add-categories-support')->assertExitCode(0);

        $this->assertSame(['categories'], $this->relatedQueryTables());
    }
}
