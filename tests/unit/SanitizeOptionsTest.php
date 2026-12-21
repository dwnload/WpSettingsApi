<?php declare(strict_types=1);

namespace Dwnload\Tests\WpSettingsApi;

use Dwnload\WpSettingsApi\Api\PluginSettings;
use Dwnload\WpSettingsApi\Api\SettingField;
use Dwnload\WpSettingsApi\Settings\FieldManager;
use Dwnload\WpSettingsApi\Settings\FieldTypes;
use Dwnload\WpSettingsApi\WpSettingsApi;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;

/**
 * Class SanitizeOptionsTest
 * @package Dwnload\Tests\WpSettingsApi
 */
#[CoversClass(WpSettingsApi::class)]
class SanitizeOptionsTest extends TestCase
{

    private const string SECTION_ID = 'wp_settings_api_sanitize_test';

    /**
     * Register a text field, a textarea, a wysiwyg field, and a textarea with its own sanitize callback.
     */
    public function setUp(): void
    {
        $field = static fn(string $name, string $type, array $extra = []): SettingField => new SettingField([
            SettingField::NAME => $name,
            SettingField::SECTION_ID => self::SECTION_ID,
            SettingField::TYPE => $type,
        ] + $extra);

        (new ReflectionProperty(FieldManager::class, 'settings_fields'))->setValue(null, [
            self::SECTION_ID => [
                $field('title', FieldTypes::FIELD_TYPE_TEXT),
                $field('notes', FieldTypes::FIELD_TYPE_TEXTAREA),
                $field('content', FieldTypes::FIELD_TYPE_WYSIWYG),
                $field('custom', FieldTypes::FIELD_TYPE_TEXTAREA, [
                    SettingField::SANITIZE => static fn(mixed $value): string => 'custom:' . (string)$value,
                ]),
            ],
        ]);
    }

    /**
     * Teardown.
     */
    public function tearDown(): void
    {
        (new ReflectionProperty(FieldManager::class, 'settings_fields'))->setValue(null, []);
    }

    /**
     * Textareas keep their line breaks and wysiwyg fields their post HTML; text fields keep neither; a field's
     * own callback still wins.
     */
    public function testTextareaAndWysiwygSanitizing(): void
    {
        $method = new ReflectionMethod(WpSettingsApi::class, 'sanitizeOptionsArray');
        $options = $method->invoke(new WpSettingsApi(new PluginSettings([])), [
            'title' => "Line one\nLine <b>two</b>",
            'notes' => "Line one\nLine <b>two</b>\n\nLine four",
            'custom' => "a\nb",
            'content' => '<p>Hi <strong>there</strong> <a href="https://example.com">link</a></p>' .
                '<script>alert(1)</script>',
        ]);

        $this->assertSame('Line one Line two', $options['title']);
        $this->assertSame("Line one\nLine two\n\nLine four", $options['notes']);
        $this->assertSame("custom:a\nb", $options['custom']);
        $this->assertSame(
            '<p>Hi <strong>there</strong> <a href="https://example.com">link</a></p>',
            $options['content']
        );
    }

    /**
     * A section that isn't an array keeps its stored settings; an empty submission saves an empty section.
     */
    public function testNonArraySectionKeepsStoredSettings(): void
    {
        \update_option(self::SECTION_ID, ['title' => 'Kept']);
        $method = new ReflectionMethod(WpSettingsApi::class, 'sanitizeOptionsArray');
        $api = new WpSettingsApi(new PluginSettings([]));

        $this->assertSame(['title' => 'Kept'], $method->invoke($api, 'a string', self::SECTION_ID));
        $this->assertSame(['title' => 'Kept'], $method->invoke($api, '0', self::SECTION_ID));
        $this->assertSame([], $method->invoke($api, null, self::SECTION_ID));
        $this->assertSame([], $method->invoke($api, '', self::SECTION_ID));

        \delete_option(self::SECTION_ID);
    }

    /**
     * Numeric keys (e.g. `section[0]`) are sanitized like any other unregistered key instead of a TypeError.
     */
    public function testNumericKeys(): void
    {
        $method = new ReflectionMethod(WpSettingsApi::class, 'sanitizeOptionsArray');
        $options = $method->invoke(
            new WpSettingsApi(new PluginSettings([])),
            [0 => '<b>zero</b>', 'title' => '<i>Title</i>'],
            self::SECTION_ID
        );

        $this->assertSame([0 => 'zero', 'title' => 'Title'], $options);
    }
}
