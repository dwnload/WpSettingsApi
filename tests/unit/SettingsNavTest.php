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
    private const string SIDEBAR_BOX = '<div class="sidebar-box"></div>';

    /**
     * Register more sections than the old per-section priorities could fit before the closing tag.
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
     * Every tab is inside the menu list, and a sidebar box hooked at the default priority comes after it.
     */
    public function testMenuIsOneListBeforeOtherSidebars(): void
    {
        \add_action(ActionHookName::SETTINGS_SETTINGS_SIDEBARS, static function (): void {
            echo self::SIDEBAR_BOX; // phpcs:ignore WordPress.XSS.EscapeOutput.OutputNotEscaped
        });

        $api = new WpSettingsApi(new PluginSettings(['menu_slug' => self::MENU_SLUG]));
        // The view runs in the WpSettingsApi object (it uses $this), so the closure can't be static.
        // phpcs:ignore
        Closure::bind(function (): void {
            include \dirname(__DIR__, 2) . '/src/views/setting/nav.php';
        }, $api, WpSettingsApi::class)();

        \ob_start();
        \do_action(ActionHookName::SETTINGS_SETTINGS_SIDEBARS, $api);
        $html = (string)\ob_get_clean();

        $list_end = \strpos($html, '</ul>');
        $this->assertNotFalse($list_end);
        $this->assertSame(self::SECTION_COUNT, \substr_count(\substr($html, 0, $list_end), '<li>'));
        $this->assertSame(0, \substr_count(\substr($html, $list_end), '<li>'));
        $this->assertGreaterThan($list_end, \strpos($html, self::SIDEBAR_BOX));
    }
}
