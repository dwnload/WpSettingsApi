<?php declare(strict_types=1);

namespace Dwnload\Tests\WpSettingsApi;

use Dwnload\WpSettingsApi\Api\SettingField;
use Dwnload\WpSettingsApi\Settings\FieldTypes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Class FileFieldTest
 * @package Dwnload\Tests\WpSettingsApi
 */
#[CoversClass(FieldTypes::class)]
class FileFieldTest extends TestCase
{

    /**
     * The Remove button shows only when the field has a value.
     */
    public function testRemoveButton(): void
    {
        $this->assertStringContainsString(
            'wpMediaRemove" type="button" aria-label="Remove image">Remove</button>',
            $this->render('image', 'https://example.com/logo.png')
        );
        $this->assertStringContainsString(
            'wpMediaRemove" type="button" aria-label="Remove image" hidden>Remove</button>',
            $this->render('image', '')
        );
        $this->assertStringContainsString(
            'wpMediaRemove" type="button" aria-label="Remove file">Remove</button>',
            $this->render('file', 'https://example.com/terms.pdf')
        );
    }

    /**
     * Render a file or image field with a value.
     * @param string $method
     * @param string $value
     * @return string
     */
    private function render(string $method, string $value): string
    {
        \ob_start();
        (new FieldTypes())->{$method}([
            SettingField::FIELD_OBJECT => new SettingField([
                SettingField::NAME => 'logo',
                SettingField::SECTION_ID => 'wp_settings_api_file_test',
                SettingField::TYPE => $method,
            ]),
            SettingField::VALUE => $value,
        ]);

        return (string)\ob_get_clean();
    }
}
