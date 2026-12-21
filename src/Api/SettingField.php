<?php

declare(strict_types=1);

namespace Dwnload\WpSettingsApi\Api;

use Dwnload\WpSettingsApi\Settings\FieldTypes;
use TheFrosty\WpUtilities\Models\BaseModel;
use function lcfirst;
use function str_replace;
use function ucwords;

/**
 * Class SettingField
 * @package Dwnload\WpSettingsApi\Api
 */
class SettingField extends BaseModel
{

    /**
     * Array key values.
     */
    public const string ID = 'id';
    public const string ATTRIBUTES = 'attributes';
    public const string CLASS_OBJECT = 'class_object';
    public const string DEFAULT = 'default';
    public const string DESC = 'description';
    public const string LABEL = 'label';
    public const string NAME = 'name';
    public const string OPTIONS = 'options';
    public const string SANITIZE = 'sanitize_callback';
    public const string SECTION_ID = 'section_id';
    public const string SIZE = 'size';
    public const string TYPE = 'type';
    public const string REPEATER_FIELDS = 'fields';
    public const string FIELD_OBJECT = self::class;

    /** Args key: render the field with this value instead of the stored option (used by repeater rows). */
    public const string VALUE = 'value';

    /**
     * The Fields description.
     * @var string|null $description
     */
    private ?string $description = null;

    /**
     * The Fields default value.
     * @var mixed $default
     */
    private mixed $default = '';

    /**
     * The Fields label (description).
     * @var string $label
     */
    private string $label = '';

    /**
     * The Fields name.
     * - used internally.
     * @var string $name
     */
    private string $name;

    /**
     * The Fields callback object.
     * - if null the Field type name needs to have a method in the FieldTypes class.
     * @var mixed $class_object
     */
    private mixed $class_object = null;

    /**
     * The Fields options array.
     * - used for html array options like radios, checkboxes, etc.
     * @var array $options
     */
    private array $options = [];

    /**
     * The Fields sanitize method callback.
     * @var mixed $sanitize_callback
     */
    private mixed $sanitize_callback = null;

    /**
     * The Fields Section it's attached to.
     * @var string $section_id
     */
    private string $section_id;

    /**
     * The Fields CSS size attribute.
     * @var string $size
     */
    private string $size;

    /**
     * The Fields input type.
     * - optional
     * @var string $type
     */
    private string $type = FieldTypes::DEFAULT_TYPE;

    /**
     * Repeater fields array
     * @var SettingField[] $fields
     */
    private ?array $fields = null;

    /**
     * The Fields name.
     * @var bool $obfuscated
     */
    private bool $obfuscated = false;

    /**
     * The Fields attributes array.
     * - used for additional inline attributes.
     * @var array $attributes
     */
    private array $attributes = [];

    /**
     * Sets the Fields description.
     * @param string $description
     * @return self
     */
    public function setDescription(string $description): self
    {
        $this->description = $description;

        return $this;
    }

    /**
     * Gets the Fields description.
     * @return string
     */
    public function getDescription(): string
    {
        return $this->description ?? '';
    }

    /**
     * Sets the Fields default value.
     * @param mixed $default
     * @return self
     */
    public function setDefault(mixed $default): self
    {
        $this->default = $default;

        return $this;
    }

    /**
     * Gets the Fields default value.
     * @return mixed
     */
    public function getDefault(): mixed
    {
        return $this->default;
    }

    /**
     * Sets the Fields label (description).
     * @param string $label
     * @return self
     */
    public function setLabel(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    /**
     * Gets Fields label (description).
     * @return string
     */
    public function getLabel(): string
    {
        return $this->label;
    }

    /**
     * Sets the Fields name.
     * @param string $name
     * @return self
     */
    public function setName(string $name): self
    {
        $this->name = $name;

        return $this;
    }

    /**
     * Gets the Fields name.
     * @return string
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Gets the Fields ID (AKA name).
     * @return string
     */
    public function getId(): string
    {
        return $this->name;
    }

    /**
     * Set the Fields output object.
     * @param mixed $class_object
     * @return self
     */
    public function setClassObject(mixed $class_object): self
    {
        $this->class_object = $class_object;

        return $this;
    }

    /**
     * Get the Fields output object.
     * @return mixed
     */
    public function getClassObject(): mixed
    {
        return $this->class_object;
    }

    /**
     * Set the Fields options array.
     * - optional
     * @param array $options
     * @return self
     */
    public function setOptions(array $options): self
    {
        $this->options = $options;

        return $this;
    }

    /**
     * Get the Fields options array.
     * @return array
     */
    public function getOptions(): array
    {
        return $this->options;
    }

    /**
     * Set the Fields sanitize callback.
     * - optional
     * @param mixed $sanitize
     * @return self
     */
    public function setSanitizeCallback(mixed $sanitize): self
    {
        $this->sanitize_callback = $sanitize;

        return $this;
    }

    /**
     * Get the "sanitize" callback (if set).
     * @return mixed
     */
    public function getSanitizeCallback(): mixed
    {
        return $this->sanitize_callback;
    }

    /**
     * Set the Fields Section ID.
     * - optional
     * @param string $section_id
     * @return self
     */
    public function setSectionId(string $section_id): self
    {
        $this->section_id = $section_id;

        return $this;
    }

    /**
     * Get the Fields Section ID.
     * @return string
     */
    public function getSectionId(): string
    {
        return $this->section_id;
    }

    /**
     * Set the Fields size.
     * @param string $size
     * @return self
     */
    public function setSize(string $size): self
    {
        $this->size = $size;

        return $this;
    }

    /**
     * Get the Fields size.
     * @return string
     */
    public function getSize(): string
    {
        return $this->size ?? FieldTypes::DEFAULT_SIZE;
    }

    /**
     * Set the Fields input type (defaults to 'text').
     * @param string $type
     * @return self
     */
    public function setType(string $type): self
    {
        $this->type = $type;

        return $this;
    }

    /**
     * Get the Fields type.
     * @return string
     * @since 2.8.1 Replace "_" & "-". Example: Type=datetime-local, Method=datetimeLocal().
     */
    public function getType(): string
    {
        return str_replace(['_', '-'], '', lcfirst(ucwords($this->type, '_-')));
    }

    /**
     * Set the Fields input type (defaults to 'text').
     * @param SettingField[] $fields
     * @return self
     */
    public function setFields(array $fields): self
    {
        $this->fields = $fields;

        return $this;
    }

    /**
     * Get the Fields type.
     * @return array|null
     */
    public function getFields(): ?array
    {
        return $this->fields;
    }

    /**
     * Set the Fields as being obfuscated.
     * @param bool $obfuscated
     * @return self
     */
    public function setObfuscate(bool $obfuscated = true): self
    {
        $this->obfuscated = $obfuscated;

        return $this;
    }

    /**
     * Is the Field obfuscated?
     * @return bool
     */
    public function isObfuscated(): bool
    {
        return $this->obfuscated;
    }

    /**
     * Set the Fields attributes array.
     * - optional
     * @param array $attributes
     * @return self
     */
    public function setAttributes(array $attributes): self
    {
        $this->attributes = $attributes;

        return $this;
    }

    /**
     * Get the Fields attributes array.
     * @return array
     */
    public function getAttributes(): array
    {
        return $this->attributes;
    }

    /**
     * Get all serializable fields for toArray().
     * @return string[]
     */
    protected function getSerializableFields(): array
    {
        return [
            self::ID,
            self::ATTRIBUTES,
            self::CLASS_OBJECT,
            self::DEFAULT,
            self::DESC,
            self::LABEL,
            self::NAME,
            self::OPTIONS,
            self::SANITIZE,
            self::SECTION_ID,
            self::SIZE,
            self::TYPE,
            self::REPEATER_FIELDS,
            self::FIELD_OBJECT,
        ];
    }
}
