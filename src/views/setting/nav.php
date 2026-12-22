<?php declare(strict_types=1);

use Dwnload\WpSettingsApi\Settings\SectionManager;

?>
<ul class="Dwnload_WP_Settings_Api__menu">
    <?php
    foreach (SectionManager::getSection($this->getPluginInfo()->getMenuSlug()) as $section) {
        printf(
            '<li><a href="#Dwnload_WP_Settings_Api__%1$s" data-tab-id="Dwnload_WP_Settings_Api__%1$s">%2$s</a></li>',
            esc_attr($section->getId()),
            esc_html($section->getTitle())
        );
    }
    ?>
</ul>
