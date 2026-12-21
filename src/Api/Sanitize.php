<?php

declare(strict_types=1);

namespace Dwnload\WpSettingsApi\Api;

use Dwnload\WpSettingsApi\Settings\FieldManager;
use Dwnload\WpSettingsApi\Settings\FieldTypes;
use WP_Error;
use function __;
use function add_settings_error;
use function array_filter;
use function array_keys;
use function array_map;
use function array_values;
use function call_user_func;
use function esc_html;
use function esc_html__;
use function esc_url_raw;
use function in_array;
use function is_array;
use function is_callable;
use function is_numeric;
use function is_scalar;
use function is_string;
use function is_wp_error;
use function map_deep;
use function sanitize_email;
use function sanitize_text_field;
use function sanitize_textarea_field;
use function sprintf;
use function trim;
use function wp_kses_post;

/**
 * Class Sanitize
 * @package Dwnload\WpSettingsApi\Api
 */
class Sanitize
{

    /**
     * Sanitize method for possible obfuscated values.
     * If the value is obscured (meaning it contains as least 4 stars "*****" in a row, we need
     * to get the value from the database instead of the new incoming value from the settings view
     * so that the obscured setting doesn't override the actual value in the DB.
     * A new value goes through the field's own sanitize callback when it has one.
     * @param mixed $value
     * @param array $options
     * @param string $option_slug
     * @param string $section_id The section being saved (looked up by the option slug when empty).
     * @return mixed
     */
    public static function sanitizeObfuscated(
        mixed $value,
        array $options,
        string $option_slug,
        string $section_id = ''
    ): mixed {
        $field = self::getField($option_slug, $section_id);
        $section_id = $field?->getSectionId() ?? '';

        if (!empty($section_id) && is_string($value) && Options::isObfuscated($value)) {
            return Options::getOption($option_slug, $section_id, $value);
        }

        $callback = $field?->getSanitizeCallback();
        if (!empty($callback) && is_callable($callback)) {
            return call_user_func($callback, $value, $options, $option_slug, $section_id);
        }

        return sanitize_text_field($value);
    }

    /**
     * Sanitize method for "secret" fields.
     * With the WordPress Secrets API (7.2+) the value is stored with `wp_set_secret()` and only a
     * placeholder (`SecretsApi::MARKER_PREFIX . $name`) is saved in the option. A blank submission keeps
     * the stored secret, and a plaintext value saved before the API was available is migrated on save.
     * Without the API it falls back to `sanitizeObfuscated()` (the value is stored in the option).
     * @param mixed $value Array of `value` and `delete` from the form, or a string.
     * @param array $options
     * @param string $option_slug
     * @param string $section_id The section being saved (looked up by the option slug when empty).
     * @return mixed
     */
    public static function sanitizeSecret(
        mixed $value,
        array $options,
        string $option_slug,
        string $section_id = ''
    ): mixed {
        $section_id = self::getSectionId($option_slug, $section_id);
        $submitted = is_array($value) ? $value : ['value' => $value];

        if ($section_id === '' || !SecretsApi::isAvailableFor($section_id)) {
            return self::sanitizeObfuscated($submitted['value'] ?? '', $options, $option_slug, $section_id);
        }

        // Already a placeholder (e.g. sanitize_option() running twice on add_option()).
        if (SecretsApi::isMarker($value)) {
            return $value;
        }

        $name = SecretsApi::getSecretName($section_id, $option_slug);
        $current = Options::getOption($option_slug, $section_id, '');
        $new = is_string($submitted['value'] ?? null) ? trim($submitted['value']) : '';
        $delete = !empty($submitted['delete']);

        if (!SecretsApi::canManage()) {
            if ($new !== '' || $delete) {
                self::addError($section_id, $option_slug, new WP_Error(
                    'secret_forbidden',
                    __('You do not have permission to manage secrets.', 'wp-settings-api')
                ));
            }

            return $current;
        }

        if ($delete) {
            $result = SecretsApi::delete($name);
            if (is_wp_error($result)) {
                self::addError($section_id, $option_slug, $result);

                return $current;
            }

            return '';
        }

        if ($new === '') {
            // Nothing submitted: migrate a plaintext value saved before the Secrets API was used, else keep it.
            if (!is_string($current) || $current === '' || SecretsApi::isMarker($current)) {
                return $current;
            }
            $new = $current;
        }

        $result = SecretsApi::set($name, $new);
        if (is_wp_error($result)) {
            // Fail closed: never write the new value to the option.
            self::addError($section_id, $option_slug, $result);

            return $current;
        }

        return SecretsApi::getMarker($name);
    }

    /**
     * Sanitize method for "repeater" fields: each row's sub-fields are sanitized by their own callback or
     * their type, empty rows are dropped, and rows are re-indexed (see Repeater::sanitizeRows()).
     * @param mixed $value The submitted rows.
     * @param array $options
     * @param string $option_slug
     * @param string $section_id The section being saved (looked up by the option slug when empty).
     * @return array<int, array<string, mixed>>
     */
    public static function sanitizeRepeater(
        mixed $value,
        array $options,
        string $option_slug,
        string $section_id = ''
    ): array {
        $field = self::getField($option_slug, $section_id);

        return $field === null ? [] : Repeater::sanitizeRows($field, $value);
    }

    /**
     * Sanitize a field's submitted value by its type, for fields without their own sanitize callback.
     * - checkbox: "on" or "off"
     * - email: sanitize_email(); url, file and image: esc_url_raw(); number: numeric values only
     * - select and radio: one of the field's option keys (else empty); multicheck and multiselect: only option keys
     * - text_array: text values with empty ones dropped
     * - textarea: sanitize_textarea_field() (keeps line breaks); wysiwyg: wp_kses_post() (keeps post HTML)
     * - anything else: sanitize_text_field(), deeply for arrays
     * @param SettingField $field
     * @param mixed $value The submitted value.
     * @return mixed
     */
    public static function sanitizeType(SettingField $field, mixed $value): mixed
    {
        $type = $field->getType();
        $multiple = self::getTypes(FieldTypes::FIELD_TYPE_MULTICHECK, FieldTypes::FIELD_TYPE_MULTISELECT);

        if (in_array($type, $multiple, true)) {
            return is_array($value) ?
                array_filter($value, static fn(mixed $item): bool => self::isOptionKey($field, $item)) :
                [];
        }

        if (in_array($type, self::getTypes(FieldTypes::FIELD_TYPE_TEXT_ARRAY), true)) {
            $values = is_array($value) ? map_deep($value, 'sanitize_text_field') : [sanitize_text_field($value)];

            return array_values(array_filter($values, static fn(mixed $item): bool => $item !== ''));
        }

        if (is_array($value)) {
            return map_deep($value, 'sanitize_text_field');
        }

        if (!is_scalar($value)) {
            return '';
        }

        $value = (string)$value;

        return match ($type) {
            FieldTypes::FIELD_TYPE_CHECKBOX => $value === Repeater::CHECKBOX_ON ?
                Repeater::CHECKBOX_ON :
                Repeater::CHECKBOX_OFF,
            FieldTypes::FIELD_TYPE_EMAIL => sanitize_email($value),
            FieldTypes::FIELD_TYPE_FILE,
            FieldTypes::FIELD_TYPE_IMAGE,
            FieldTypes::FIELD_TYPE_URL => esc_url_raw($value),
            FieldTypes::FIELD_TYPE_NUMBER => is_numeric($value) ? $value : '',
            FieldTypes::FIELD_TYPE_RADIO,
            FieldTypes::FIELD_TYPE_SELECT => self::isOptionKey($field, $value) ? $value : '',
            FieldTypes::FIELD_TYPE_TEXTAREA => sanitize_textarea_field($value),
            FieldTypes::FIELD_TYPE_WYSIWYG => wp_kses_post($value),
            default => sanitize_text_field($value),
        };
    }

    /**
     * Register a settings error for a secret field.
     * @param string $section_id
     * @param string $option_slug
     * @param WP_Error $error
     */
    private static function addError(string $section_id, string $option_slug, WP_Error $error): void
    {
        add_settings_error(
            $section_id,
            sprintf('secret-%s', $option_slug),
            sprintf(
                /* translators: 1: Field ID, 2: Error message. */
                esc_html__('Secret "%1$s" was not saved: %2$s', 'wp-settings-api'),
                esc_html($option_slug),
                esc_html($error->get_error_message())
            )
        );
    }

    /**
     * Gets the Section ID of the option.
     * @param string $option_slug
     * @param string $section_id Only look in this section (all sections when empty).
     * @return string
     */
    private static function getSectionId(string $option_slug, string $section_id = ''): string
    {
        return self::getField($option_slug, $section_id)?->getSectionId() ?? '';
    }

    /**
     * Gets the registered field for an option key.
     * Fields in different sections (or plugins) can share a name, so pass the section being saved.
     * @param string $option_slug
     * @param string $section_id Only look in this section (all sections when empty).
     * @return SettingField|null
     */
    private static function getField(string $option_slug, string $section_id = ''): ?SettingField
    {
        $all_fields = FieldManager::getFields();
        $sections = $section_id === '' ? $all_fields : [$section_id => $all_fields[$section_id] ?? []];

        // Iterate over registered fields and see if we can find proper callback.
        foreach ($sections as $fields) {
            /**
             * Filed object.
             * @var SettingField $field
             */
            foreach ($fields as $field) {
                if ($field instanceof SettingField && $field->getName() === $option_slug) {
                    return $field;
                }
            }
        }

        return null;
    }

    /**
     * Field types the way SettingField::getType() returns them (`text_array` is `textArray`).
     * @param string ...$types
     * @return string[]
     */
    private static function getTypes(string ...$types): array
    {
        return array_map(static fn(string $type): string => (new SettingField())->setType($type)->getType(), $types);
    }

    /**
     * Is the value one of the field's option keys (including keys inside option groups)?
     * @param SettingField $field
     * @param mixed $value
     * @return bool
     */
    private static function isOptionKey(SettingField $field, mixed $value): bool
    {
        if (!is_scalar($value)) {
            return false;
        }

        $keys = [];
        foreach ($field->getOptions() as $key => $label) {
            $keys = [...$keys, ...(is_array($label) ? array_keys($label) : [$key])];
        }

        return in_array((string)$value, array_map('strval', $keys), true);
    }
}
