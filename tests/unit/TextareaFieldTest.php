<?php declare(strict_types=1);

namespace Dwnload\Tests\WpSettingsApi;

use Dwnload\WpSettingsApi\Api\SettingField;
use Dwnload\WpSettingsApi\Settings\FieldTypes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Class TextareaFieldTest
 * @package Dwnload\Tests\WpSettingsApi
 */
#[CoversClass(FieldTypes::class)]
class TextareaFieldTest extends TestCase
{

    private const string SECTION_ID = 'wp_settings_api_textarea_test';

    /**
     * Saved backslashes are shown as they are, so saving the form again keeps them.
     */
    public function testTextareaKeepsBackslashes(): void
    {
        $field = new SettingField([
            SettingField::NAME => 'notes',
            SettingField::SECTION_ID => self::SECTION_ID,
            SettingField::TYPE => FieldTypes::FIELD_TYPE_TEXTAREA,
        ]);

        \ob_start();
        (new FieldTypes())->textarea([
            SettingField::FIELD_OBJECT => $field,
            SettingField::VALUE => 'C:\\Users\\me and \\d+ "quoted"',
        ]);
        $html = (string)\ob_get_clean();

        $this->assertStringContainsString('>C:\\Users\\me and \\d+ &quot;quoted&quot;</textarea>', $html);
    }
}
