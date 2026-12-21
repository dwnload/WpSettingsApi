<?php declare(strict_types=1);

namespace Dwnload\Tests\WpSettingsApi;

use Dwnload\WpSettingsApi\Api\PluginSettings;
use Dwnload\WpSettingsApi\WpSettingsApi;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Class PageSlugTest
 * @package Dwnload\Tests\WpSettingsApi
 */
#[CoversClass(WpSettingsApi::class)]
class PageSlugTest extends TestCase
{

    private const string MENU_SLUG = 'wp-settings-api-slug-test';
    private const string PAGE_SLUG = 'my-plugin-settings';

    /**
     * Teardown.
     */
    public function tearDown(): void
    {
        \remove_all_filters(WpSettingsApi::FILTER_OPTIONS_PAGE_SLUG);
    }

    /**
     * Without the filter the page slug is the menu slug.
     */
    public function testPageSlugDefaultsToMenuSlug(): void
    {
        $api = $this->getApi();

        $this->assertSame(self::MENU_SLUG, $api->getPageSlug());
        $this->assertTrue($api->isCurrentMenuSlug(self::MENU_SLUG));
        $this->assertFalse($api->isCurrentMenuSlug(self::PAGE_SLUG));
    }

    /**
     * The filtered page slug is used for the page, and both slugs match the instance; the save action stays
     * keyed by the menu slug.
     */
    public function testFilteredPageSlug(): void
    {
        \add_filter(
            WpSettingsApi::FILTER_OPTIONS_PAGE_SLUG,
            static fn(string $slug, PluginSettings $settings): string => $settings->getMenuSlug() === self::MENU_SLUG ?
                self::PAGE_SLUG :
                $slug,
            10,
            2
        );
        $api = $this->getApi();

        $this->assertSame(self::PAGE_SLUG, $api->getPageSlug());
        $this->assertTrue($api->isCurrentMenuSlug(self::MENU_SLUG));
        $this->assertTrue($api->isCurrentMenuSlug(self::PAGE_SLUG));
        $this->assertStringEndsWith(self::MENU_SLUG, $api->getNetworkSaveAction());
    }

    /**
     * An empty or non-string filter result falls back to the menu slug.
     */
    public function testInvalidFilteredSlugFallsBack(): void
    {
        \add_filter(WpSettingsApi::FILTER_OPTIONS_PAGE_SLUG, '__return_empty_string');

        $this->assertSame(self::MENU_SLUG, $this->getApi()->getPageSlug());
    }

    /**
     * A settings API instance with the test menu slug.
     * @return WpSettingsApi
     */
    private function getApi(): WpSettingsApi
    {
        return new WpSettingsApi(new PluginSettings(['menu_slug' => self::MENU_SLUG]));
    }
}
