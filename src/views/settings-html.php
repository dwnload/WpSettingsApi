<?php declare(strict_types=1);

use Dwnload\WpSettingsApi\ActionHookName;
use Dwnload\WpSettingsApi\WpSettingsApi;

/** @var $this WpSettingsApi */
if (!($this instanceof WpSettingsApi)) {
    wp_die("Please don't load this file outside the WpSettingsApi object.");
}

?>
<div class="wrap"><!-- Default WordPress class -->
    <div class="Dwnload_WP_Settings_Api__container">

        <div class="Dwnload_WP_Settings_Api__header">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
            <span title="<?php
            printf(
                /* translators: 1: Plugin name, 2: Plugin version. */
                esc_attr__('Current version of %1$s is %2$s', 'wp-settings-api'),
                esc_attr($this->getPluginInfo()->getMenuTitle()),
                esc_attr($this->getPluginInfo()->getVersion())
            );
            ?>"><?php echo esc_html($this->getPluginInfo()->getVersion()); ?></span>
            <div>
                <?php
                printf(
                    esc_html__('A %s package.', 'wp-settings-api'),
                    sprintf(
                        '<strong><a href="https://github.com/dwnload/WpSettingsApi" 
title="WP Settings API version &ldquo;%s&rdquo;" target="_blank">dwnload</a></strong>',
                        esc_attr(WpSettingsApi::VERSION)
                    )
                ); ?>
            </div>
        </div><!-- .Dwnload_WP_Settings_Api__header -->

        <div class="Dwnload_WP_Settings_Api__notices">
            <?php
            // Core's common.js moves admin notices to just after this marker.
            ?>
            <hr class="wp-header-end">
            <?php
            // Network Admin doesn't print settings errors for us (wp-admin/options-head.php is site-only).
            if (method_exists($this, 'isNetworkPage') && $this->isNetworkPage()) {
                settings_errors();
            }
            ?>
        </div><!-- .Dwnload_WP_Settings_Api__notices -->

        <div class="Dwnload_WP_Settings_Api__sticky">
            <div class="wrap">
                <div class="Dwnload_WP_Settings_Api__sticky_notice">
                    <?php do_action(ActionHookName::SETTINGS_STICKY_ADMIN_NOTICE, $this); ?>
                </div>
                <div class="alignright">
                    <?php
                    // Each section saves with its own form; this hook still adds items to the sticky bar.
                    do_action(ActionHookName::SETTINGS_BEFORE_SUBMIT_BUTTON, $this);
                    ?>
                </div>
                <br class="clear">
            </div>
        </div><!-- #Dwnload_WP_Settings_Api__sticky -->

        <div class="Dwnload_WP_Settings_Api__sidebar Dwnload_WP_Settings_Api__sidebar--menu">
            <?php include __DIR__ . '/setting/nav.php'; ?>
        </div><!-- .Dwnload_WP_Settings_Api__sidebar--menu -->

        <div class="Dwnload_WP_Settings_Api__body">
            <?php include __DIR__ . '/setting/form.php'; ?>
        </div><!-- .Dwnload_WP_Settings_Api__body -->

        <?php
        // After the settings, so small screens show the form first. Wide screens place it under the menu (CSS grid).
        ?>
        <div class="Dwnload_WP_Settings_Api__sidebar Dwnload_WP_Settings_Api__sidebar--boxes">
            <?php do_action(ActionHookName::SETTINGS_SETTINGS_SIDEBARS, $this); ?>
        </div><!-- .Dwnload_WP_Settings_Api__sidebar--boxes -->

    </div><!-- .Dwnload_WP_Settings_Api__container -->
</div><!-- .wrap -->
