<?php declare(strict_types=1);

namespace Dwnload\Tests\WpSettingsApi;

use Dwnload\WpSettingsApi\Api\Options;
use Dwnload\WpSettingsApi\Api\PluginSettings;
use Dwnload\WpSettingsApi\Api\Sanitize;
use Dwnload\WpSettingsApi\Api\SettingField;
use Dwnload\WpSettingsApi\Settings\FieldManager;
use Dwnload\WpSettingsApi\Settings\FieldTypes;
use Dwnload\WpSettingsApi\WpSettingsApi;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;

/**
 * Class ObfuscatedFieldTest
 * @package Dwnload\Tests\WpSettingsApi
 */
#[CoversClass(Options::class)]
#[CoversClass(Sanitize::class)]
#[CoversClass(WpSettingsApi::class)]
class ObfuscatedFieldTest extends TestCase
{

    private const string SECTION_ID = 'wp_settings_api_obfuscated_test';
    private const string OTHER_SECTION_ID = 'wp_settings_api_obfuscated_other';
    private const string FIELD_ID = 'api_key';

    /**
     * Register an obfuscated field with its own sanitize callback, and a text field with the same name in
     * another section.
     */
    public function setUp(): void
    {
        (new ReflectionProperty(FieldManager::class, 'settings_fields'))->setValue(null, [
            self::OTHER_SECTION_ID => [
                new SettingField([
                    SettingField::NAME => self::FIELD_ID,
                    SettingField::SECTION_ID => self::OTHER_SECTION_ID,
                    SettingField::TYPE => FieldTypes::FIELD_TYPE_TEXTAREA,
                ]),
            ],
            self::SECTION_ID => [
                (new SettingField([
                    SettingField::NAME => self::FIELD_ID,
                    SettingField::SECTION_ID => self::SECTION_ID,
                    SettingField::TYPE => FieldTypes::FIELD_TYPE_PASSWORD,
                    SettingField::SANITIZE => static fn(mixed $value): string => \strtoupper((string)$value),
                ]))->setObfuscate(),
            ],
        ]);
        \delete_option(self::SECTION_ID);
    }

    /**
     * Teardown.
     */
    public function tearDown(): void
    {
        (new ReflectionProperty(FieldManager::class, 'settings_fields'))->setValue(null, []);
        \delete_option(self::SECTION_ID);
    }

    /**
     * Stored values and how they're masked.
     * @return array<string, array{string, string}>
     */
    public static function maskedValues(): array
    {
        return [
            'short value is hidden' => ['1234', '****4'],
            'seven characters' => ['abcdefg', '******g'],
            'nine characters' => ['abcdefghi', '*******hi'],
            'long value shows six' => ['sk_live_abcdef123456789012', '********************789012'],
            'multibyte' => ['pässwörd', '******rd'],
        ];
    }

    /**
     * Every masked value has enough stars to be recognized (and kept) when the form is saved unchanged.
     */
    #[DataProvider('maskedValues')]
    public function testMaskedValueIsRecognized(string $value, string $masked): void
    {
        \update_option(self::SECTION_ID, [self::FIELD_ID => $value]);

        $this->assertSame($masked, Options::getObfuscatedOption(self::FIELD_ID, self::SECTION_ID));
        $this->assertTrue(Options::isObfuscated($masked));
        $this->assertSame($value, Sanitize::sanitizeObfuscated($masked, [], self::FIELD_ID, self::SECTION_ID));
    }

    /**
     * A new value goes through the field's own sanitize callback.
     */
    public function testNewValueUsesFieldCallback(): void
    {
        $this->assertSame('NEW-KEY', Sanitize::sanitizeObfuscated('new-key', [], self::FIELD_ID, self::SECTION_ID));
    }

    /**
     * Fields that share a name in different sections are each sanitized by their own section's field.
     */
    public function testSanitizerIsLookedUpInTheSavedSection(): void
    {
        $method = new ReflectionMethod(WpSettingsApi::class, 'sanitizeOptionsArray');
        $api = new WpSettingsApi(new PluginSettings([]));

        $this->assertSame(
            [self::FIELD_ID => 'NEW-KEY'],
            $method->invoke($api, [self::FIELD_ID => 'new-key'], self::SECTION_ID)
        );
        $this->assertSame(
            [self::FIELD_ID => "Line one\nLine two"],
            $method->invoke($api, [self::FIELD_ID => "Line one\nLine two"], self::OTHER_SECTION_ID)
        );
    }
}
