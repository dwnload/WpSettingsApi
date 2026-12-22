<?php

declare(strict_types=1);

namespace Dwnload\WpSettingsApi\Settings;

use Dwnload\WpSettingsApi\Api\Options;
use Dwnload\WpSettingsApi\Api\Repeater;
use Dwnload\WpSettingsApi\Api\SecretsApi;
use Dwnload\WpSettingsApi\Api\SettingField;
use function __;
use function array_key_exists;
use function array_map;
use function array_merge;
use function attachment_url_to_postid;
use function checked;
use function count;
use function esc_attr;
use function esc_attr__;
use function esc_html;
use function esc_html__;
use function esc_textarea;
use function implode;
use function in_array;
use function is_array;
use function is_scalar;
use function is_string;
use function is_wp_error;
use function max;
use function method_exists;
use function ob_get_clean;
use function ob_start;
use function preg_match;
use function preg_replace;
use function selected;
use function sprintf;
use function str_replace;
use function strtolower;
use function wp_editor;
use function wp_get_attachment_image;
use function wp_kses_post;

/**
 * Class FieldTypes
 * phpcs:disable Generic.Files.LineLength.TooLong
 * @package Dwnload\WpSettingsApi\Settings
 */
class FieldTypes
{

    public const string DEFAULT_SIZE = 'regular';
    public const string DEFAULT_TYPE = 'text';

    public const string FIELD_TYPE_TEXT = 'text';
    public const string FIELD_TYPE_TEXT_ARRAY = 'text_array';
    public const string FIELD_TYPE_URL = 'url';
    public const string FIELD_TYPE_DATE = 'date';
    public const string FIELD_TYPE_DATETIME = 'datetime-local';
    public const string FIELD_TYPE_EMAIL = 'email';
    public const string FIELD_TYPE_COLOR = 'color';
    public const string FIELD_TYPE_COLOR_ALPHA = 'coloralpha';
    public const string FIELD_TYPE_NUMBER = 'number';
    public const string FIELD_TYPE_CHECKBOX = 'checkbox';
    public const string FIELD_TYPE_MULTICHECK = 'multicheck';
    public const string FIELD_TYPE_RADIO = 'radio';
    public const string FIELD_TYPE_SELECT = 'select';
    public const string FIELD_TYPE_MULTISELECT = 'multiselect';
    public const string FIELD_TYPE_TEXTAREA = 'textarea';
    public const string FIELD_TYPE_HTML = 'html';
    public const string FIELD_TYPE_WYSIWYG = 'wysiwyg';
    public const string FIELD_TYPE_FILE = 'file';
    public const string FIELD_TYPE_IMAGE = 'image';
    public const string FIELD_TYPE_PASSWORD = 'password';
    public const string FIELD_TYPE_SECRET = 'secret';
    public const string FIELD_TYPE_REPEATER = 'repeater';

    /**
     * Characters a wp_editor() ID can't have (see getEditorId()).
     */
    public const string EDITOR_ID_INVALID_CHARACTERS = '/[^a-z0-9_]/';

    /**
     * Rebuilds the SettingField object from the incoming `add_settings_field` $args Array.
     * @param array<string, mixed> $args Array of SettingField object parameters
     * @return SettingField
     */
    public function getSettingFieldObject(array $args): SettingField
    {
        if (
            isset($args[SettingField::FIELD_OBJECT]) &&
            $args[SettingField::FIELD_OBJECT] instanceof SettingField
        ) {
            return $args[SettingField::FIELD_OBJECT];
        }

        unset($args[SettingField::FIELD_OBJECT]);

        return new SettingField($args);
    }

    /**
     * Renders an input text field.
     * @param array $args Array of Field object parameters
     * @param array|null $_args Unused; kept for backward compatibility (repeater rows pass SettingField::VALUE).
     */
    public function text(array $args, ?array $_args = null): void
    {
        $output = $this->getInputField($args, $_args);
        $output .= $this->getFieldDescription($args);

        echo $output; // phpcs:ignore WordPress.XSS.EscapeOutput.OutputNotEscaped
    }

    /**
     * Renders an input text array field.
     * @param array $args Array of Field object parameters
     */
    public function textArray(array $args): void
    {
        $field = $this->getSettingFieldObject($args);
        $value = $this->getFieldValue($field, $args);
        $getInputField = fn(mixed $value, int $key): string => sprintf(
            '<div class="FieldType_%1$s"><input type="%1$s" class="%2$s-text %7$s" id="%3$s[%4$s][%8$s]"
name="%3$s[%4$s][]" value="%5$s"%6$s> <a href="javascript:;" class="button dodelete-%3$s[%4$s]"
data-key="%8$s">Remove</a></div>',
            self::FIELD_TYPE_TEXT,
            $field->getSize(),
            $field->getSectionId(),
            $field->getId(),
            esc_attr($value),
            $this->getExtraFieldParams($args),
            implode(
                ' ',
                array_map('sanitize_html_class', $field->getAttributes()['class'] ?? [])
            ),
            $key
        );

        $output = '<ul>';
        if (is_array($value) && $value !== []) {
            foreach ($value as $key => $val) {
                $output .= "<li data-repeatable='$key'>";
                $output .= $getInputField($val, $key);
                $output .= '</li>';
            }
        } else {
            // One row to type in (and for "Add" to copy), also when every value was removed.
            $output .= "<li data-repeatable='0'>";
            $output .= $getInputField(is_array($value) ? '' : $value, 0);
            $output .= '</li>';
        }

        $output .= '</ul>';

        $output .= sprintf(
            '<a href="javascript:;" class="button docopy-%1$s[%2$s]">Add</a>',
            $field->getSectionId(),
            $field->getId()
        );
        $output .= $this->getFieldDescription($args);

        echo $output; // phpcs:ignore WordPress.XSS.EscapeOutput.OutputNotEscaped
    }

    /**
     * Renders an input number field.
     * @param array<string, mixed> $args Array of Field object parameters
     */
    public function number(array $args): void
    {
        $args[SettingField::TYPE] = self::FIELD_TYPE_NUMBER;
        $args[SettingField::ATTRIBUTES]['step'] ??= 'any';

        $this->text($args);
    }

    /**
     * Renders an input password field.
     * @param array<string, mixed> $args Array of Field object parameters
     */
    public function password(array $args): void
    {
        $args[SettingField::TYPE] = self::FIELD_TYPE_PASSWORD;
        $this->text($args);
    }

    /**
     * Renders a secret field.
     * On WordPress 7.2+ the value is stored with the Secrets API (encrypted, never sent back to the browser).
     * On older versions it falls back to an obfuscated password field stored in the option.
     * @param array $args Array of Field object parameters
     */
    public function secret(array $args): void
    {
        $field = $this->getSettingFieldObject($args);

        if (!SecretsApi::isAvailableFor($field->getSectionId())) {
            // Don't mutate the registered field object.
            $field = (clone $field)->setObfuscate();
            $args[SettingField::FIELD_OBJECT] = $field;
            $args[SettingField::TYPE] = self::FIELD_TYPE_PASSWORD;
            $output = str_replace(
                'type="' . self::FIELD_TYPE_SECRET . '"',
                'type="' . self::FIELD_TYPE_PASSWORD . '" autocomplete="new-password"',
                $this->getInputField($args)
            );
            $output .= $this->getFieldDescription($args);

            echo $output; // phpcs:ignore WordPress.XSS.EscapeOutput.OutputNotEscaped
            return;
        }

        $name = SecretsApi::getSecretName($field->getSectionId(), $field->getId());
        $fingerprint = SecretsApi::getFingerprint($name);
        $can_manage = SecretsApi::canManage();

        $output = sprintf(
            '<div class="FieldType_%1$s"><input type="password" class="%2$s-text" id="%3$s[%4$s][value]"
name="%3$s[%4$s][value]" value="" autocomplete="new-password" placeholder="%5$s"%6$s%7$s></div>',
            esc_attr(self::FIELD_TYPE_SECRET),
            esc_attr($field->getSize()),
            esc_attr($field->getSectionId()),
            esc_attr($field->getId()),
            is_string($fingerprint) ?
                esc_attr__('Stored. Leave blank to keep the current value.', 'wp-settings-api') :
                esc_attr__('Not set', 'wp-settings-api'),
            $this->getExtraFieldParams($args),
            $can_manage ? '' : ' disabled'
        );

        if (is_string($fingerprint) && $can_manage) {
            $output .= sprintf(
                '<label for="%1$s[%2$s][delete]"><input type="checkbox" id="%1$s[%2$s][delete]"
name="%1$s[%2$s][delete]" value="1"> %3$s</label>',
                esc_attr($field->getSectionId()),
                esc_attr($field->getId()),
                esc_html__('Delete the stored secret', 'wp-settings-api')
            );
        }

        $status = match (true) {
            is_wp_error($fingerprint) => sprintf(
                /* translators: %s: Error message. */
                esc_html__('The stored secret can\'t be read: %s', 'wp-settings-api'),
                esc_html($fingerprint->get_error_message())
            ),
            is_string($fingerprint) => sprintf(
                /* translators: %s: Secret fingerprint. */
                esc_html__('Stored encrypted with the WordPress Secrets API (fingerprint: %s).', 'wp-settings-api'),
                '<code>' . esc_html($fingerprint) . '</code>'
            ),
            default => esc_html__('Stored encrypted with the WordPress Secrets API once saved.', 'wp-settings-api'),
        };
        if (!$can_manage) {
            $status .= ' ' . esc_html__('You do not have permission to change it.', 'wp-settings-api');
        }

        $output .= sprintf('<p class="description">%s</p>', $status);
        $output .= $this->getFieldDescription($args);

        echo $output; // phpcs:ignore WordPress.XSS.EscapeOutput.OutputNotEscaped
    }

    /**
     * Renders an input url field.
     * @param array<string, mixed> $args Array of Field object parameters
     */
    public function url(array $args): void
    {
        $args[SettingField::TYPE] = self::FIELD_TYPE_URL;
        $this->text($args);
    }

    /**
     * Renders an input date field.
     * @param array<string, mixed> $args Array of Field object parameters
     */
    public function date(array $args): void
    {
        $field = $this->getSettingFieldObject($args);
        $args[SettingField::TYPE] = self::FIELD_TYPE_DATE;
        $field->setAttributes(
            array_merge(
                $field->getAttributes(),
                ['pattern' => '\d{4}-\d{2}-\d{2}']
            )
        );
        $this->text($args);
    }

    /**
     * Renders an input datetime-local field.
     * @param array<string, mixed> $args Array of Field object parameters
     */
    public function datetimeLocal(array $args): void
    {
        $field = $this->getSettingFieldObject($args);
        $args[SettingField::TYPE] = self::FIELD_TYPE_DATETIME;
        $field->setAttributes(
            array_merge(
                $field->getAttributes(),
                ['pattern' => '[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}']
            )
        );
        ob_start();
        $this->text($args);
        // getType() is "datetimeLocal" (the method name): only fix the input type and wrapper class, not the value.
        $type = $field->getType();
        $html_type = self::FIELD_TYPE_DATETIME;
        echo str_replace( // phpcs:ignore WordPress.XSS.EscapeOutput.OutputNotEscaped
            [sprintf('type="%s"', $type), sprintf('class="FieldType_%s"', $type)],
            [sprintf('type="%s"', $html_type), sprintf('class="FieldType_%s"', $html_type)],
            (string)ob_get_clean()
        );
    }

    /**
     * Renders an input email field.
     * @param array<string, mixed> $args Array of Field object parameters
     */
    public function email(array $args): void
    {
        $args[SettingField::TYPE] = self::FIELD_TYPE_EMAIL;
        $this->text($args);
    }

    /**
     * Renders an input color field.
     * @param array $args Array of Field object parameters
     */
    public function color(array $args): void
    {
        // Don't mutate the registered field object, and keep the field's own classes.
        $field = clone $this->getSettingFieldObject($args);
        $args[SettingField::FIELD_OBJECT] = $field;
        $field->setAttributes(
            array_merge(
                $field->getAttributes(),
                ['class' => [...($field->getAttributes()['class'] ?? []), 'color-picker']]
            )
        );
        $field->setType(self::FIELD_TYPE_TEXT);
        $this->text($args);
    }

    /**
     * Renders an input color alpha field.
     * @param array $args Array of Field object parameters
     */
    public function coloralpha(array $args): void
    {
        // Don't mutate the registered field object, and keep the field's own classes.
        $field = clone $this->getSettingFieldObject($args);
        $args[SettingField::FIELD_OBJECT] = $field;
        $field->setAttributes(
            array_merge(
                $field->getAttributes(),
                [
                    'class' => [...($field->getAttributes()['class'] ?? []), 'color-picker'],
                    'data-alpha-enabled' => 'true',
                ]
            )
        );
        $field->setType(self::FIELD_TYPE_TEXT);
        $this->text($args);
    }

    /**
     * Renders an input file field.
     * @param array $args Array of Field object parameters
     * @param string $library_type Media library filter for the picker: '' (any file) or 'image'.
     */
    public function file(array $args, string $library_type = ''): void
    {
        $field = $this->getSettingFieldObject($args);
        $value = $this->getFieldValue($field, $args);
        $_id = sprintf('%s[%s]', $field->getSectionId(), $field->getId());
        $attachment_id = is_string($value) && $value !== '' ? attachment_url_to_postid($value) : 0;
        $is_image = $library_type === self::FIELD_TYPE_IMAGE;

        $field->setType(self::FIELD_TYPE_TEXT);
        ob_start();
        echo $this->getInputField($args); // phpcs:ignore WordPress.XSS.EscapeOutput.OutputNotEscaped
        $output = str_replace(
            sprintf('class="FieldType_%s"', self::FIELD_TYPE_TEXT),
            sprintf('class="FieldType_%s"', self::FIELD_TYPE_FILE),
            ob_get_clean()
        );
        $output = str_replace(
            '</div>',
            sprintf(
                '<button class="button secondary wpMediaUploader" type="button" value="%1$s" data-title="%3$s"
data-button="%4$s" data-library="%5$s" data-attachment-id="%6$d">%2$s</button>
<button class="button-link button-link-delete wpMediaRemove" type="button" aria-label="%7$s"%8$s>%9$s</button></div>',
                esc_attr__('Browse media', 'wp-settings-api'),
                esc_html__('Browse media', 'wp-settings-api'),
                $is_image ?
                    esc_attr__('Select an image', 'wp-settings-api') :
                    esc_attr__('Select a file', 'wp-settings-api'),
                $is_image ?
                    esc_attr__('Use this image', 'wp-settings-api') :
                    esc_attr__('Use this file', 'wp-settings-api'),
                esc_attr($library_type),
                $attachment_id,
                $is_image ?
                    esc_attr__('Remove image', 'wp-settings-api') :
                    esc_attr__('Remove file', 'wp-settings-api'),
                empty($value) ? ' hidden' : '',
                esc_html__('Remove', 'wp-settings-api')
            ),
            $output
        );
        $output .= $this->getFieldDescription($args);

        if (!empty($value)) {
            $output .= '<div id="' . esc_attr($_id) . '_preview" class="FieldType__file_preview">';
            if (preg_match('/\.(jpe?g|png|gif|ico|webp|avif)(\?.*)?$/i', (string) $value) === 1) {
                $output .= '<div class="FieldType__file_image">';
                $output .= wp_get_attachment_image($attachment_id, 'medium');
                $output .= '</div>';
            }

            $output .= '</div>';
        }

        echo $output; // phpcs:ignore WordPress.XSS.EscapeOutput.OutputNotEscaped
    }

    /**
     * Renders an input image (file) field.
     * @param array<string, mixed> $args Array of Field object parameters
     */
    public function image(array $args): void
    {
        $args[SettingField::TYPE] = self::FIELD_TYPE_FILE;
        $this->file($args, self::FIELD_TYPE_IMAGE);
    }

    /**
     * Renders an input checkbox field.
     * @param array $args Array of Field object parameters
     */
    public function checkbox(array $args): void
    {
        $field = $this->getSettingFieldObject($args);
        $value = $this->getFieldValue($field, $args);
        $_id = sprintf('%s[%s]', $field->getSectionId(), $field->getId());

        $output = '<div class="FieldType_checkbox">';
        $output .= sprintf('<input type="hidden" name="%1$s" value="off">', $_id);
        $output .= sprintf(
            '<input type="checkbox" class="checkbox" id="%1$s[%2$s]" name="%1$s[%2$s]" value="on"%3$s>',
            $field->getSectionId(),
            $field->getId(),
            checked($value, 'on', false)
        );
        $output .= sprintf('<label for="%1$s"></label>', $_id);
        $output .= '</div>';
        $output .= $this->getFieldDescription($args);

        echo $output; // phpcs:ignore WordPress.XSS.EscapeOutput.OutputNotEscaped
    }

    /**
     * Renders an input multi-checkbox field.
     * @param array $args Array of Field object parameters
     */
    public function multicheck(array $args): void
    {
        $field = $this->getSettingFieldObject($args);
        $value = $this->getFieldValue($field, $args);
        $value = is_array($value) ? array_map('esc_attr', $value) : esc_attr($value);

        $output = '<div class="FieldType_multicheckbox">';
        $output .= '<ul>';
        foreach ($field->getOptions() as $key => $label) {
            $checked = $value[$key] ?? '0';
            $output .= '<li>';
            $output .= sprintf(
                '<input type="checkbox" class="checkbox" id="%1$s[%2$s][%3$s]" name="%1$s[%2$s][%3$s]" 
value="%3$s"%4$s>',
                $field->getSectionId(),
                $field->getId(),
                esc_attr($key),
                checked($checked, $key, false)
            );
            $output .= sprintf(
                '<label for="%1$s[%2$s][%4$s]" title="%3$s">%5$s</label>',
                $field->getSectionId(),
                $field->getId(),
                esc_attr($label),
                esc_attr($key),
                esc_html($label)
            );
            $output .= '</li>';
        }

        $output .= '</ul>';
        $output .= '</div>';
        $output .= $this->getFieldDescription($args);

        echo $output; // phpcs:ignore WordPress.XSS.EscapeOutput.OutputNotEscaped
    }

    /**
     * Renders an input radio field.
     * @param array $args Array of Field object parameters
     */
    public function radio(array $args): void
    {
        $field = $this->getSettingFieldObject($args);
        $value = $this->getFieldValue($field, $args);

        $output = '<div class="FieldType_radio">';
        $output .= '<ul>';
        foreach ($field->getOptions() as $key => $label) {
            $output .= '<li>';
            $output .= sprintf(
                '<input type="radio" class="radio" id="%1$s[%2$s][%3$s]" name="%1$s[%2$s]" value="%3$s"%4$s >',
                $field->getSectionId(),
                $field->getId(),
                esc_attr($key),
                checked($value, $key, false)
            );
            $output .= sprintf(
                '<label for="%1$s[%2$s][%4$s]" title="%3$s">%5$s</label><br>',
                $field->getSectionId(),
                $field->getId(),
                esc_attr($label),
                esc_attr($key),
                esc_html($label)
            );
            $output .= '</li>';
        }

        $output .= '</ul>';
        $output .= '</div>';
        $output .= $this->getFieldDescription($args);

        echo $output; // phpcs:ignore WordPress.XSS.EscapeOutput.OutputNotEscaped
    }

    /**
     * Renders a select field.
     * @param array<string, mixed> $args Array of Field object parameters
     */
    public function select(array $args): void
    {
        $field = $this->getSettingFieldObject($args);
        $value = $this->getFieldValue($field, $args);

        $output = '<div class="FieldType_select">';
        $output .= sprintf(
            '<select class="select2 %1$s" name="%2$s[%3$s]" id="%2$s[%3$s]"%4$s>',
            $field->getSize(),
            $field->getSectionId(),
            $field->getId(),
            $this->getExtraFieldParams($args),
        );

        foreach ($field->getOptions() as $key => $label) {
            $view = isset($args['show_key_value']) && $args['show_key_value'] === true ? $key : $label;
            $output .= sprintf(
                '<option value="%1$s"%2$s>%3$s</option>',
                esc_attr($key),
                is_array($value) && in_array($key, $value, strict: true) ? ' selected' : selected($value, $key, false),
                esc_html($view)
            );
        }

        $output .= '</select>';
        $output .= '</div>';
        $output .= $this->getFieldDescription($args);

        echo $output; // phpcs:ignore WordPress.XSS.EscapeOutput.OutputNotEscaped
    }

    /**
     * Renders an input multi-select field.
     * @param array $args Array of Field object parameters
     * phpcd:disable Inpsyde.CodeQuality.NestingLevel.High
     */
    public function multiselect(array $args): void
    {
        $field = $this->getSettingFieldObject($args);
        $value = $this->getFieldValue($field, $args);
        $value = is_array($value) ? array_map('esc_attr', $value) : esc_attr($value);

        $output = '<div class="FieldType_multiselect">';
        $output .= sprintf(
            '<select class="select2 %1$s" name="%2$s[%3$s][]" id="%2$s[%3$s]" multiple%4$s>',
            $field->getSize(),
            $field->getSectionId(),
            $field->getId(),
            $this->getExtraFieldParams($args),
        );
        foreach ($field->getOptions() as $key => $label) {
            if (is_array($label)) {
                $output .= sprintf('<optgroup label="%s">', esc_attr($key));
                foreach ($label as $index => $val) {
                    $output .= sprintf(
                        '<option value="%1$s"%2$s>%3$s</option>',
                        esc_attr($index),
                        is_array($value) && in_array((string)$index, $value, strict: true) ? ' selected' : '',
                        esc_html($val)
                    );
                }

                $output .= '</optgroup>';
                continue;
            }

            $output .= sprintf(
                '<option value="%1$s"%2$s>%3$s</option>',
                esc_attr($key),
                is_array($value) && in_array((string)$key, $value, strict: true) ? ' selected' : '',
                esc_html($label)
            );
        }

        $output .= '</select>';
        $output .= '</div>';
        $output .= $this->getFieldDescription($args);

        echo $output; // phpcs:ignore WordPress.XSS.EscapeOutput.OutputNotEscaped
    }

    /**
     * Renders a textarea field.
     * @param array $args Array of Field object parameters
     */
    public function textarea(array $args): void
    {
        $field = $this->getSettingFieldObject($args);
        $value = $this->getFieldValue($field, $args);

        $output = '<div class="FieldType_textarea">';
        $output .= sprintf(
            '<textarea rows="5" cols="55" class="%1$s-text" id="%2$s[%3$s]" name="%2$s[%3$s]"%5$s>%4$s</textarea>',
            $field->getSize(),
            $field->getSectionId(),
            $field->getId(),
            esc_textarea((string)$value),
            $this->getExtraFieldParams($args)
        );
        $output .= '</div>';
        $output .= $this->getFieldDescription($args);

        echo $output; // phpcs:ignore WordPress.XSS.EscapeOutput.OutputNotEscaped
    }

    /**
     * Renders a textarea wysiwyg field.
     * @param array $args Array of Field object parameters
     */
    public function wysiwyg(array $args): void
    {
        $field = $this->getSettingFieldObject($args);
        $value = $this->getFieldValue($field, $args);

        $output = '<div class="FieldType_wysiwyg" style="max-width: 100%">';

        $editor_settings = [
            'teeny' => true,
            'textarea_name' => $field->getSectionId() . '[' . $field->getId() . ']',
            'textarea_rows' => 10,
        ];
        $editor_settings = array_merge($editor_settings, $field->getOptions());

        ob_start();
        wp_editor(is_scalar($value) ? (string)$value : '', $this->getEditorId($field), $editor_settings);

        $output .= ob_get_clean();
        $output .= '</div>';
        $output .= $this->getFieldDescription($args);

        echo $output; // phpcs:ignore WordPress.XSS.EscapeOutput.OutputNotEscaped
    }

    /**
     * Renders a repeater field: one collapsible row per stored row, a <template> row admin.js copies for
     * "Add row", and a "not supported" note for sub-field types repeaters can't hold (see Repeater).
     * With no stored rows, one empty row is shown so the field also works without JavaScript.
     * @param array $args Array of Field object parameters
     */
    public function repeater(array $args): void
    {
        $field = $this->getSettingFieldObject($args);
        $rows = Repeater::normalizeRows($this->getFieldValue($field, $args));

        $output = sprintf(
            '<div class="FieldType_repeater" data-repeater="%1$s[%2$s]" data-next-index="%3$d">',
            esc_attr($field->getSectionId()),
            esc_attr($field->getId()),
            max(count($rows), 1)
        );
        $output .= '<div class="FieldType_repeater__rows">';
        foreach ($rows as $index => $row) {
            $output .= $this->getRepeaterRow($field, (string)$index, $row);
        }
        if ($rows === []) {
            // A starter row with the sub-fields' defaults (dropped on save if left empty).
            $output .= $this->getRepeaterRow($field, '0', null);
        }
        $output .= '</div>';
        $output .= sprintf(
            '<template class="FieldType_repeater__template">%s</template>',
            $this->getRepeaterRow($field, Repeater::INDEX_PLACEHOLDER, null)
        );
        $output .= sprintf(
            '<p class="FieldType_repeater__footer"><button type="button" class="button" data-add>%s</button></p>',
            esc_html__('Add row', 'wp-settings-api')
        );
        $output .= '</div>';
        $output .= $this->getFieldDescription($args);

        echo $output; // phpcs:ignore WordPress.XSS.EscapeOutput.OutputNotEscaped
    }

    /**
     * Renders a html field.
     * @param array $args Array of Field object parameters
     */
    public function html(array $args): void
    {
        $field = $this->getSettingFieldObject($args);
        $value = $this->getFieldValue($field, $args);

        $output = '<div class="FieldType_html">';
        $output .= wp_kses_post($value ?? '');
        $output .= '</div>';
        $output .= $this->getFieldDescription($args);

        echo $output; // phpcs:ignore WordPress.XSS.EscapeOutput.OutputNotEscaped
    }

    /**
     * Renders an input field.
     * @param array $args Array of Field object parameters
     * @param array|null $_args
     * @return string
     */
    protected function getInputField(array $args, ?array $_args = null): string
    {
        $field = $this->getSettingFieldObject($args);
        $value = !$field->isObfuscated() || array_key_exists(SettingField::VALUE, $args) ?
            $this->getFieldValue($field, $args) :
            Options::getObfuscatedOption($field->getId(), $field->getSectionId(), $field->getDefault());

        return sprintf(
            '<div class="FieldType_%1$s"><input type="%1$s" class="%2$s-text %7$s" id="%3$s[%4$s]" name="%3$s[%4$s]"
value="%5$s"%6$s></div>',
            $field->getType(),
            $field->getSize(),
            $field->getSectionId(),
            $field->getId(),
            esc_attr($value),
            $this->getExtraFieldParams($args),
            implode(
                ' ',
                array_map('sanitize_html_class', $field->getAttributes()['class'] ?? [])
            )
        );
    }

    /**
     * Get the value to render: the args' value (repeater rows pass one) or the stored option.
     * @param SettingField $field
     * @param array<string, mixed> $args
     * @return mixed
     */
    protected function getFieldValue(SettingField $field, array $args): mixed
    {
        if (array_key_exists(SettingField::VALUE, $args)) {
            return $args[SettingField::VALUE];
        }

        return Options::getOption($field->getId(), $field->getSectionId(), $field->getDefault());
    }

    /**
     * Get field description for display.
     * @param array<string, mixed> $args settings field args
     * @return string
     */
    protected function getFieldDescription(array $args): string
    {
        if (!empty($args[SettingField::DESC])) {
            return sprintf('<p class="description">%s</p>', wp_kses_post($args[SettingField::DESC]));
        }

        return '';
    }

    /**
     * Helper to return extra parameters as a string.
     * @param array<string, mixed> $args settings field args
     * @return string
     */
    protected function getExtraFieldParams(array $args): string
    {
        $return = '';
        $attributes = $this->getSettingFieldObject($args)->getAttributes() ?? [];
        unset($attributes['class']); // Remove the `class` attribute from the list of attributes (since it requires an array value).

        foreach ($attributes as $key => $value) {
            $return .= sprintf(' %s="%s"', esc_attr($key), esc_attr($value));
        }

        return $return;
    }

    /**
     * Render one repeater row. Sub-fields go through the normal renderers with the row's section ID
     * (`section[repeater][index]`), so their inputs are named `section[repeater][index][sub_field]`.
     * @param SettingField $repeater
     * @param string $index Row index, or Repeater::INDEX_PLACEHOLDER for the template row.
     * @param array<string, mixed>|null $row Stored values, or null for a new row (sub-field defaults).
     * @return string
     */
    private function getRepeaterRow(SettingField $repeater, string $index, ?array $row): string
    {
        $base = sprintf('%s[%s][%s]', $repeater->getSectionId(), $repeater->getId(), $index);
        $title = '';
        $fields = '';

        foreach ($repeater->getFields() ?? [] as $sub_field) {
            if (!$sub_field instanceof SettingField) {
                continue;
            }

            if (!Repeater::isSupported($sub_field->getType())) {
                $fields .= sprintf(
                    '<p class="FieldType_repeater__field description">%s</p>',
                    sprintf(
                        /* translators: %s: Field type. */
                        esc_html__('The "%s" field type isn\'t supported in repeaters.', 'wp-settings-api'),
                        esc_html($sub_field->getType())
                    )
                );
                continue;
            }

            $sub = (clone $sub_field)->setSectionId($base);
            $value = $row === null ? $sub_field->getDefault() : ($row[$sub_field->getName()] ?? '');
            if ($title === '' && is_scalar($value) && Repeater::isTitleType($sub->getType())) {
                $title = (string)$value;
            }
            // Saved passwords (and obfuscated values) are masked; the mask saved back keeps the stored value.
            // Repeater and Options may come from an older copy of this package (bundled by another plugin).
            if (
                $row !== null &&
                is_scalar($value) &&
                method_exists(Repeater::class, 'isMasked') &&
                method_exists(Options::class, 'obfuscate') &&
                Repeater::isMasked($sub)
            ) {
                $value = Options::obfuscate((string)$value);
            }

            ob_start();
            $this->{$sub->getType()}([
                SettingField::ID => $sub->getId(),
                SettingField::DEFAULT => $sub->getDefault(),
                SettingField::DESC => $sub->getDescription(),
                SettingField::NAME => $sub->getLabel(),
                SettingField::OPTIONS => $sub->getOptions(),
                SettingField::SECTION_ID => $base,
                SettingField::SIZE => $sub->getSize(),
                SettingField::FIELD_OBJECT => $sub,
                SettingField::VALUE => $value,
            ]);
            $fields .= sprintf(
                '<div class="FieldType_repeater__field FieldType_repeater__field--%1$s">
<label class="FieldType_repeater__label" for="%2$s[%3$s]">%4$s</label>%5$s</div>',
                esc_attr($sub->getType()),
                esc_attr($base),
                esc_attr($sub->getId()),
                esc_html($sub->getLabel()),
                ob_get_clean()
            );
        }

        if ($title === '') {
            $title = $index === Repeater::INDEX_PLACEHOLDER ?
                __('New row', 'wp-settings-api') :
                sprintf(
                    /* translators: %d: Row number. */
                    __('Row %d', 'wp-settings-api'),
                    (int)$index + 1
                );
        }

        return sprintf(
            '<div class="FieldType_repeater__row" data-repeatable="%1$s">
<div class="FieldType_repeater__header">
<button type="button" class="FieldType_repeater__toggle" aria-expanded="true" aria-controls="%2$s">
<span class="FieldType_repeater__title">%3$s</span></button>
<span class="FieldType_repeater__actions">
<button type="button" class="button-link" data-move="up">%4$s</button>
<button type="button" class="button-link" data-move="down">%5$s</button>
<button type="button" class="button-link button-link-delete" data-remove>%6$s</button>
</span></div>
<div class="FieldType_repeater__fields" id="%2$s">%7$s</div>
</div>',
            esc_attr($index),
            esc_attr($base . '[fields]'),
            esc_html($title),
            esc_html__('Move up', 'wp-settings-api'),
            esc_html__('Move down', 'wp-settings-api'),
            esc_html__('Remove', 'wp-settings-api'),
            $fields
        );
    }

    /**
     * Get a wp_editor() ID for a field. It "may only contain lowercase letters and underscores" (digits work
     * too), and it's used as an HTML ID and in TinyMCE's settings, so other characters (hyphens, brackets,
     * uppercase) become underscores.
     * @param SettingField $field
     * @return string
     */
    private function getEditorId(SettingField $field): string
    {
        return (string)preg_replace(
            self::EDITOR_ID_INVALID_CHARACTERS,
            '_',
            strtolower(sprintf('%s_%s', $field->getSectionId(), $field->getId()))
        );
    }
}
