<?php

declare(strict_types=1);

namespace Dwnload\WpSettingsApi\Api;

use Dwnload\WpSettingsApi\Settings\SectionManager;
use function array_key_exists;
use function get_option;
use function get_site_option;
use function intdiv;
use function is_array;
use function is_scalar;
use function is_string;
use function max;
use function mb_strlen;
use function mb_substr;
use function method_exists;
use function min;
use function str_contains;
use function str_repeat;

/**
 * Class Options
 * @package Dwnload\WpSettingsApi\Api
 */
class Options
{

    /**
     * The character obfuscated values are masked with.
     */
    public const string OBFUSCATE_CHARACTER = '*';

    /**
     * The fewest mask characters in an obfuscated value; isObfuscated() looks for this many in a row.
     */
    public const int OBFUSCATE_MIN_MASK = 4;

    /**
     * At most this share of an obfuscated value is shown (1 / 4), so short values stay hidden.
     */
    public const int OBFUSCATE_VISIBLE_DIVISOR = 4;

    /**
     * Get the value of a settings field
     * @param string $option_key Settings field key name in the section option array.
     * @param string|null $section_id The Section object ID the option belongs too.
     * @param mixed $default (Optional) Default value if option is not found.
     *                          Defaults to an empty string.
     * @return mixed
     */
    public static function getOption(string $option_key, ?string $section_id = null, mixed $default = ''): mixed
    {
        if (empty($section_id)) {
            $section_id = self::getSectionId($option_key);
        }

        $options = self::getOptions($section_id);

        return $options[$option_key] ?? $default;
    }

    /**
     * Get the full settings Section ID array.
     * @param string $section_id The Section object ID the option belongs too.
     * @return mixed Value set for the option. Defaults to an empty array.
     */
    public static function getOptions(string $section_id): mixed
    {
        // Sections on a network settings page are stored as network options (never mixed with site options).
        // SectionManager may come from an older copy of this package (bundled by another plugin) without it.
        if (method_exists(SectionManager::class, 'isNetworkSection') && SectionManager::isNetworkSection($section_id)) {
            return self::getNetworkOptions($section_id);
        }

        return get_option($section_id, []);
    }

    /**
     * Get the value of a field on a network settings page.
     * Always reads the network option, even when the network page isn't registered in this request.
     * @param string $option_key Settings field key name in the section option array.
     * @param string $section_id The Section object ID the option belongs too.
     * @param mixed $default (Optional) Default value if option is not found.
     * @return mixed
     */
    public static function getNetworkOption(string $option_key, string $section_id, mixed $default = ''): mixed
    {
        $options = self::getNetworkOptions($section_id);

        return is_array($options) && array_key_exists($option_key, $options) ? $options[$option_key] : $default;
    }

    /**
     * Get all values of a section on a network settings page.
     * @param string $section_id The Section object ID.
     * @return mixed
     */
    public static function getNetworkOptions(string $section_id): mixed
    {
        return get_site_option($section_id, []);
    }

    /**
     * Get the rows of a "repeater" field: a list of `['sub_field' => value, …]` arrays.
     * @param string $option_key Settings field key name in the section option array.
     * @param string $section_id The Section object ID the option belongs too.
     * @return array<int, array<string, mixed>>
     */
    public static function getRepeaterRows(string $option_key, string $section_id): array
    {
        return Repeater::normalizeRows(self::getOption($option_key, $section_id, []));
    }

    /**
     * Get the plaintext value of a "secret" field.
     * Reads from the WordPress Secrets API (7.2+) when available, falling back to the option value
     * (pre-7.2, or a plaintext value not yet migrated). Returns null when there is no usable value.
     * @param string $option_key Settings field key name in the section option array.
     * @param string $section_id The Section object ID the option belongs too.
     * @return string|null
     */
    public static function getSecret(string $option_key, string $section_id): ?string
    {
        if (SecretsApi::isAvailableFor($section_id)) {
            $secret = SecretsApi::reveal(SecretsApi::getSecretName($section_id, $option_key));
            if ($secret !== null) {
                return $secret;
            }
        }

        $value = self::getOption($option_key, $section_id, '');

        return is_string($value) && $value !== '' && !SecretsApi::isMarker($value) ? $value : null;
    }

    /**
     * Get the obfuscated option value.
     * At most `$len` characters (and never more than a quarter of the value) are left visible at the end, and
     * at least `OBFUSCATE_MIN_MASK` mask characters are always added, so isObfuscated() recognizes the
     * masked value when the form is saved unchanged.
     * @param string $option_key Settings field key name in the section option array.
     * @param string $section_id The Section object ID the option belongs too.
     * @param mixed $default (Optional) Default value if option is not found.
     *                          Defaults to an empty string.
     * @param int $len (Optional) The most characters to leave un-obfuscated. Defaults to `6`.
     * @return mixed|string
     */
    public static function getObfuscatedOption(
        string $option_key,
        string $section_id,
        mixed $default = '',
        int $len = 6
    ): mixed {
        $value = self::getOption($option_key, $section_id, $default);

        if (empty($value) || !is_scalar($value)) {
            return $value;
        }

        return self::obfuscate((string)$value, $len);
    }

    /**
     * Mask a value the way getObfuscatedOption() does (see there).
     * @param string $value
     * @param int $len (Optional) The most characters to leave un-obfuscated. Defaults to `6`.
     * @return string An empty value stays empty.
     */
    public static function obfuscate(string $value, int $len = 6): string
    {
        if ($value === '') {
            return '';
        }

        $length = mb_strlen($value);
        $visible = max(0, min($len, intdiv($length, self::OBFUSCATE_VISIBLE_DIVISOR)));

        return str_repeat(self::OBFUSCATE_CHARACTER, max($length - $visible, self::OBFUSCATE_MIN_MASK)) .
            mb_substr($value, $length - $visible);
    }

    /**
     * Is the value in question an obfuscated string?
     * @param string $value
     * @return bool
     */
    public static function isObfuscated(string $value): bool
    {
        return str_contains($value, str_repeat(self::OBFUSCATE_CHARACTER, self::OBFUSCATE_MIN_MASK));
    }

    /**
     * Get the Section ID by option key.
     * @param string $option_key
     * @return string
     */
    protected static function getSectionId(string $option_key): string
    {
        // Sections are stored per menu slug: [menu_slug => SettingSection[]].
        foreach (SectionManager::getSections() as $sections) {
            $sections = $sections instanceof SettingSection ? [$sections] : (array)$sections;
            foreach ($sections as $section) {
                if (!$section instanceof SettingSection) {
                    continue;
                }

                $options = self::getOptions($section->getId());
                if (is_array($options) && array_key_exists($option_key, $options)) {
                    return $section->getId();
                }
            }
        }

        return '';
    }
}
