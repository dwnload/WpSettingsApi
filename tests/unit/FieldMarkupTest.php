<?php declare(strict_types=1);

namespace Dwnload\Tests\WpSettingsApi;

use Dwnload\WpSettingsApi\Api\SettingField;
use Dwnload\WpSettingsApi\Settings\FieldTypes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Class FieldMarkupTest
 * @package Dwnload\Tests\WpSettingsApi
 */
#[CoversClass(FieldTypes::class)]
class FieldMarkupTest extends TestCase
{

    private const string SECTION_ID = 'wp_settings_api_markup_test';
    private const string DESCRIPTION = 'Mentions datetimeLocal and textArray.';

    /**
     * Color fields keep the field's own classes and don't change the registered field.
     */
    public function testColorKeepsClassesAndField(): void
    {
        $field = $this->field('brand', FieldTypes::FIELD_TYPE_COLOR)->setAttributes(['class' => ['my-class']]);
        $html = $this->render('color', $field, '#ffffff');

        $this->assertStringContainsString('class="regular-text my-class color-picker"', $html);
        $this->assertSame(FieldTypes::FIELD_TYPE_COLOR, $field->getType());
        $this->assertSame(['class' => ['my-class']], $field->getAttributes());
    }

    /**
     * Datetime fields fix only the input type and wrapper class, not the value or description.
     */
    public function testDatetimeOnlyFixesTypeAndClass(): void
    {
        $field = $this->field('starts', FieldTypes::FIELD_TYPE_DATETIME);
        $html = $this->render('datetimeLocal', $field, '2026-12-31T20:00');

        $this->assertStringContainsString('<div class="FieldType_datetime-local"><input type="datetime-local"', $html);
        $this->assertStringContainsString(self::DESCRIPTION, $html);
    }

    /**
     * Text array rows get their own IDs, and values aren't rewritten.
     */
    public function testTextArrayRows(): void
    {
        $field = $this->field('list', FieldTypes::FIELD_TYPE_TEXT_ARRAY);
        $html = $this->render('textArray', $field, ['one', 'textArray']);
        $id = self::SECTION_ID . '[list]';

        $this->assertStringContainsString('id="' . $id . '[0]"', $html);
        $this->assertStringContainsString('id="' . $id . '[1]"', $html);
        $this->assertStringContainsString('value="textArray"', $html);
        $this->assertStringContainsString(self::DESCRIPTION, $html);
    }

    /**
     * Multiselects have no size attribute (the field size is a class name, not a row count).
     */
    public function testMultiselectHasNoSizeAttribute(): void
    {
        $field = $this->field('tags', FieldTypes::FIELD_TYPE_MULTISELECT)->setOptions(['a' => 'A']);

        $this->assertStringNotContainsString(' size=', $this->render('multiselect', $field, []));
    }

    /**
     * A field in the test section.
     * @param string $name
     * @param string $type
     * @return SettingField
     */
    private function field(string $name, string $type): SettingField
    {
        return new SettingField([
            SettingField::NAME => $name,
            SettingField::SECTION_ID => self::SECTION_ID,
            SettingField::TYPE => $type,
        ]);
    }

    /**
     * Render a field with a value.
     * @param string $method
     * @param SettingField $field
     * @param mixed $value
     * @return string
     */
    private function render(string $method, SettingField $field, mixed $value): string
    {
        \ob_start();
        (new FieldTypes())->{$method}([
            SettingField::FIELD_OBJECT => $field,
            SettingField::VALUE => $value,
            SettingField::DESC => self::DESCRIPTION,
        ]);

        return (string)\ob_get_clean();
    }
}
