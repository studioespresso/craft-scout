<?php

namespace rias\scout\tests\Unit;

use League\Fractal\Manager;
use League\Fractal\Resource\Collection;
use Orchestra\Testbench\TestCase;
use rias\scout\serializer\AlgoliaSerializer;

class AlgoliaSerializerTest extends TestCase
{
    private const ENTRIES = [
        ['title' => 'The Great Scout', 'id' => 123],
        ['title' => 'The Great Scout Vol 2', 'id' => 124],
    ];

    public function test_collection_should_be_index_array(): void
    {
        $dataSet = $this->serialize(null);

        $this->assertSame([['title' => 'The Great Scout'], ['title' => 'The Great Scout Vol 2']], $dataSet);
    }

    public function test_collection_with_a_resource_key_is_nested_under_it(): void
    {
        $this->assertArrayHasKey('entries', $this->serialize('entries'));
    }

    private function serialize(?string $resourceKey): array
    {
        return (new Manager)
            ->setSerializer(new AlgoliaSerializer)
            ->createData(new Collection(self::ENTRIES, fn (array $entry) => ['title' => $entry['title']], $resourceKey))
            ->toArray();
    }
}
