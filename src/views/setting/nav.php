<?php declare(strict_types=1);

use Dwnload\WpSettingsApi\ActionHookName;
use Dwnload\WpSettingsApi\Settings\SectionManager;

$sections = SectionManager::getSection($this->getPluginInfo()->getMenuSlug());

// The whole menu prints from one callback, so other sidebar callbacks never land inside the list (they did
// with one callback per section, at priorities that grew with each section).
add_action(
    ActionHookName::SETTINGS_SETTINGS_SIDEBARS,
    static function () use ($sections): void {
        echo '<ul class="Dwnload_WP_Settings_Api__menu">';
        foreach ($sections as $section) {
            printf(
                '<li><a href="#Dwnload_WP_Settings_Api__%1$s" data-tab-id="Dwnload_WP_Settings_Api__%1$s">%2$s</a></li>',
                esc_attr($section->getId()),
                esc_html($section->getTitle())
            );
        }
        echo '</ul>';
    },
    0
);
