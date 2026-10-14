<?php

namespace rias\scout\tests\Unit;

use Algolia\AlgoliaSearch\Api\SearchClient;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\Test;
use rias\scout\engines\Engine;
use rias\scout\IndexSettings;
use rias\scout\Scout;
use rias\scout\ScoutIndex;

class EngineTest extends TestCase
{
    private Engine $engine;

    protected function setUp(): void
    {
        parent::setUp();

        Scout::$plugin = new Scout($this->app);
        $this->engine = new class(ScoutIndex::create('blog')->splitElementsOn(['body', 'article']), SearchClient::create('app', 'key')) extends Engine
        {
            public function __construct(ScoutIndex $scoutIndex, SearchClient $algolia)
            {
                $this->scoutIndex = $scoutIndex;
            }

            public function update($models) {}

            public function delete($models) {}

            public function flush() {}

            public function updateSettings(IndexSettings $indexSettings) {}

            public function getSettings(): array
            {
                return [];
            }

            public function getTotalRecords(): int
            {
                return 0;
            }
        };
    }

    #[Test]
    public function it_can_split_objects_on_attributes(): void
    {
        $engine = $this->engine;

        $objects = [
            [
                'objectID' => 1,
                'title' => 'One',
                'body' => [
                    'Paragraph 1',
                    'Paragraph 2',
                    'Paragraph 3',
                ],
            ],
        ];

        $this->assertEqualsCanonicalizing([
            'save' => [
                ['objectID' => '1_0', 'title' => 'One', 'body' => 'Paragraph 1', 'distinctID' => 1],
                ['objectID' => '1_1', 'title' => 'One', 'body' => 'Paragraph 2', 'distinctID' => 1],
                ['objectID' => '1_2', 'title' => 'One', 'body' => 'Paragraph 3', 'distinctID' => 1],
            ],
            'delete' => [
                [
                    'objectID' => 1,
                    'title' => 'One',
                    'body' => [
                        'Paragraph 1',
                        'Paragraph 2',
                        'Paragraph 3',
                    ],
                ],
            ],
        ], $engine->splitObjects($objects));
    }

    #[Test]
    public function it_handles_when_the_object_field_isnt_an_array(): void
    {
        $engine = $this->engine;

        $objects = [
            [
                'objectID' => 1,
                'title' => 'One',
                'body' => 'Paragraph 1',
            ],
        ];

        $this->assertEqualsCanonicalizing(
            [
                'save' => [
                    [
                        'objectID' => 1,
                        'title' => 'One',
                        'body' => 'Paragraph 1',
                        'distinctID' => 1,
                    ],
                ],
                'delete' => [
                    [
                        'objectID' => 1,
                        'title' => 'One',
                        'body' => 'Paragraph 1',
                        'distinctID' => 1,
                    ],
                ],
            ],
            $engine->splitObjects($objects)
        );
    }

    #[Test]
    public function it_handles_a_single_split_value(): void
    {
        $settings = Scout::$plugin->getSettings();
        $settings->useOriginalRecordIfSplitValueIsArrayOfOne = false;

        $engine = $this->engine;

        $objects = [
            [
                'objectID' => 1,
                'title' => 'One',
                'body' => [
                    'Paragraph 1',
                ],
            ],
        ];

        $this->assertEqualsCanonicalizing(
            [
                'save' => [
                    [
                        'objectID' => 1,
                        'title' => 'One',
                        'body' => 'Paragraph 1',
                        'distinctID' => 1,
                    ],
                ],
                'delete' => [
                    [
                        'objectID' => 1,
                        'title' => 'One',
                        'body' => [
                            'Paragraph 1',
                        ],
                    ],
                ],
            ],
            $engine->splitObjects($objects)
        );
    }

    #[Test]
    public function it_handles_a_single_split_value_and_dont_use_original_value(): void
    {
        $settings = Scout::$plugin->getSettings();
        $settings->useOriginalRecordIfSplitValueIsArrayOfOne = false;

        $engine = $this->engine;

        $objects = [
            [
                'objectID' => 1,
                'title' => 'One',
                'body' => [
                    'Paragraph 1',
                ],
            ],
        ];

        $this->assertEqualsCanonicalizing(
            [
                'save' => [
                    [
                        'objectID' => 1,
                        'title' => 'One',
                        'body' => 'Paragraph 1',
                        'distinctID' => 1,
                    ],
                ],
                'delete' => [
                    [
                        'objectID' => 1,
                        'title' => 'One',
                        'body' => [
                            'Paragraph 1',
                        ],
                    ],
                ],
            ],
            $engine->splitObjects($objects)
        );
    }

    #[Test]
    public function it_handles_multiple_split_fields(): void
    {
        $engine = $this->engine;

        $objects = [
            [
                'objectID' => 1,
                'title' => 'One',
                'body' => [
                    'Paragraph 1',
                    'Paragraph 2',
                    'Paragraph 3',
                ],
                'article' => [
                    'Paragraph 1',
                    'Paragraph 2',
                    'Paragraph 3',
                ],
            ],
        ];

        $this->assertEqualsCanonicalizing([
            'save' => [
                ['objectID' => '1_0', 'title' => 'One', 'body' => 'Paragraph 1', 'article' => 'Paragraph 1', 'distinctID' => 1],
                ['objectID' => '1_1', 'title' => 'One', 'body' => 'Paragraph 1', 'article' => 'Paragraph 2', 'distinctID' => 1],
                ['objectID' => '1_2', 'title' => 'One', 'body' => 'Paragraph 1', 'article' => 'Paragraph 3', 'distinctID' => 1],
                ['objectID' => '1_3', 'title' => 'One', 'body' => 'Paragraph 2', 'article' => 'Paragraph 1', 'distinctID' => 1],
                ['objectID' => '1_4', 'title' => 'One', 'body' => 'Paragraph 2', 'article' => 'Paragraph 2', 'distinctID' => 1],
                ['objectID' => '1_5', 'title' => 'One', 'body' => 'Paragraph 2', 'article' => 'Paragraph 3', 'distinctID' => 1],
                ['objectID' => '1_6', 'title' => 'One', 'body' => 'Paragraph 3', 'article' => 'Paragraph 1', 'distinctID' => 1],
                ['objectID' => '1_7', 'title' => 'One', 'body' => 'Paragraph 3', 'article' => 'Paragraph 2', 'distinctID' => 1],
                ['objectID' => '1_8', 'title' => 'One', 'body' => 'Paragraph 3', 'article' => 'Paragraph 3', 'distinctID' => 1],
            ],
            'delete' => [
                [
                    'objectID' => 1,
                    'title' => 'One',
                    'body' => [
                        'Paragraph 1',
                        'Paragraph 2',
                        'Paragraph 3',
                    ],
                    'article' => [
                        'Paragraph 1',
                        'Paragraph 2',
                        'Paragraph 3',
                    ],
                ],
            ],
        ], $engine->splitObjects($objects));
    }
}
