<?php declare(strict_types=1);

namespace Dwnload\Tests\WpSettingsApi;

use Dwnload\WpSettingsApi\Api\Options;
use Dwnload\WpSettingsApi\Api\PluginSettings;
use Dwnload\WpSettingsApi\Api\Repeater;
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
 * Class RepeaterTest
 * @package Dwnload\Tests\WpSettingsApi
 */
#[CoversClass(Repeater::class)]
#[CoversClass(Sanitize::class)]
class RepeaterTest extends TestCase
{

    private const string SECTION_ID = 'wp_settings_api_repeater_test';
    private const string FIELD_ID = 'contacts';

    /**
     * Register a repeater with one sub-field of each kind of sanitizing.
     */
    public function setUp(): void
    {
        $sub = static fn(string $name, string $type, array $extra = []): SettingField => new SettingField([
            SettingField::NAME => $name,
            SettingField::SECTION_ID => self::SECTION_ID,
            SettingField::TYPE => $type,
        ] + $extra);

        $repeater = new SettingField([
            SettingField::NAME => self::FIELD_ID,
            SettingField::SECTION_ID => self::SECTION_ID,
            SettingField::TYPE => FieldTypes::FIELD_TYPE_REPEATER,
        ]);
        $repeater->setFields([
            $sub('name', FieldTypes::FIELD_TYPE_TEXT),
            $sub('email', FieldTypes::FIELD_TYPE_EMAIL),
            $sub('site', FieldTypes::FIELD_TYPE_URL),
            $sub('notes', FieldTypes::FIELD_TYPE_TEXTAREA),
            $sub('plan', FieldTypes::FIELD_TYPE_SELECT, [
                SettingField::OPTIONS => ['basic' => 'Basic', 'pro' => 'Pro'],
            ]),
            $sub('active', FieldTypes::FIELD_TYPE_CHECKBOX),
            $sub('qty', FieldTypes::FIELD_TYPE_NUMBER),
            $sub('code', FieldTypes::FIELD_TYPE_TEXT, [
                SettingField::SANITIZE => static fn(mixed $value): string => strtoupper((string)$value),
            ]),
            $sub('bio', FieldTypes::FIELD_TYPE_WYSIWYG),
        ]);

        (new ReflectionProperty(FieldManager::class, 'settings_fields'))
            ->setValue(null, [self::SECTION_ID => [$repeater]]);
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
     * Repeater fields are sanitized by Sanitize::sanitizeRepeater().
     */
    public function testRepeaterFieldsUseRepeaterSanitizer(): void
    {
        $method = new ReflectionMethod(WpSettingsApi::class, 'getSanitizeCallback');
        $callback = $method->invoke(new WpSettingsApi(new PluginSettings([])), self::FIELD_ID);

        $this->assertSame(Sanitize::class . '::sanitizeRepeater', $callback);
    }

    /**
     * Supported and unsupported sub-field types.
     */
    public function testSupportedTypes(): void
    {
        $this->assertTrue(Repeater::isSupported(FieldTypes::FIELD_TYPE_TEXT));
        $this->assertTrue(Repeater::isSupported(FieldTypes::FIELD_TYPE_IMAGE));
        $this->assertFalse(Repeater::isSupported(FieldTypes::FIELD_TYPE_WYSIWYG));
        $this->assertFalse(Repeater::isSupported(FieldTypes::FIELD_TYPE_REPEATER));
        $this->assertFalse(Repeater::isSupported(FieldTypes::FIELD_TYPE_SECRET));
        // As set, and as SettingField::getType() returns it ("datetimeLocal").
        $datetime = (new SettingField())->setType(FieldTypes::FIELD_TYPE_DATETIME);
        $this->assertTrue(Repeater::isSupported(FieldTypes::FIELD_TYPE_DATETIME));
        $this->assertTrue(Repeater::isSupported($datetime->getType()));
        $this->assertTrue(Repeater::isTitleType($datetime->getType()));
        $this->assertFalse(Repeater::isTitleType(FieldTypes::FIELD_TYPE_CHECKBOX));
    }

    /**
     * Saved passwords render masked; the mask saved back (also after moving rows) keeps the stored password,
     * a new password replaces it, and stars typed into an added row are kept as typed.
     */
    public function testPasswordSubFieldsAreMasked(): void
    {
        $repeater = new SettingField([
            SettingField::NAME => 'accounts',
            SettingField::SECTION_ID => self::SECTION_ID,
            SettingField::TYPE => FieldTypes::FIELD_TYPE_REPEATER,
        ]);
        $repeater->setFields([
            new SettingField([
                SettingField::NAME => 'user',
                SettingField::SECTION_ID => self::SECTION_ID,
                SettingField::TYPE => FieldTypes::FIELD_TYPE_TEXT,
            ]),
            new SettingField([
                SettingField::NAME => 'pass',
                SettingField::SECTION_ID => self::SECTION_ID,
                SettingField::TYPE => FieldTypes::FIELD_TYPE_PASSWORD,
            ]),
        ]);
        (new ReflectionProperty(FieldManager::class, 'settings_fields'))
            ->setValue(null, [self::SECTION_ID => [$repeater]]);
        \update_option(self::SECTION_ID, ['accounts' => [
            ['user' => 'ada', 'pass' => 'hunter2secret'],
            ['user' => 'bob', 'pass' => 'pw'],
        ]]);

        \ob_start();
        (new FieldTypes())->repeater([SettingField::FIELD_OBJECT => $repeater]);
        $html = (string)\ob_get_clean();

        $this->assertStringNotContainsString('hunter2secret', $html);
        $this->assertStringNotContainsString('value="pw"', $html);
        $ada_mask = Options::obfuscate('hunter2secret');
        $bob_mask = Options::obfuscate('pw');
        $this->assertStringContainsString('value="' . $ada_mask . '"', $html);

        $rows = Sanitize::sanitizeRepeater([
            1 => ['user' => 'bob', 'pass' => $bob_mask],
            0 => ['user' => 'ada', 'pass' => $ada_mask],
            2 => ['user' => 'cy', 'pass' => '****typed'],
        ], [], 'accounts', self::SECTION_ID);
        $this->assertSame([
            ['user' => 'bob', 'pass' => 'pw'],
            ['user' => 'ada', 'pass' => 'hunter2secret'],
            ['user' => 'cy', 'pass' => '****typed'],
        ], $rows);

        $this->assertSame(
            [['user' => 'ada', 'pass' => 'newpass']],
            Sanitize::sanitizeRepeater([0 => ['user' => 'ada', 'pass' => 'newpass']], [], 'accounts', self::SECTION_ID)
        );
    }

    /**
     * A datetime-local sub-field renders as a datetime-local input (not the "isn't supported" note) and titles
     * its row.
     */
    public function testRenderDatetimeSubField(): void
    {
        $repeater = new SettingField([
            SettingField::NAME => 'events',
            SettingField::SECTION_ID => self::SECTION_ID,
            SettingField::TYPE => FieldTypes::FIELD_TYPE_REPEATER,
        ]);
        $repeater->setFields([
            new SettingField([
                SettingField::NAME => 'starts',
                SettingField::SECTION_ID => self::SECTION_ID,
                SettingField::TYPE => FieldTypes::FIELD_TYPE_DATETIME,
            ]),
        ]);
        \update_option(self::SECTION_ID, ['events' => [['starts' => '2026-12-31T20:00']]]);

        \ob_start();
        (new FieldTypes())->repeater([SettingField::FIELD_OBJECT => $repeater]);
        $html = (string)\ob_get_clean();

        $this->assertStringNotContainsString('supported in repeaters', $html);
        $this->assertStringContainsString('type="datetime-local"', $html);
        $this->assertStringContainsString('value="2026-12-31T20:00"', $html);
        $this->assertStringContainsString('<span class="FieldType_repeater__title">2026-12-31T20:00</span>', $html);
    }

    /**
     * Each sub-field is sanitized by its type or callback; empty rows and junk are dropped; rows re-indexed.
     */
    public function testSanitizeRows(): void
    {
        $rows = Sanitize::sanitizeRepeater([
            3 => [
                'name' => ' <b>Ada</b> ',
                'email' => 'not an email',
                'site' => 'javascript:alert(1)',
                'notes' => "Line one\nLine <em>two</em>",
                'plan' => 'enterprise',
                'active' => 'on',
                'qty' => '12abc',
                'code' => 'abc',
                'bio' => '<p>Not saved</p>',
                'extra' => 'not a sub-field',
            ],
            7 => ['name' => '', 'active' => 'off', 'plan' => ''],
            9 => 'not a row',
            12 => [
                'name' => 'Grace',
                'email' => 'grace@example.com',
                'plan' => 'pro',
                'active' => 'off',
                'qty' => '3',
            ],
        ], [], self::FIELD_ID);

        $this->assertCount(2, $rows);
        $this->assertSame([0, 1], array_keys($rows));
        $this->assertSame([
            'name' => 'Ada',
            'email' => '',
            'site' => '',
            'notes' => "Line one\nLine two",
            'plan' => '',
            'active' => 'on',
            'qty' => '',
            'code' => 'ABC',
        ], $rows[0]);
        $this->assertSame('grace@example.com', $rows[1]['email']);
        $this->assertSame('pro', $rows[1]['plan']);
        $this->assertSame('3', $rows[1]['qty']);
        $this->assertSame('off', $rows[1]['active']);
        $this->assertSame([], Sanitize::sanitizeRepeater('not rows', [], self::FIELD_ID));
    }

    /**
     * Rows render through the normal field renderers with row-indexed names and the stored values,
     * plus a template row and a note for unsupported sub-field types.
     */
    public function testRenderRows(): void
    {
        \update_option(self::SECTION_ID, [
            self::FIELD_ID => [['name' => 'Ada', 'plan' => 'pro', 'active' => 'on', 'notes' => "One\nTwo"]],
        ]);
        $fields = FieldManager::getFields()[self::SECTION_ID];

        \ob_start();
        (new FieldTypes())->repeater([SettingField::FIELD_OBJECT => $fields[0]]);
        $html = (string)\ob_get_clean();

        $name = self::SECTION_ID . '[' . self::FIELD_ID . ']';
        $this->assertMatchesRegularExpression(
            '/name="' . preg_quote($name, '/') . '\\[0\\]\\[name\\]"\\s+value="Ada"/',
            $html
        );
        $this->assertStringContainsString('<option value="pro" selected=\'selected\'>', $html);
        $this->assertStringContainsString('name="' . $name . '[0][active]" value="on" checked=\'checked\'', $html);
        $this->assertStringContainsString("One\nTwo</textarea>", $html);
        $this->assertStringContainsString('<span class="FieldType_repeater__title">Ada</span>', $html);
        $this->assertStringContainsString('name="' . $name . '[' . Repeater::INDEX_PLACEHOLDER . '][name]"', $html);
        $this->assertStringContainsString('data-next-index="1"', $html);
        $this->assertStringContainsString('isn&#039;t supported in repeaters', $html);
        $this->assertStringNotContainsString('[0][bio]', $html);
    }

    /**
     * Options::getRepeaterRows() returns a list of rows.
     */
    public function testGetRepeaterRows(): void
    {
        \update_option(self::SECTION_ID, [self::FIELD_ID => [5 => ['name' => 'Ada'], 6 => 'junk']]);

        $this->assertSame([['name' => 'Ada']], Options::getRepeaterRows(self::FIELD_ID, self::SECTION_ID));
        $this->assertSame([], Options::getRepeaterRows('missing', self::SECTION_ID));
    }
}
