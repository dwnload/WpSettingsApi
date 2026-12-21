<?php declare(strict_types=1);

namespace Dwnload\Tests\WpSettingsApi;

use Dwnload\WpSettingsApi\Api\PluginSettings;
use Dwnload\WpSettingsApi\Api\Sanitize;
use Dwnload\WpSettingsApi\Api\SettingField;
use Dwnload\WpSettingsApi\Settings\FieldManager;
use Dwnload\WpSettingsApi\Settings\FieldTypes;
use Dwnload\WpSettingsApi\WpSettingsApi;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;

/**
 * Class TypedSanitizeTest
 * @package Dwnload\Tests\WpSettingsApi
 */
#[CoversClass(Sanitize::class)]
#[CoversClass(WpSettingsApi::class)]
class TypedSanitizeTest extends TestCase
{

    private const string SECTION_ID = 'wp_settings_api_typed_sanitize_test';

    /**
     * Register one top-level field of each type that has its own sanitizing.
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
                $field('mail', FieldTypes::FIELD_TYPE_EMAIL),
                $field('site', FieldTypes::FIELD_TYPE_URL),
                $field('logo', FieldTypes::FIELD_TYPE_IMAGE),
                $field('qty', FieldTypes::FIELD_TYPE_NUMBER),
                $field('price', FieldTypes::FIELD_TYPE_NUMBER),
                $field('enabled', FieldTypes::FIELD_TYPE_CHECKBOX),
                $field('plan', FieldTypes::FIELD_TYPE_SELECT, [
                    SettingField::OPTIONS => ['basic' => 'Basic', 'pro' => 'Pro'],
                ]),
                $field('size', FieldTypes::FIELD_TYPE_RADIO, [SettingField::OPTIONS => [1 => 'Small', 2 => 'Medium']]),
                $field('days', FieldTypes::FIELD_TYPE_MULTICHECK, [
                    SettingField::OPTIONS => ['mon' => 'Monday', 'tue' => 'Tuesday'],
                ]),
                $field('tags', FieldTypes::FIELD_TYPE_MULTISELECT, [
                    SettingField::OPTIONS => ['Group' => ['a' => 'A', 'b' => 'B'], 'c' => 'C'],
                ]),
                $field('list', FieldTypes::FIELD_TYPE_TEXT_ARRAY),
                $field('custom', FieldTypes::FIELD_TYPE_EMAIL, [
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
     * Each type keeps only values it can hold; a field's own callback still wins.
     */
    public function testFieldsAreSanitizedByType(): void
    {
        $method = new ReflectionMethod(WpSettingsApi::class, 'sanitizeOptionsArray');
        $options = $method->invoke(new WpSettingsApi(new PluginSettings([])), [
            'mail' => 'not an email',
            'site' => 'javascript:alert(1)',
            'logo' => 'https://example.com/logo.png',
            'qty' => '12abc',
            'price' => '9.95',
            'enabled' => 'yes',
            'plan' => 'enterprise',
            'size' => '2',
            'days' => ['mon' => 'mon', 'sun' => 'sun'],
            'tags' => ['a', 'c', 'z'],
            'list' => [' <b>one</b> ', '', ' two'],
            'custom' => 'value',
        ], self::SECTION_ID);

        $this->assertSame('', $options['mail']);
        $this->assertSame('', $options['site']);
        $this->assertSame('https://example.com/logo.png', $options['logo']);
        $this->assertSame('', $options['qty']);
        $this->assertSame('9.95', $options['price']);
        $this->assertSame('off', $options['enabled']);
        $this->assertSame('', $options['plan']);
        $this->assertSame('2', $options['size']);
        $this->assertSame(['mon' => 'mon'], $options['days']);
        $this->assertSame(['a', 'c'], $options['tags']);
        $this->assertSame(['one', 'two'], $options['list']);
        $this->assertSame('custom:value', $options['custom']);
    }

    /**
     * Valid values are kept as submitted.
     */
    public function testValidValuesAreKept(): void
    {
        $fields = FieldManager::getFields()[self::SECTION_ID];

        $this->assertSame('ada@example.com', Sanitize::sanitizeType($fields[0], 'ada@example.com'));
        $this->assertSame('https://example.com', Sanitize::sanitizeType($fields[1], 'https://example.com'));
        $this->assertSame('on', Sanitize::sanitizeType($fields[5], 'on'));
        $this->assertSame('pro', Sanitize::sanitizeType($fields[6], 'pro'));
        $this->assertSame(['b'], Sanitize::sanitizeType($fields[9], ['b']));
    }

    /**
     * A text array with every value removed still renders a row to type in.
     */
    public function testEmptyTextArrayRendersOneRow(): void
    {
        \ob_start();
        (new FieldTypes())->textArray([
            SettingField::FIELD_OBJECT => FieldManager::getFields()[self::SECTION_ID][10],
            SettingField::VALUE => [],
        ]);
        $html = (string)\ob_get_clean();

        $this->assertSame(1, \substr_count($html, '<li '));
    }
}
