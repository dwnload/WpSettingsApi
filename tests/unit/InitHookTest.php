<?php

declare(strict_types=1);

namespace Dwnload\Tests\WpSettingsApi;

use Dwnload\WpSettingsApi\Api\PluginSettings;
use Dwnload\WpSettingsApi\Api\SettingField;
use Dwnload\WpSettingsApi\Api\SettingSection;
use Dwnload\WpSettingsApi\Settings\FieldManager;
use Dwnload\WpSettingsApi\Settings\SectionManager;
use Dwnload\WpSettingsApi\SettingsApiFactory;
use Dwnload\WpSettingsApi\WpSettingsApi;
use PHPUnit\Framework\TestCase;
use function add_action;
use function array_map;
use function do_action;
use function remove_all_actions;
use function sprintf;

/**
 * Class InitHookTest
 * Several plugins use this package in one request, and each has its own instance listening to the same hook.
 * @package Dwnload\Tests\WpSettingsApi
 */
class InitHookTest extends TestCase
{

    private const array SLUGS = ['init-hook-one', 'init-hook-two', 'init-hook-three'];

    /**
     * Teardown.
     */
    public function tearDown(): void
    {
        remove_all_actions(WpSettingsApi::HOOK_INIT);
        foreach (self::SLUGS as $slug) {
            remove_all_actions(sprintf(WpSettingsApi::HOOK_INIT_SLUG__S, $slug));
        }
    }

    /**
     * Each plugin's sections and fields are registered once, on its own page only.
     */
    public function testSlugHookOnlyFiresForItsOwnInstance(): void
    {
        $instances = [];
        foreach (self::SLUGS as $slug) {
            $instances[] = $instance = new WpSettingsApi(
                SettingsApiFactory::create(['menu-slug' => $slug, PluginSettings::NETWORK => false])
            );
            $instance->addHooks();
            add_action(
                sprintf(WpSettingsApi::HOOK_INIT_SLUG__S, $slug),
                function (SectionManager $sections, FieldManager $fields, WpSettingsApi $api) use ($slug): void {
                    $this->assertTrue($api->isCurrentMenuSlug($slug));
                    $section_id = $sections->addSection(
                        new SettingSection([SettingSection::SECTION_ID => $slug, SettingSection::SECTION_TITLE => $slug])
                    );
                    $fields->addField(
                        new SettingField([SettingField::NAME => 'field', SettingField::SECTION_ID => $section_id])
                    );
                },
                10,
                3
            );
        }

        // What each instance does on `init`.
        foreach ($instances as $instance) {
            do_action(WpSettingsApi::HOOK_INIT, new SectionManager($instance), new FieldManager(), $instance);
        }

        foreach (self::SLUGS as $slug) {
            $this->assertSame(
                [$slug],
                array_map(
                    static fn(SettingSection $section): string => $section->getId(),
                    SectionManager::getSection($slug)
                )
            );
            $this->assertCount(1, FieldManager::getFields()[$slug]);
        }
    }
}
