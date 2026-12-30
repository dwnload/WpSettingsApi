# AGENTS.md

Notes for coding agents (and people) working on `dwnload/wp-settings-api`: how the package is put together, the
conventions it follows, and what has changed in the 4.x line. Usage examples live in the [README](README.md) and
[examples/Example.php](examples/Example.php); every change is listed in the [CHANGELOG](CHANGELOG.md).

## What this is

A Composer library that builds a WordPress settings page (tabs per section, fields per section) on top of the
WordPress Settings API. Plugins bundle it in their own `vendor/`, so **several copies of this package, at different
versions, can be loaded in one request** (see [Mixed copies](#mixed-copies-of-the-package)).

- PHP `^8.4` (`declare(strict_types=1)` everywhere), `thefrosty/wp-utilities` `^4.0`; tested against the latest
  WordPress.
- Namespace `Dwnload\WpSettingsApi\`, PSR-4 from `src/`.
- `WpSettingsApi::VERSION` is the package version. Bump it when a release is tagged (issue #130); it also picks the
  jsDelivr tag the admin assets load from.

## Layout

| Path | What's there |
|---|---|
| `src/WpSettingsApi.php` | The hook provider: menu page, `admin_init` registration, sanitizing (`sanitizeOptionsArray()`, `getSanitizeCallback()`), network save handler, `getPageSlug()`. |
| `src/Api/SettingField.php`, `SettingSection.php`, `PluginSettings.php` | Models (wp-utilities `BaseModel`; array keys map to setters). |
| `src/Api/Options.php` | Reading values: `getOption()`, `getNetworkOption()`, `getRepeaterRows()`, `getSecret()`, `getObfuscatedOption()`, `obfuscate()`. |
| `src/Api/Sanitize.php` | Sanitize callbacks: obfuscated, secret, repeater, and `sanitizeType()` for every other field type. |
| `src/Api/Repeater.php` | Repeater sub-field types, row sanitizing and masking. |
| `src/Api/SecretsApi.php` | Wrapper around WordPress' Secrets API, which no release has yet (gated with `function_exists`). |
| `src/Api/AssetIntegrity.php` | SRI hashes for CDN assets. |
| `src/Settings/FieldTypes.php` | One render method per field type. |
| `src/Settings/SectionManager.php`, `FieldManager.php` | Static registries of sections (per menu slug) and fields (per section ID). |
| `src/Admin/AdminSettingsPage.php` | Enqueues scripts/styles on the settings page (CDN or local, SRI, conditional color picker/media). |
| `src/views/` | `settings-html.php` (page), `setting/nav.php` (tab menu), `setting/form.php` (one form per section). |
| `src/assets/` | `admin.js`, `wp-media-uploader.js` (vanilla JS), `wp-color-picker-alpha.js` (+ `.min.js`, upstream 3.0.4 unchanged), `admin.css`. |
| `tests/unit/` | PHPUnit 11 tests, run against a real WordPress test install (single site and multisite). |

## How it works

1. On `init` (priority 999) the package fires `dwnload/wp_settings_api/init` and `.../init-<menu_slug>` with a
   `SectionManager`, `FieldManager` and the `WpSettingsApi` instance; plugins add sections and fields there.
2. Each section is one WordPress option (`get_option($section_id)` is an array of field values), registered with
   `register_setting()` and saved by its own `<form>` (`options.php`, or Network Admin `edit.php` for network pages).
3. On save, `sanitizeOptionsArray($options, $section_id)` looks up each field **in the section being saved** and
   runs, in order: secret → repeater → obfuscated → the field's own `sanitize_callback` → `Sanitize::sanitizeType()`.
   Sanitize callbacks are called with `($value, $options, $option_slug, $section_id)`.
4. Rendering: `add_settings_field()` calls `FieldTypes::<method>()` (or the field's `class_object`). Field types map to
   methods through `SettingField::getType()`, which camel-cases the type: **`datetime-local` → `datetimeLocal`,
   `text_array` → `textArray`**. Compare types the way `getType()` returns them (see `Repeater::hasType()`,
   `Sanitize::getTypes()`), never against the raw constants alone.
5. Renderers accept `SettingField::VALUE` in `$args` to render a given value instead of reading the option (used by
   repeater rows).

### Features added in 4.x

- **Network (multisite) pages**: `PluginSettings::NETWORK => true` registers the page under Network Admin → Settings,
  stores sections with `*_site_option()`, saves through `network_admin_edit_<action>`, and reads network-only
  (`Options::getNetworkOption()`). Capability `manage_network_options`.
- **Secret fields** (`secret`): stored with WordPress' Secrets API when available, which no release has yet (the option
  keeps a marker); otherwise they fall back to an obfuscated option value. Filters: `use_secrets_api`, `secret_name`.
- **Repeater fields** (`repeater` + `SettingField::setFields([...])`): rows stored as `section[field][n][sub_field]`,
  sub-field types in `Repeater::SUPPORTED_TYPES`, add/remove/move up-down/collapse in `admin.js`, rows titled by their
  first text value. Rows keep their rendered index in input names (moving rows doesn't renumber them); added rows
  get `data-next-index`. Password and obfuscated sub-fields are masked; the mask saved back restores that row's
  stored value.
- **Typed sanitizing** for fields without a callback: email, url/file/image, number, checkbox (`on`/`off`),
  select/radio (option keys only), multicheck/multiselect (option keys only), text arrays (empty values dropped),
  textarea (`sanitize_textarea_field()`), wysiwyg (`wp_kses_post()`); everything else `sanitize_text_field()`.
- **Obfuscated fields**: masks always have at least `Options::OBFUSCATE_MIN_MASK` stars and show at most a quarter of
  the value (max 6 characters), so `isObfuscated()` always recognizes them.
- **Assets**: loaded from jsDelivr (`dwnload/wpSettingsApi@<VERSION>`) with SRI when the installed version matches
  `VERSION`, or locally with the `use_local_scripts` filter. The color picker and media library only load on pages
  with those field types (`load_color_picker`, `load_media` filters).
  Every tag has `data-wp-settings-api-plugin`/`-source`/`-version` attributes naming the page's plugin and the
  running copy of the package.
- **Admin UI**: CSS grid layout using WordPress design tokens; accessible tabs (ARIA, arrow keys, URL hash, remembered
  per page); the sticky bar shows only when a notice or hooked item is in it. `settings_sidebars`
  boxes come after the form in the markup (so phones show the form first); CSS grid puts them under the menu on wide
  screens.

### Hooks (prefix `dwnload/wp_settings_api/`)

Actions: `init`, `init-<menu_slug>`, `settings_page_loaded`, `before_sanitize_options`, `after_sanitize_options`,
`form_top`, `form_bottom`, `after_settings_sections_form`, `settings_sidebars`, `sticky_admin_notice`,
`before_submit_button` (constants in `ActionHookName`).

`init` fires once per plugin's instance, for all listeners: check `isCurrentMenuSlug()` on the third argument.
`init-<menu_slug>` only fires for its own instance, but in copies up to 4.4.0 it also fired for the others.

Filters: `options_page_slug` (`WpSettingsApi::FILTER_OPTIONS_PAGE_SLUG`; only the admin page URL changes, sections
and hook names stay on the menu slug), `capability`, `admin_scripts`, `admin_styles`, `localize_script`,
`use_local_scripts`, `scripts_version`, `asset_integrity`, `load_color_picker`, `load_media`, `use_secrets_api`,
`secret_name`.

JS events: `dwnload-wp-settings-api:tab` and `dwnload-wp-settings-api:repeater` (bubble from the page container).

## Mixed copies of the package

Another plugin may load an older copy of any class first (for example `PluginSettings` from 3.x). A newer class
calling a method that copy doesn't have is a fatal error (seen in the field: `PluginSettings::isNetwork()`). So:

- Guard calls **across classes** to methods added in 4.x with `method_exists()` / `defined()` and fall back to the
  old behavior (see `WpSettingsApi::isNetworkPage()`, `Options::getOptions()`, the repeater/sanitize guards).
- Prefer instance methods that exist in every copy (e.g. normalize a type with
  `new SettingField()->setType($type)->getType()` instead of a new static helper on `SettingField`).

## Conventions

- **Coding standard**: `phpcs-ruleset.xml` (TheFrostyCodingStandard / Slevomat). Things CI has flagged:
  - alphabetical `use function` imports, and no unused imports;
  - class member order: traits, constants, properties, constructor, public, protected, private methods;
  - a blank line after a documented constant; exactly one blank line between methods; max line length 120;
  - PHP 8.4 syntax: `new Foo()->bar()` (no parentheses around `new`);
  - no superglobals: read requests with wp-utilities `getRequest()` (Symfony HttpFoundation), and only after
    WordPress has slashed POST data (build it inside the handler).
- **No magic strings or numbers**: give them a named constant (see `Repeater::CHECKBOX_ON`,
  `Options::OBFUSCATE_MIN_MASK`, `FieldTypes::EDITOR_ID_INVALID_CHARACTERS`).
- **Escape late**: renderers build HTML with `sprintf()` and escape each value (`esc_attr`, `esc_html`,
  `esc_textarea`); descriptions go through `wp_kses_post()`; field labels and section titles through `esc_html()`.
- **Don't mutate registered field objects** while rendering: clone them first (`clone $field`), as `secret()`,
  `color()` and `coloralpha()` do.
- **JavaScript**: vanilla JS in Standard style (`npm run eslint`); jQuery only to start core's `wpColorPicker`.
  `wp-color-picker-alpha.js` is third-party and kept verbatim.
- **CHANGELOG**: add a line at the top of `# UNRELEASED` for every user-visible change (add that heading above the
  latest release if it isn't there). On release, rename it to `## <version> - <YYYY-MM-DD>`.

## Commands

```bash
composer install
composer phpcs      # PHPCS (changed files in CI)
composer phpunit    # needs a WordPress test install, see tests/wp-tests-config.php and tests/bootstrap.php
composer eslint     # Standard via vendor/bin/eslint.sh
composer tests      # all three
```

CI (`.github/workflows/main.yml`) runs on pull requests and pushes to `develop` (Markdown-only changes skip it):
PHPCS on PHP 8.4 and 8.5, ESLint, and PHPUnit on PHP 8.4 against the latest WordPress, single site and multisite
(`WP_MULTISITE=1`).

## Pull requests

- Branch from `develop`, keep each PR small and about one thing, and target `develop`. Stacked PRs target the branch
  they build on and say so at the top.
- Include tests for the change, and screenshots or rendered markup when the UI changes. Screenshots are committed to
  the orphan `pr-screenshots` branch under `<PR number>/` and linked with
  `raw.githubusercontent.com/dwnload/WpSettingsApi/<commit sha>/<PR number>/<file>.png`.
- Never rebase or force-push a pushed branch: merge `develop` into it. CHANGELOG conflicts (every PR adds a line at
  the top) are resolved by keeping both sides.
- The maintainer reviews and merges; agents open PRs and don't merge them.

## Releases

1. In a branch named `release/<version>`, such as `release/4.4.2`, set `WpSettingsApi::VERSION`, date the CHANGELOG and
   add the PRs to the work log below.
2. Merge it. `.github/workflows/publish.yml` tags `v<version>` and publishes the GitHub release with GitHub's notes.
   Pushing the tag does the same. It fails when `VERSION` isn't the release's version.
3. It then updates the download on the store (with the `EDD_STORE_USER` and `EDD_STORE_APPLICATION_PASSWORD` secrets).
   If only that step fails, fix the cause and run the job again: the release isn't made twice.

A version with letters, such as `4.5.0-RC1`, is a pre-release, which the store doesn't get.

## Work log (4.x)

What was done, in order, so the reasoning behind the code is easy to find (PR numbers on GitHub):

| PRs | Change |
|---|---|
| #123–#129 | Audit: PHP `^8.4`, wp-utilities `^4.0`, array values sanitized deeply, escaped labels/keys/textareas, fixes in `Options::getSectionId()`, `FieldManager::setFields()` and the file preview. |
| #131, #133, #134 | PHPUnit 9 → 11; Subresource Integrity for CDN assets; Rector for PHP 8.4. Issue #130 (bump `VERSION` on release) was handled by hand; the release workflow in #132 was closed. |
| #136 | `secret` field type on the WordPress 7.2 Secrets API (gated with `function_exists`). |
| #137–#139 | Network (multisite) settings pages: network option storage, the network admin page and save handler, secret fields on network pages. |
| #140 | Multisite PHPUnit job in CI. |
| #142 | `method_exists`/`defined` guards for mixed package copies. |
| #153 | Settings page restyle (grid layout, design tokens, credit and version pill in the header). |
| #155–#157 | `admin.js` and the media uploader rewritten without jQuery; color-picker-alpha 3.0.4; conditional asset loading. |
| #159–#161 | Repeater fields: data, rendering, JavaScript. |
| #163, #164 | Textareas keep line breaks; wysiwyg keeps post HTML. |
| #166 | Obfuscated masks always recognizable; sanitize each section with its own fields; section ID passed to callbacks. |
| #167 | Textareas keep backslashes (no `stripslashes()` on display). |
| #168 | `datetime-local` sub-fields in repeaters. |
| #169 | Tab menu printed from one sidebar callback. |
| #170 | Typed sanitizing for top-level fields (`Sanitize::sanitizeType()`). |
| #171 | Field markup fixes (color classes, multiselect `size`, type rewrites, text array IDs). |
| #173 | Repeater password sub-fields masked. |
| #174 | "Save All Changes" button removed. |
| #175 | `options_page_slug` filter applied wherever the page URL is built (`getPageSlug()`). |
| #176 | No fatal errors on non-array sections or numeric keys in a settings POST. |
| #177 | Valid `wp_editor()` IDs for wysiwyg fields. |
| #179 | wp-utilities `^4.0` only (3.11 has no `getRequest()`). |
| #180 | `data-wp-settings-api-*` attributes naming the plugin and package copy on script/style tags. |
| #182 | Remove button on file/image fields; previews follow the field's value. |
| #183, #184 | Wider sidebar boxes; on small screens they come after the form. |
| #187, #188 | Unused script and duplicate requirement removed; agent docs left out of the package. |
| #189 | Docs: no WordPress release has the Secrets API yet. |
| #190 | `init-<menu_slug>` only fires for its own instance. |

### Open items

- `adminInit()` registers every plugin's fields on every settings page; registering only this page's sections' fields
  would skip the wasted work (harmless since #166).
- Repeater fields haven't been checked in a real wp-admin with the core color picker and media modal (only in tests
  and a replica page).
- Verify that jsDelivr resolves `@<VERSION>` to the `v`-prefixed release tag after each release.
