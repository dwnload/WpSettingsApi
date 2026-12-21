<?php

declare(strict_types=1);

namespace Dwnload\WpSettingsApi\Admin;

use Dwnload\WpSettingsApi\ActionHookName;
use Dwnload\WpSettingsApi\Api\AssetIntegrity;
use Dwnload\WpSettingsApi\Api\LocalizeScripts;
use Dwnload\WpSettingsApi\Api\Script;
use Dwnload\WpSettingsApi\Api\SettingField;
use Dwnload\WpSettingsApi\Api\SettingSection;
use Dwnload\WpSettingsApi\Api\Style;
use Dwnload\WpSettingsApi\Settings\FieldManager;
use Dwnload\WpSettingsApi\Settings\FieldTypes;
use Dwnload\WpSettingsApi\Settings\SectionManager;
use Dwnload\WpSettingsApi\WpSettingsApi;
use ReflectionClass;
use TheFrosty\WpUtilities\Plugin\HooksTrait;
use function apply_filters;
use function defined;
use function did_action;
use function dirname;
use function do_action;
use function esc_attr;
use function is_array;
use function is_readable;
use function is_string;
use function plugin_basename;
use function preg_quote;
use function preg_replace_callback;
use function sprintf;
use function str_replace;
use function strtok;
use function trim;
use function wp_add_inline_script;
use function wp_create_nonce;
use function wp_enqueue_media;
use function wp_enqueue_script;
use function wp_enqueue_style;
use function wp_localize_script;
use function wp_normalize_path;
use function wp_register_script;
use function wp_register_style;
use function wp_script_is;
use function wp_style_is;
use const SCRIPT_DEBUG;

/**
 * Class AdminSettingsPage
 * @package Dwnload\WpSettingsApi\Admin
 */
class AdminSettingsPage
{

    use HooksTrait;

    /**
     * Attributes on the script and style tags this package enqueues, naming the plugin whose settings page it is,
     * the plugin (path) whose bundled copy of this package is running, and that copy's version.
     */
    public const string ATTRIBUTE_PLUGIN = 'data-wp-settings-api-plugin';
    public const string ATTRIBUTE_SOURCE = 'data-wp-settings-api-source';
    public const string ATTRIBUTE_VERSION = 'data-wp-settings-api-version';

    /**
     * Bundled copy of https://github.com/kallookoo/wp-color-picker-alpha (src/ and dist/ files, unchanged).
     * To update: copy both files into src/assets/js/ and bump the version here.
     */
    public const string COLOR_PICKER_ALPHA_HANDLE = 'wp-color-picker-alpha';
    public const string COLOR_PICKER_ALPHA_VERSION = '3.0.4';

    /**
     * SRI hashes keyed by CDN asset URL.
     * @var array<string, string> $integrity
     */
    private array $integrity = [];

    /**
     * Handles enqueued by this settings page.
     * @var array<string, true> $handles
     */
    private array $handles = [];

    /**
     * AdminSettingsPage constructor.
     * @param WpSettingsApi $wp_settings_api
     */
    public function __construct(private readonly WpSettingsApi $wp_settings_api)
    {
    }

    /**
     * Fire hooks needed on the Settings Page (only).
     */
    public function load(): void
    {
        do_action(WpSettingsApi::ACTION_PREFIX . 'settings_page_loaded');
        $this->addAction('admin_enqueue_scripts', [$this, 'adminEnqueueScripts'], 99);
        $this->addAction('admin_footer', [$this, 'localizeScripts'], 99);
        $this->addFilter('script_loader_tag', [$this, 'addIntegrityAttributes'], 10, 3);
        $this->addFilter('style_loader_tag', [$this, 'addIntegrityAttributes'], 10, 3);
        $this->addFilter('script_loader_tag', [$this, 'addSourceAttributes'], 10, 2);
        $this->addFilter('style_loader_tag', [$this, 'addSourceAttributes'], 10, 2);
    }

    /**
     * Enqueue scripts and styles for the Settings page.
     */
    protected function adminEnqueueScripts(): void
    {
        $field_types = $this->getFieldTypes();
        /**
         * Load the color picker (core's wpColorPicker with the alpha add-on) on this settings page.
         * Defaults to true only when the page has a color or coloralpha field.
         * @param bool $load_color_picker
         */
        $load_color_picker = (bool)apply_filters(
            WpSettingsApi::FILTER_PREFIX . 'load_color_picker',
            isset($field_types[FieldTypes::FIELD_TYPE_COLOR]) || isset($field_types[FieldTypes::FIELD_TYPE_COLOR_ALPHA])
        );
        /**
         * Load the media library (wp_enqueue_media()) and the media uploader on this settings page.
         * Defaults to true only when the page has a file or image field.
         * @param bool $load_media
         */
        $load_media = (bool)apply_filters(
            WpSettingsApi::FILTER_PREFIX . 'load_media',
            isset($field_types[FieldTypes::FIELD_TYPE_FILE]) || isset($field_types[FieldTypes::FIELD_TYPE_IMAGE])
        );

        /** WordPress Core */
        if ($load_media && !did_action('wp_enqueue_media')) {
            wp_enqueue_media();
        }

        $use_local = apply_filters(WpSettingsApi::FILTER_PREFIX . 'use_local_scripts', false);
        $version = (string)apply_filters(WpSettingsApi::FILTER_PREFIX . 'scripts_version', WpSettingsApi::VERSION);
        /**
         * Add Subresource Integrity to CDN assets. Only possible when the installed package is the
         * same version as the CDN tag, because the hash is taken from the local copy of each file.
         * @param bool $use_integrity Defaults to true.
         */
        $use_integrity = !$use_local &&
            apply_filters(WpSettingsApi::FILTER_PREFIX . 'asset_integrity', true) === true &&
            AssetIntegrity::matchesInstalledVersion($version);
        $get_src = function (string $path) use ($use_local, $use_integrity, $version): string {
            if ($use_local) {
                return $this->wp_settings_api->getPlugin()->getUrl($path);
            }

            $debug = defined('SCRIPT_DEBUG') && SCRIPT_DEBUG;
            $min = str_replace(['.css', '.js'], ['.min.css', '.min.js'], $path);
            // A .min file shipped in this package can be hashed; otherwise jsDelivr generates the .min file,
            // which can't be, so with integrity on the exact (unminified) file is served instead.
            $has_local_min = is_readable(dirname(__DIR__, 2) . '/' . $min);
            $file = match (true) {
                $debug === true => $path,
                $has_local_min => $min,
                $use_integrity => $path,
                default => $min,
            };
            $hash = $use_integrity ? AssetIntegrity::getHash($file) : null;
            $src = sprintf('https://cdn.jsdelivr.net/gh/dwnload/wpSettingsApi@%s/%s', $version, $file);
            if ($hash !== null) {
                $this->integrity[$src] = $hash;
            }

            return $src;
        };

        /**
         * Scripts
         */
        $default_scripts = [];
        if ($load_color_picker) {
            $default_scripts[] = new Script([
                Script::HANDLE => self::COLOR_PICKER_ALPHA_HANDLE,
                Script::SRC => $get_src('src/assets/js/wp-color-picker-alpha.js'),
                Script::DEPENDENCIES => ['jquery', 'wp-color-picker'],
                Script::VERSION => self::COLOR_PICKER_ALPHA_VERSION,
                Script::IN_FOOTER => true,
            ]);
        }
        $default_scripts[] = new Script([
            Script::HANDLE => WpSettingsApi::ADMIN_SCRIPT_HANDLE,
            Script::SRC => $get_src('src/assets/js/admin.js'),
            Script::DEPENDENCIES => $load_color_picker ? ['jquery', self::COLOR_PICKER_ALPHA_HANDLE] : [],
            Script::VERSION => $this->wp_settings_api->getPluginInfo()->getVersion(),
            Script::IN_FOOTER => true,
        ]);
        if ($load_media) {
            $default_scripts[] = new Script([
                Script::HANDLE => WpSettingsApi::ADMIN_MEDIA_HANDLE,
                Script::SRC => $get_src('src/assets/js/wp-media-uploader.js'),
                Script::DEPENDENCIES => ['media-views'],
                Script::VERSION => $this->wp_settings_api->getPluginInfo()->getVersion(),
                Script::IN_FOOTER => true,
            ]);
        }

        $scripts = apply_filters(ActionHookName::ADMIN_SETTINGS_ADMIN_SCRIPTS, $default_scripts);
        $this->enqueueScripts($scripts);

        /**
         * Styles
         */
        $default_styles = [
            new Style([
                Style::HANDLE => WpSettingsApi::ADMIN_STYLE_HANDLE,
                Style::SRC => $get_src('src/assets/css/admin.css'),
                Style::DEPENDENCIES => $load_color_picker ? ['wp-color-picker'] : [],
                Style::VERSION => $this->wp_settings_api->getPluginInfo()->getVersion(),
                Style::MEDIA => 'screen',
            ]),
        ];

        $styles = apply_filters(ActionHookName::ADMIN_SETTINGS_ADMIN_STYLES, $default_styles);
        $this->enqueueStyles($styles);
    }

    /**
     * Localize PHP objects to pass to any page JS.
     */
    protected function localizeScripts(): void
    {
        $localize = new LocalizeScripts();

        $localize->add('prefix', $this->wp_settings_api->getPluginInfo()->getPrefix());
        $localize->add('nonce', wp_create_nonce($this->wp_settings_api->getPluginInfo()->getNonce()));

        /**
         * Use this action hook to pass new objects into the script output.
         * @var string $value Empty string value.
         * @var LocalizeScripts $localize Use this object to add new localized values to the registered output.
         */
        do_action(ActionHookName::ADMIN_SETTINGS_LOCALIZE_SCRIPT, '', $localize);

        // The $handle needs to match the enqueued handle.
        wp_localize_script(WpSettingsApi::ADMIN_SCRIPT_HANDLE, Script::OBJECT_NAME, $localize->getAllVars());
    }

    /**
     * Helper to enqueue scripts via proper registration.
     * @param Script[] $scripts An array af Script objects.
     * @uses wp_enqueue_script()
     * @uses wp_register_script()
     */
    protected function enqueueScripts(array $scripts): void
    {
        foreach ($scripts as $script) {
            $this->handles[$script->getHandle()] = true;
            if (!wp_script_is($script->getHandle(), 'registered')) {
                wp_register_script(
                    $script->getHandle(),
                    $script->getSrc(),
                    $script->getDependencies(),
                    $script->getVersion(),
                    $script->getInFooter()
                );
                wp_enqueue_script($script->getHandle());
                $this->addInlineScript($script);
                continue;
            }

            wp_enqueue_script($script->getHandle());
            $this->addInlineScript($script);
        }
    }

    /**
     * Helper to enqueue styles via proper registration.
     * @param Style[] $styles An array af Style objects.
     * @uses wp_enqueue_style()
     * @uses wp_register_style()
     */
    protected function enqueueStyles(array $styles): void
    {
        foreach ($styles as $style) {
            $this->handles[$style->getHandle()] = true;
            if (!wp_style_is($style->getHandle(), 'registered')) {
                wp_register_style(
                    $style->getHandle(),
                    $style->getSrc(),
                    $style->getDependencies(),
                    $style->getVersion(),
                    $style->getMedia()
                );
                wp_enqueue_style($style->getHandle());
                continue;
            }

            wp_enqueue_style($style->getHandle());
        }
    }

    /**
     * Add `integrity` and `crossorigin` attributes to the CDN script/style tags we enqueued.
     * @param string $tag The HTML tag.
     * @param string $handle The asset handle.
     * @param string $src The asset URL (the `href` for styles).
     * @return string
     */
    protected function addIntegrityAttributes(string $tag, string $handle, string $src): string
    {
        $src_without_query = strtok($src, '?');
        if (!is_string($src_without_query) || !isset($this->integrity[$src_without_query])) {
            return $tag;
        }

        return $this->addTagAttributes($tag, $handle, [
            'integrity' => $this->integrity[$src_without_query],
            'crossorigin' => 'anonymous',
        ]);
    }

    /**
     * Add attributes that tell which plugin enqueued the asset, for sites where more than one plugin bundles
     * this package.
     * @param string $tag The HTML tag.
     * @param string $handle The asset handle.
     * @return string
     */
    protected function addSourceAttributes(string $tag, string $handle): string
    {
        if (!isset($this->handles[$handle])) {
            return $tag;
        }

        return $this->addTagAttributes($tag, $handle, [
            self::ATTRIBUTE_PLUGIN => $this->wp_settings_api->getPluginInfo()->getMenuSlug(),
            self::ATTRIBUTE_SOURCE => $this->getPackageSource(),
            self::ATTRIBUTE_VERSION => WpSettingsApi::VERSION,
        ]);
    }

    /**
     * Add attributes to the asset's own tag (id="{handle}-js" / id='{handle}-css'), not any inline scripts in $tag.
     * @param string $tag The HTML tag.
     * @param string $handle The asset handle.
     * @param array<string, string> $attributes
     * @return string
     */
    private function addTagAttributes(string $tag, string $handle, array $attributes): string
    {
        $html = '';
        foreach ($attributes as $name => $value) {
            $html .= sprintf(' %s="%s"', $name, esc_attr($value));
        }

        return (string)preg_replace_callback(
            sprintf('/\\sid=([\'"])%s-(?:js|css)\\1/', preg_quote($handle, '/')),
            static fn(array $matches): string => $matches[0] . $html,
            $tag,
            1
        );
    }

    /**
     * Path of the running copy of this package, relative to the plugins directory, e.g.
     * `my-plugin/vendor/dwnload/wp-settings-api`. Only the first plugin to load the package has its copy used, so
     * this can be another plugin than the one the settings page belongs to.
     * @return string The package name when it isn't inside a plugin (e.g. a site-wide Composer vendor directory),
     *     so no server path is printed.
     */
    private function getPackageSource(): string
    {
        // Where WpSettingsApi (which has the VERSION) was loaded from; this class can come from another copy.
        $directory = dirname((string)new ReflectionClass(WpSettingsApi::class)->getFileName(), 2);
        $source = plugin_basename($directory);

        return $source === trim(wp_normalize_path($directory), '/') ? AssetIntegrity::PACKAGE_NAME : $source;
    }

    /**
     * Field types used on this settings page (including fields inside repeaters).
     * @return array<string, true>
     */
    private function getFieldTypes(): array
    {
        $types = [];
        $collect = static function (array $fields) use (&$collect, &$types): void {
            foreach ($fields as $field) {
                if (!$field instanceof SettingField) {
                    continue;
                }
                $types[$field->getType()] = true;
                if (is_array($field->getFields())) {
                    $collect($field->getFields());
                }
            }
        };

        $fields = FieldManager::getFields();
        foreach (SectionManager::getSection($this->wp_settings_api->getPluginInfo()->getMenuSlug()) as $section) {
            if ($section instanceof SettingSection && is_array($fields[$section->getId()] ?? null)) {
                $collect($fields[$section->getId()]);
            }
        }

        return $types;
    }

    /**
     * Add an inline script.
     * @param Script $script
     */
    private function addInlineScript(Script $script): void
    {
        if (!empty($script->getInlineScript())) {
            wp_add_inline_script($script->getHandle(), $script->getInlineScript());
        }
    }
}
