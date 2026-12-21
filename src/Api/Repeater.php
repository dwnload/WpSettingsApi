<?php

declare(strict_types=1);

namespace Dwnload\WpSettingsApi\Api;

use Dwnload\WpSettingsApi\Settings\FieldTypes;
use function array_keys;
use function array_map;
use function array_values;
use function call_user_func;
use function esc_url_raw;
use function in_array;
use function is_array;
use function is_callable;
use function is_numeric;
use function is_scalar;
use function is_string;
use function sanitize_email;
use function sanitize_text_field;
use function sanitize_textarea_field;

/**
 * Class Repeater
 * Repeater fields store a list of rows: `section[repeater][0][sub_field]`, read back as
 * `[['sub_field' => 'value', …], …]`.
 * @package Dwnload\WpSettingsApi\Api
 */
class Repeater
{

    /** Value an unchecked checkbox submits (its hidden input, see FieldTypes::checkbox()). */
    public const string CHECKBOX_OFF = 'off';

    /** Value a checked checkbox submits. */
    public const string CHECKBOX_ON = 'on';

    /** Row index in the repeater's template row; admin.js replaces it with the next free index. */
    public const string INDEX_PLACEHOLDER = '__INDEX__';

    /** Field types a repeater row can hold. */
    public const array SUPPORTED_TYPES = [
        FieldTypes::FIELD_TYPE_CHECKBOX,
        FieldTypes::FIELD_TYPE_COLOR,
        FieldTypes::FIELD_TYPE_COLOR_ALPHA,
        FieldTypes::FIELD_TYPE_DATE,
        FieldTypes::FIELD_TYPE_DATETIME,
        FieldTypes::FIELD_TYPE_EMAIL,
        FieldTypes::FIELD_TYPE_FILE,
        FieldTypes::FIELD_TYPE_IMAGE,
        FieldTypes::FIELD_TYPE_NUMBER,
        FieldTypes::FIELD_TYPE_PASSWORD,
        FieldTypes::FIELD_TYPE_RADIO,
        FieldTypes::FIELD_TYPE_SELECT,
        FieldTypes::FIELD_TYPE_TEXT,
        FieldTypes::FIELD_TYPE_TEXTAREA,
        FieldTypes::FIELD_TYPE_URL,
    ];

    /** Sub-field types whose value can title a row (not passwords, checkboxes, colors, options or files). */
    public const array TITLE_TYPES = [
        FieldTypes::FIELD_TYPE_DATE,
        FieldTypes::FIELD_TYPE_DATETIME,
        FieldTypes::FIELD_TYPE_EMAIL,
        FieldTypes::FIELD_TYPE_NUMBER,
        FieldTypes::FIELD_TYPE_TEXT,
        FieldTypes::FIELD_TYPE_TEXTAREA,
        FieldTypes::FIELD_TYPE_URL,
    ];

    /**
     * Can a field of this type be used inside a repeater row?
     * @param string $type A field type, as set (`datetime-local`) or as SettingField::getType() returns it.
     * @return bool
     */
    public static function isSupported(string $type): bool
    {
        return self::hasType($type, self::SUPPORTED_TYPES);
    }

    /**
     * Does a sub-field of this type title its row?
     * @param string $type A field type, as set (`datetime-local`) or as SettingField::getType() returns it.
     * @return bool
     */
    public static function isTitleType(string $type): bool
    {
        return self::hasType($type, self::TITLE_TYPES);
    }

    /**
     * Get the repeater's supported sub-fields.
     * @param SettingField $repeater
     * @return SettingField[]
     */
    public static function getFields(SettingField $repeater): array
    {
        $fields = [];
        foreach ($repeater->getFields() ?? [] as $field) {
            if ($field instanceof SettingField && self::isSupported($field->getType())) {
                $fields[] = $field;
            }
        }

        return $fields;
    }

    /**
     * Is the sub-field's value masked when shown (password and obfuscated sub-fields)?
     * @param SettingField $field
     * @return bool
     */
    public static function isMasked(SettingField $field): bool
    {
        return $field->getType() === FieldTypes::FIELD_TYPE_PASSWORD || $field->isObfuscated();
    }

    /**
     * Sanitize submitted rows. Only the repeater's supported sub-fields are kept, empty rows are
     * dropped, and rows are re-indexed from 0 in the order they were submitted.
     * A masked sub-field (see isMasked()) submitted with its mask unchanged keeps the value stored for that row:
     * rows keep the index they were rendered with in their input names, and added rows get a new index.
     * @param SettingField $repeater
     * @param mixed $rows
     * @return array<int, array<string, string>>
     */
    public static function sanitizeRows(SettingField $repeater, mixed $rows): array
    {
        if (!is_array($rows)) {
            return [];
        }

        $fields = self::getFields($repeater);
        $stored = Options::getRepeaterRows($repeater->getId(), $repeater->getSectionId());
        $sanitized = [];
        foreach ($rows as $index => $row) {
            if (!is_array($row)) {
                continue;
            }

            $clean = [];
            foreach ($fields as $field) {
                $name = $field->getName();
                $value = $row[$name] ?? '';
                if (
                    self::isMasked($field) &&
                    is_string($value) &&
                    Options::isObfuscated($value) &&
                    isset($stored[$index][$name])
                ) {
                    $clean[$name] = $stored[$index][$name];
                    continue;
                }

                $clean[$name] = self::sanitizeValue($field, $value, $row);
            }

            if (!self::isEmptyRow($clean)) {
                $sanitized[] = $clean;
            }
        }

        return array_values($sanitized);
    }

    /**
     * Normalize stored rows: a list of arrays (anything else is dropped).
     * @param mixed $rows
     * @return array<int, array<string, mixed>>
     */
    public static function normalizeRows(mixed $rows): array
    {
        if (!is_array($rows)) {
            return [];
        }

        $normalized = [];
        foreach ($rows as $row) {
            if (is_array($row)) {
                $normalized[] = $row;
            }
        }

        return $normalized;
    }

    /**
     * Sanitize one sub-field value: its own sanitize callback if it has one, otherwise by type.
     * A sub-field callback is called with ($value, $row, $field_name).
     * @param SettingField $field
     * @param mixed $value
     * @param array $row The submitted row.
     * @return mixed
     */
    private static function sanitizeValue(SettingField $field, mixed $value, array $row): mixed
    {
        $callback = $field->getSanitizeCallback();
        if (!empty($callback) && is_callable($callback)) {
            return call_user_func($callback, $value, $row, $field->getName());
        }

        if (!is_scalar($value)) {
            return '';
        }

        $value = (string)$value;

        return match ($field->getType()) {
            FieldTypes::FIELD_TYPE_CHECKBOX => $value === self::CHECKBOX_ON ? self::CHECKBOX_ON : self::CHECKBOX_OFF,
            FieldTypes::FIELD_TYPE_EMAIL => sanitize_email($value),
            FieldTypes::FIELD_TYPE_FILE,
            FieldTypes::FIELD_TYPE_IMAGE,
            FieldTypes::FIELD_TYPE_URL => esc_url_raw($value),
            FieldTypes::FIELD_TYPE_NUMBER => is_numeric($value) ? $value : '',
            FieldTypes::FIELD_TYPE_RADIO,
            FieldTypes::FIELD_TYPE_SELECT => self::isOption($field, $value) ? $value : '',
            FieldTypes::FIELD_TYPE_TEXTAREA => sanitize_textarea_field($value),
            default => sanitize_text_field($value),
        };
    }

    /**
     * Is the value one of the field's option keys?
     * @param SettingField $field
     * @param string $value
     * @return bool
     */
    private static function isOption(SettingField $field, string $value): bool
    {
        $options = $field->getOptions();

        return is_array($options) && in_array($value, array_map('strval', array_keys($options)), true);
    }

    /**
     * A row is empty when every value is blank (an unchecked checkbox counts as blank).
     * @param array<string, mixed> $row
     * @return bool
     */
    private static function isEmptyRow(array $row): bool
    {
        foreach ($row as $value) {
            if ($value !== '' && $value !== self::CHECKBOX_OFF && $value !== null) {
                return false;
            }
        }

        return true;
    }

    /**
     * Is the type in the list? Both are compared the way SettingField::getType() returns types.
     * @param string $type
     * @param string[] $types
     * @return bool
     */
    private static function hasType(string $type, array $types): bool
    {
        return in_array(self::normalizeType($type), array_map(self::normalizeType(...), $types), true);
    }

    /**
     * A field type the way SettingField::getType() returns it (`datetime-local` is `datetimeLocal`).
     * @param string $type
     * @return string
     */
    private static function normalizeType(string $type): string
    {
        return new SettingField()->setType($type)->getType();
    }
}
