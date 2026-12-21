<?php declare(strict_types=1);

namespace Dwnload\Tests\WpSettingsApi;

use Dwnload\WpSettingsApi\Admin\AdminSettingsPage;
use Dwnload\WpSettingsApi\Api\AssetIntegrity;
use Dwnload\WpSettingsApi\Api\PluginSettings;
use Dwnload\WpSettingsApi\Api\Script;
use Dwnload\WpSettingsApi\WpSettingsApi;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Class AssetSourceTest
 * @package Dwnload\Tests\WpSettingsApi
 */
#[CoversClass(AdminSettingsPage::class)]
class AssetSourceTest extends TestCase
{

    private const string HANDLE = 'wp-settings-api-source-test';
    private const string MENU_SLUG = 'my-plugin-settings';
    private const string TAG = '<script id="%1$s-js-before">var a;</script><script src="a.js" id="%1$s-js"></script>';

    private AdminSettingsPage $page;

    /**
     * Enqueue a script the way the settings page does.
     */
    public function setUp(): void
    {
        $this->page = new AdminSettingsPage(
            new WpSettingsApi(new PluginSettings(['menu_slug' => self::MENU_SLUG]))
        );
        new ReflectionMethod($this->page, 'enqueueScripts')->invoke($this->page, [
            new Script([
                Script::HANDLE => self::HANDLE,
                Script::SRC => 'https://example.com/a.js',
                Script::DEPENDENCIES => [],
                Script::VERSION => '1.0.0',
                Script::IN_FOOTER => true,
            ]),
        ]);
    }

    /**
     * Teardown.
     */
    public function tearDown(): void
    {
        \wp_dequeue_script(self::HANDLE);
        \wp_deregister_script(self::HANDLE);
    }

    /**
     * Our tags name the settings page's plugin, the running copy of the package and its version, once and only on
     * the asset's own tag. No server path is printed.
     */
    public function testSourceAttributes(): void
    {
        $tag = $this->addSourceAttributes(\sprintf(self::TAG, self::HANDLE), self::HANDLE);
        [$inline, $script] = \explode('</script>', $tag);

        $this->assertStringNotContainsString(AdminSettingsPage::ATTRIBUTE_PLUGIN, $inline);
        $this->assertStringContainsString(
            \sprintf('%s="%s"', AdminSettingsPage::ATTRIBUTE_PLUGIN, self::MENU_SLUG),
            $script
        );
        $this->assertStringContainsString(
            \sprintf('%s="%s"', AdminSettingsPage::ATTRIBUTE_VERSION, WpSettingsApi::VERSION),
            $script
        );
        // The tests run the package outside a plugin.
        $this->assertStringContainsString(
            \sprintf('%s="%s"', AdminSettingsPage::ATTRIBUTE_SOURCE, AssetIntegrity::PACKAGE_NAME),
            $script
        );
    }

    /**
     * Other plugins' (and core's) tags aren't changed.
     */
    public function testOtherTagsAreUnchanged(): void
    {
        $tag = \sprintf(self::TAG, 'another-script');

        $this->assertSame($tag, $this->addSourceAttributes($tag, 'another-script'));
    }

    /**
     * Run a tag through the loader tag filter callback.
     * @param string $tag
     * @param string $handle
     * @return string
     */
    private function addSourceAttributes(string $tag, string $handle): string
    {
        return new ReflectionMethod($this->page, 'addSourceAttributes')->invoke($this->page, $tag, $handle);
    }
}
