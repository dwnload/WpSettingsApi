<?php declare(strict_types=1);

namespace Dwnload\Tests\WpSettingsApi;

use Dwnload\WpSettingsApi\Api\SettingField;
use Dwnload\WpSettingsApi\Settings\FieldTypes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Class WysiwygFieldTest
 * @package Dwnload\Tests\WpSettingsApi
 */
#[CoversClass(FieldTypes::class)]
class WysiwygFieldTest extends TestCase
{

    /**
     * Editor IDs only have lowercase letters, digits and underscores.
     */
    public function testEditorId(): void
    {
        $method = new ReflectionMethod(FieldTypes::class, 'getEditorId');
        $field = static fn(string $section_id, string $name): SettingField => new SettingField([
            SettingField::NAME => $name,
            SettingField::SECTION_ID => $section_id,
            SettingField::TYPE => FieldTypes::FIELD_TYPE_WYSIWYG,
        ]);

        $this->assertSame(
            'my_plugin_settings_welcome_text',
            $method->invoke(new FieldTypes(), $field('my_plugin_settings', 'welcome_text'))
        );
        $this->assertSame(
            'my_plugin_2_intro_body_',
            $method->invoke(new FieldTypes(), $field('My-Plugin-2', 'Intro[body]'))
        );
    }

    /**
     * The rendered editor uses the valid ID and keeps the field's input name.
     */
    public function testRenderedEditor(): void
    {
        $field = new SettingField([
            SettingField::NAME => 'intro',
            SettingField::SECTION_ID => 'My-Section',
            SettingField::TYPE => FieldTypes::FIELD_TYPE_WYSIWYG,
        ]);

        \ob_start();
        (new FieldTypes())->wysiwyg([SettingField::FIELD_OBJECT => $field, SettingField::VALUE => '<p>Hi</p>']);
        $html = (string)\ob_get_clean();

        $this->assertStringContainsString('id="my_section_intro"', $html);
        $this->assertStringContainsString('name="My-Section[intro]"', $html);
    }
}
