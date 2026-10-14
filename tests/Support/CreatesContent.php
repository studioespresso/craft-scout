<?php

namespace rias\scout\tests\Support;

use CraftCms\Cms\Edition;
use CraftCms\Cms\Entry\Data\EntryType;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Field\Contracts\FieldInterface;
use CraftCms\Cms\Field\Entries as EntriesField;
use CraftCms\Cms\FieldLayout\FieldLayout;
use CraftCms\Cms\FieldLayout\LayoutElements\CustomField;
use CraftCms\Cms\FieldLayout\LayoutElements\Entries\EntryTitleField;
use CraftCms\Cms\Section\Data\Section;
use CraftCms\Cms\Section\Data\SectionSiteSettings;
use CraftCms\Cms\Section\Enums\SectionType;
use CraftCms\Cms\Site\Data\Site;
use CraftCms\Cms\Support\Facades\Elements;
use CraftCms\Cms\Support\Facades\EntryTypes;
use CraftCms\Cms\Support\Facades\Fields;
use CraftCms\Cms\Support\Facades\Sections;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\User\Elements\User;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;

trait CreatesContent
{
    /**
     * @param  int[]|null  $siteIds  defaults to the primary site
     * @param  FieldInterface[]  $fields  custom fields for the entry type's layout
     */
    protected function createSection(string $handle, ?array $siteIds = null, array $fields = []): Section
    {
        $entryType = new EntryType(['name' => ucfirst($handle).' type', 'handle' => $handle.'Type']);
        $entryType->setFieldLayout(FieldLayout::createFromConfig([
            'type' => Entry::class,
            'tabs' => [[
                'name' => 'Content',
                'elements' => [
                    ['type' => EntryTitleField::class],
                    ...array_map(fn (FieldInterface $field) => ['type' => CustomField::class, 'fieldUid' => $field->uid], $fields),
                ],
            ]],
        ]));
        $this->assertTrue(EntryTypes::saveEntryType($entryType), json_encode($entryType->errors()->toArray()));

        $section = new Section(['name' => ucfirst($handle), 'handle' => $handle, 'type' => SectionType::Channel]);
        $section->setSiteSettings(array_map(fn (int $siteId) => new SectionSiteSettings([
            'siteId' => $siteId,
            'enabledByDefault' => true,
            'hasUrls' => true,
            'uriFormat' => "$handle/{slug}",
            'template' => "$handle/_entry",
        ]), $siteIds ?? [Sites::getPrimarySite()->id]));
        $section->setEntryTypes([$entryType]);
        $this->assertTrue(Sections::saveSection($section), json_encode($section->errors()->toArray()));

        return $section;
    }

    protected function createSite(string $handle): Site
    {
        $site = new Site([
            'groupId' => Sites::getPrimarySite()->groupId,
            'name' => ucfirst($handle),
            'handle' => $handle,
            'language' => 'en-US',
            'baseUrl' => "https://localhost/$handle/",
            'hasUrls' => true,
        ]);
        $this->assertTrue(Sites::saveSite($site), json_encode($site->errors()->toArray()));

        return $site;
    }

    protected function createUser(string $username): User
    {
        // Solo allows a single user, the one the install created
        Context::addHidden(Edition::class, Edition::Pro);

        $user = new User;
        $user->username = $username;
        $user->email = "$username@example.com";
        $this->assertTrue(Elements::saveElement($user), json_encode($user->errors()->toArray()));

        return $user;
    }

    protected function createEntriesField(string $handle = 'entryField'): EntriesField
    {
        $field = new EntriesField(['name' => 'Entry field', 'handle' => $handle]);
        $this->assertTrue(Fields::saveField($field), json_encode($field->errors()->toArray()));

        return $field;
    }

    protected function createEntry(Section $section, string $title = 'A new beginning.', array $attributes = []): Entry
    {
        $entry = new Entry([
            'sectionId' => $section->id,
            'typeId' => $section->getEntryTypes()[0]->id,
            'slug' => Str::slug($title),
            ...$attributes,
        ]);
        $entry->title = $title;
        $this->assertTrue(Elements::saveElement($entry), json_encode($entry->errors()->toArray()));

        return $entry;
    }
}
