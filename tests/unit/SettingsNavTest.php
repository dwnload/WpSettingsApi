<?php declare(strict_types=1);

namespace Dwnload\Tests\WpSettingsApi;

use Closure;
use Dwnload\WpSettingsApi\ActionHookName;
use Dwnload\WpSettingsApi\Api\PluginSettings;
use Dwnload\WpSettingsApi\Api\SettingSection;
use Dwnload\WpSettingsApi\Settings\SectionManager;
use Dwnload\WpSettingsApi\WpSettingsApi;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * Class SettingsNavTest
 * @package Dwnload\Tests\WpSettingsApi
 */
#[CoversNothing]
class SettingsNavTest extends TestCase
{

    private const string MENU_SLUG = 'wp-settings-api-nav-test';
    private const int SECTION_COUNT = 25;

    /**
     * Register sections.
     */
    public function setUp(): void
    {
        $sections = [];
        for ($i = 0; $i < self::SECTION_COUNT; $i++) {
            $sections[] = new SettingSection([
                SettingSection::SECTION_ID => 'nav_test_section_' . $i,
                SettingSection::SECTION_TITLE => 'Section ' . $i,
            ]);
        }
        (new ReflectionProperty(SectionManager::class, 'settings_sections'))
            ->setValue(null, [self::MENU_SLUG => $sections]);
    }

    /**
     * Teardown.
     */
    public function tearDown(): void
    {
        (new ReflectionProperty(SectionManager::class, 'settings_sections'))->setValue(null, []);
        \remove_all_actions(ActionHookName::SETTINGS_SETTINGS_SIDEBARS);
    }

    /**
     * The menu is one list with every tab, printed directly rather than through the sidebar hook.
     */
    public function testMenuIsOneList(): void
    {
        $api = new WpSettingsApi(new PluginSettings(['menu_slug' => self::MENU_SLUG]));

        \ob_start();
        // The view runs in the WpSettingsApi object (it uses $this), so the closure can't be static.
        // phpcs:ignore
        Closure::bind(function (): void {
            include \dirname(__DIR__, 2) . '/src/views/setting/nav.php';
        }, $api, WpSettingsApi::class)();
        $html = \trim((string)\ob_get_clean());

        $this->assertStringStartsWith('<ul class="Dwnload_WP_Settings_Api__menu">', $html);
        $this->assertStringEndsWith('</ul>', $html);
        $this->assertSame(self::SECTION_COUNT, \substr_count($html, '<li>'));
        $this->assertFalse(\has_action(ActionHookName::SETTINGS_SETTINGS_SIDEBARS));
    }
}
