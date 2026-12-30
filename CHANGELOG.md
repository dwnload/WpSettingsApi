# Change Log
All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](http://keepachangelog.com/)
and this project adheres to [Semantic Versioning](http://semver.org/).

## 4.4.1 - 2026-12-30

- The `init-<menu_slug>` action (`WpSettingsApi::HOOK_INIT_SLUG__S`) only fires for its own plugin's instance. With several plugins on a site it also fired for the others, which added its sections to their settings pages, and its fields more than once.

## 4.4.0 - 2026-12-21

- On small screens, sidebar boxes come after the settings form instead of between the tabs and the form. The `settings_sidebars` hook now runs after the form in the markup, and the section menu is no longer printed through it.
- Sidebar boxes are wider (260px instead of 176px on windows from 1300px), with more padding and a larger `small` text size.
- File and image fields have a Remove button, shown when the field has a value. The preview hides when the field is emptied or its URL is changed (it kept showing the old image), and comes back if the URL is restored.

## 4.3.1 - 2026-12-21

- Script and style tags enqueued on a settings page say where they come from: `data-wp-settings-api-plugin` (the settings page's menu slug), `data-wp-settings-api-source` (the plugin whose bundled copy of this package is running) and `data-wp-settings-api-version`.
- Require thefrosty/wp-utilities ^4.0 only (was `^3.11 || ^4.0`): the network settings save uses `getRequest()`, which 3.11 doesn't have.

## 4.3.0 - 2026-12-21

- Bump `WpSettingsApi::VERSION` to 4.3.0 (it picks the jsDelivr tag the admin assets load from, so tag `v4.3.0` with this release).
- Add `AGENTS.md`: how the package works, its conventions, commands, PR workflow and a log of the 4.x work.
- Don't fatal on malformed settings submissions: a section posted as a string (or other non-array) keeps its stored settings instead of a `TypeError`, and numeric keys (`section[0]`) are sanitized like other keys instead of a `TypeError` in `getSanitizeCallback()`. An empty submission still saves an empty section.
- Wysiwyg fields use a valid `wp_editor()` ID: lowercase letters, digits and underscores (`section_field`; it was `section-field`, keeping hyphens, brackets and uppercase). The input name is unchanged, so saved values aren't affected.
- Apply the `dwnload/wp_settings_api/options_page_slug` filter wherever the admin page slug is used: the network settings save now redirects back to the filtered page (it used the menu slug), and `isCurrentMenuSlug()` matches either slug. Add `WpSettingsApi::getPageSlug()` and the `FILTER_OPTIONS_PAGE_SLUG` constant; the filter now also gets the `PluginSettings`. Sections, hook names and the network save action stay keyed by the menu slug.
- Remove the "Save All Changes" button from the sticky bar: it was always disabled (each section saves with its own form). The `SETTINGS_BEFORE_SUBMIT_BUTTON` hook stays and still adds items to the bar, which shows when a notice or a hooked item is in it.
- Repeater fields: saved password sub-fields (and obfuscated sub-fields) are masked in the page instead of printed in plain text; saving the mask back, also after moving rows, keeps the stored value. Add `Options::obfuscate()` and `Repeater::isMasked()`.
- The section menu prints from one `SETTINGS_SETTINGS_SIDEBARS` callback (priority 0): sidebar boxes hooked at the default priority landed inside the menu list once a page had 5+ sections, and with 21+ sections the extra tabs printed after the list.
- Field markup fixes: color fields keep the field's own CSS classes (they were replaced by `color-picker`) and no longer change the registered field; multiselects drop their invalid `size="regular"` attribute; datetime and text array fields no longer rewrite their type name inside values and descriptions; text array rows get unique IDs (`section[field][n]`).
- Repeater fields: `datetime-local` sub-fields work (they showed the "isn't supported" note, since `SettingField::getType()` returns `datetimeLocal`) and title their row. Add `Repeater::isTitleType()`.
- Textarea fields keep their backslashes: they were stripped when shown (`stripslashes()` on a value WordPress had already unslashed), so saving the form again removed them.
- Sanitize top-level fields by type, like repeater sub-fields (unless the field has its own sanitize callback): email (`sanitize_email()`), url/file/image (`esc_url_raw()`), number (numeric only), checkbox (`on`/`off`), select/radio (an option key), multicheck/multiselect (only option keys), and text arrays (empty values dropped). Add `Sanitize::sanitizeType()`. A text array with no values still renders a row.
- Obfuscated fields: masked values always have at least 4 stars and show at most a quarter of the value (at most 6 characters), so short values (7–10 characters) aren't saved over with their mask and values of 6 characters or fewer aren't shown in full; multibyte values are masked by character. New values go through the field's own sanitize callback (it was skipped).
- Sanitize each saved section with its own fields: fields with the same name in different sections (or plugins) used whichever was registered first. Sanitize callbacks get the section ID as a fourth argument, and `Sanitize::sanitizeObfuscated()`, `sanitizeSecret()` and `sanitizeRepeater()` accept it.
- Wysiwyg fields keep their HTML when saved (it was stripped by `sanitize_text_field()`); they now use `wp_kses_post()` unless the field has its own sanitize callback.
- Textarea fields keep their line breaks when saved (they went through `sanitize_text_field()`); they now use `sanitize_textarea_field()` unless the field has its own sanitize callback.
- Repeater fields (part 3, JavaScript): add rows from the template (with color pickers started in them), remove, move up/down, collapse, and live row titles; a `dwnload-wp-settings-api:repeater` event. Repeater fields now work end to end.
- Repeater fields (part 2, rendering): rows render their sub-fields with the normal field renderers (names `section[repeater][n][sub_field]`), as cards titled by their first text value with move/remove buttons, plus a `<template>` row for "Add row" and a note for unsupported sub-field types. Field renderers accept a `SettingField::VALUE` arg instead of reading the option.
- Repeater fields (part 1, data): rows are stored as `section[repeater][0][sub_field]` and sanitized per sub-field (its own sanitize callback, or by type), empty rows are dropped. Add `Options::getRepeaterRows()`.
- Load the color picker and the media library only on settings pages that have color or file/image fields (`dwnload/wp_settings_api/load_color_picker` and `load_media` filters to override). Ship wp-color-picker-alpha 3.0.4 unchanged from upstream with its minified build, and register it as 3.0.4 (it said 3.0.3).
- Rewrite the media uploader without jQuery: file fields can pick any file type (only image fields are limited to images), the current file is pre-selected, labels are translatable, the preview updates and a `change` event fires after picking, and each button reuses its media modal.
- Rewrite `admin.js` without jQuery: accessible tabs (ARIA, arrow keys), the open section in the URL hash, a remembered tab per settings page, no flash of every section on load, a `dwnload-wp-settings-api:tab` event, and fixes for text array "Remove" (it removed that row from every field) and repeater clones (they lost checkbox/radio values).
- Restyle the settings page: CSS grid layout, WordPress design tokens and the admin color scheme accent, a sticky bar that sticks (and hides when empty), an `h1` page title, and a tab row on small screens. Remove unused CSS (including the `.section`/`.col`/`.span_*` grid).
## 4.0.0 – 4.2.3 - 2026-11-22 to 2026-12-21

These shipped across the 4.0.0–4.2.3 releases (they weren't split per release).

- Show notices hooked into `SETTINGS_STICKY_ADMIN_NOTICE` (they were hidden), and lay the sticky bar out with flexbox so its notices sit beside the Save button and wrap under it on narrow screens.
- Avoid fatal errors when another plugin bundles an older copy of this package (guard calls to 4.0-only methods).
- Add network (multisite) settings pages: `PluginSettings::NETWORK`, `Options::getNetworkOption()`.
- Add a `secret` field type backed by the WordPress 7.2 Secrets API (falls back to obfuscated option storage).
- Require PHP >= 8.4.
- Require thefrosty/wp-utilities ^4.0.
- Update PHPUnit from 9 to 11.
- Add Subresource Integrity (SRI) to CDN-loaded admin assets.

## 3.12.1 - 2025-06-11

- Replace Hash class protected method call with PHP hash function.

## 3.12.0 - 2025-05-21

- Require PHP >= 8.3

## 3.11.1 - 2024-04-25

- Update admin styles to resolve some postbox style issues (#87)

## 3.11.0 - 2024-04-24
- Update admin CSS with a slight design change.
- Allow int values in Script/Style models version property.
- Prepare tests for PHP 8.3, and ready code for PHP 8.0 deprecation.
- Update wp-color-picker-alpha to v3.0.3.

## 3.10.0 - 2023-11-10
- Add new Text Array field type.

## 3.9.0 - 2023-10-26
- Update roots/wordpress requirement from ~6.1.1 to ~6.2.2.
- Update wp-phpunit/wp-phpunit requirement from ~6.1.1 to ~6.2.0.
- Update slevomat/coding-standard requirement from ~7.2 to ~8.12
- A little code + dependencies + Action cleanup (#73).
- PHP 8.0 enhancements (#74)
- New Repeater Field Type (WIP) - Part I
- PHP 8.1 compat: Don't pass null values to wp_editor or wp_kses_post (#77)
- Bump word-wrap from 1.2.3 to 1.2.4 (#76)

## 3.8.2 - 2023-05-19
- Resolve issue with new instance objects and defined type (edge case) in datetimelocal field.

## 3.8.1 - 2023-05-19
- Allow dashed id's in field types, and sanitize the type on getter.

## 3.8.0 - 2023-05-19
- Add new date fields.

## 3.7.0 - 2023-02-16
- Set minimum PHP version to 8.0.

## 3.6.1 - 2022-08-09
- Add mew `WpSettingsApi::HOOK_INIT_SLUG__S` action hook, which would allow hooks only on current 
`getPluginInfo()->getMenuSlug()`. 
- Change passed param in `do_action` for `ActionHookName::SETTINGS_SETTINGS_SIDEBARS` from an array to a
`WpSettingsApi` instance. [#48](https://github.com/dwnload/WpSettingsApi/pull/48)
- Add `isCurrentMenuSlug($slug)` to allow for easy boolean condition checks.

## 3.6.0 - 2022-08-08
- Lock WP Utilities to version `^2.8`.
- Fix: Allow multiple settings instances by not removing current action hook. (Fixes 
 [#13](https://github.com/dwnload/WpSettingsApi/issues/13))

## 3.5.0 - 2022-03-28
- Add new Alpha Color Picker field type.
- Update `SettingField` and `SettingSection` to extend the `BaseModel` class.
- Add new `ActionHookName` interface for easier hook calling.
- Cleanup Options code (formatting PSR12), use import functions, and update docblock(s).
- Update views to utilize new interface constants for repeatable action hook name(s) defined in the Interface.
- 

## 3.4.1 - 2022-03-11
- In FieldTypes::getFieldDescription(); don't escape HTML, but pass it through `wp_kses_post` which 
will "Sanitizes content for allowed HTML tags".

## 3.4.0 - 2022-03-11
- Require PHP ^7.4.
- Update composer dev-dependencies.
- Build PHP 8.0 with Travis.

## 3.3.2 - 2021-11-07
- Incorrect version passed to the new JS Delivr CDN.

## 3.3.1 - 2021-11-07
- Add new filter to allow for local assets.
  - Use `WpSettingsApi::FILTER_PREFIX . 'use_local_scripts'`, to return a boolean value.
  - Assets for admin settings will now be loaded from the jsdelivr CDN (if local assets is false).

## 3.3 - 2021-04-05
- Add field type: `multiselect`, use `Dwnload\WpSettingsApi\Settings\FieldTypes::FIELD_TYPE_MULTISELECT`.
- Add missing "attributes" constant: `Dwnload\WpSettingsApi\Settings\FieldTypes\SettingField::ATTRIBUTES`.
- Update composer development dependencies.

## 3.2.3 - 2021-02-07
- Fix: JQMIGRATE: jQuery.fn.blur() event shorthand is deprecated #23.

## 2020-10-06 (README and composer.json update)
- Add suggestion for `frontpack/composer-assets-plugin`.

## 3.2.2 - 2020-09-16
- Version bump since composer didn't pick up 3.2.1.

## 3.2.1 - 2020-09-15
- Fix JS not loading for the new color picker. 

## 3.2.0 - 2020-09-15
- Add support for WordPress 5.4+
- Fixed media element uploads for WordPress 5.5.
- Add `color` as a field type.
- Remove inline JS for old WpMediaUpload element.

## 3.1.1 - 2020-09-12
- Require PHP >= 7.3
- `WpSettingsApi::addHooks()` requires `:void` return type in `wp-utilities:^2`

## 3.0.0 - 2019-03-11
- Breaking rewrite which allows the use of multiple instances in one application.
- Requires PHP >= 7.1
- See [Example.php](https://github.com/dwnload/WpSettingsApi/tree/master/examples/Example.php) for update on how to use version 3.

### Updated
* `thefrosty/wp-utilities` to version 1.4.1.
* SettingsApiFactory method `createApp` is now `create` which returns a new instance of the `PluginSettings`. Use like: 
`new WpSettingsApi(SettingsApiFactory::create([]))`.

### Removed
* `AbstractApp()`, `App()` & `PluginInfo()`.
### Added
* On the init action hook, a third parameter has been added to the context of the current WpSettingsApi instance.
It's also been moved into the base object since the App class was removed.

## 2.6 - 2018-11-21
* Update: Settings navigation sections now hook into the `App::ACTION_PREFIX . 'settings_sidebars'` action tag. The 
opening `ul` tag is hooked in to priority `0` and the closing `ul` is on `199`. Each section menu item is hooked into
a priority starting at `3` and incrementing in value by _+2_.
* Update: admin.css; fixing the removed `th` width attribute in **2.5.0**.
* Update: admin.js; target sidebar anchor elements with the `[data-tab-id]` only.
* Added: Version constant to the base file and passed to the settings page anchor title.

## 2.5.1 - 2018-11-19
* Update: Move wp_add_inline_script into private helper method.

## 2.5.0 - 2018-11-19
* Update: add missing field types defined in constants `html` & `image`.
* Update: FileTypes `file` & `image` now proper re-use the WordPress media uploader.
* Update: `Script()` with new `Script::INLINE_SCRIPT` constant to register date to pass to `wp_add_inline_script` 
(defaults to bottom).
* Added: new `wp-media-uploader.js` for the `file` & `image` field uploads.
* Removed: `color` field (missing) (to be added back later?).
* Removed: `field-types.js`.

## 2.4.4 - 2018-10-16
* Add new setAttributes to the SettingField class.
* SettingField() methods now return the object instance (allowing chaining). 
* SettingSection() methods now return the object instance (allowing chaining).
* Added `.gitattributes`. #8

## 2.4.3 - 2018-10-16
* Add missing URL field type.
* Add EMAIL field type.

## 2.4.2 - 2018-10-08
* PHP 7.2 fix. Changes the order of the fields callback condition on the class object for `add_settings_field`.

## 2.4.1 - 2018-09-25
* Force return array type.

## 2.4.0 - 2018-09-25
* Cleaned up composer.json to optimize autoloader and sort packages.
* Removed extra ruleset.xml file.
* Updated: FieldTypes with constants for the respected types.
* PHPCS code standards updates.

## 2.3.0 - 2018-09-24
- Updated the thefrosty/wp-utilites to version ~1.2.
- Refactor code to new wp-utilities standards.
- Update to PSR2 code.

## 2.2.0 - 2018-01-06
- Added: `AppFactory` class.
- Updated: Added `SectionManager` DI of the `App` instance. Allows for multiple instances to be
created by multiple plugins. Please update your instantiation using the new `AppFactory` and remove
the `$app` from `( new Init() )->add( $app )` as it's bootstrapped from `WpSettingsApi` now. See
[Example.php](https://github.com/dwnload/WpSettingsApi/tree/master/examples/Example.php#89)

## 2.1.5 - 2017-08-23
### Updated
- Set Options::getOptions `$section_id` default to `null`.

## 2.1.4 - 2017-08-23
### Updated
- Return type of Options::getOptions is now 'mixed' as opposed to a strict array.

## 2.1.3 - 2017-08-16
### Updated
- Class name follows folder structure with lowercase 'p'.
- Autoloading of files has been updated to reflect the filename and class change.
- Make sure str_repeat's second parameter is always a non-negative integer.
- PHPdocs updates to the FieldManager object.

## 2.1.2 - 2017-08-15
### Updated
- Both Api\Style & Api\Script were not using the fully qualified BaseModel class.
- call_user_func passes three params instead of an array of three params.
- Auto add sanitize for obfuscated setting in the callback stack.

## 2.1.0 - 2017-08-15
### Added
- New obfuscated setting type to the FieldTypes object and Options class.
- Add second & third parameter to sanitize callback function in WPSettingsApi.
- New Sanitize class.

## 2.0.3 - 2017-07-28
### Updated
- Removed BaseModel in favor of class existing in thefrosty/wp-utilites.
- Cleaned up view/setting-html. Use registered admin page title and add correct link to github package. 
### Fixed
- Incorrect call to method in WPSettingsApi to App class..

## 2.0.1 - 2017-07-28
### Added
- menu slug, menu title and page title to App attributes array.
### Updated
- Call to non static method when using new App injection in WPSettingsApi.

## 2.0.0 - 2017-07-23
### Changed
- Forked plugin into wrapper package.
### Updated
- Example plugin with correct functionality on how to use.

## 1.0.2 - 2016-12-08
### Updated
- View.php so unix recognizes directory structure change.  

## 1.0.1 - 2016-12-08
### Updated
- Update `views` directory to uppercase for correct PSR-4 autoload.

## 1.0.0 - 2016-11-28
### Added
- Forked base settings wrapper from Beachbody LIVE BAU.
- README explaining the purpose and use of the project
- Tests to verify adequate functionality
- This CHANGELOG file
