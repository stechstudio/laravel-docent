<?php

declare(strict_types=1);

namespace STS\Docent\Contact;

use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * One host-defined field on the contact form, read from `contact.fields`.
 *
 * Definitions are validated when the form is built, so a typo in config fails
 * loudly the first time the form renders rather than quietly dropping a field
 * someone relies on.
 */
final class ContactField
{
    public const TYPES = ['text', 'textarea', 'email', 'url', 'tel', 'select', 'checkbox'];

    /**
     * @param  array<string, string>  $options  Submitted value => label.
     */
    public function __construct(
        public readonly string $name,
        public readonly string $label,
        public readonly string $type,
        public readonly bool $required,
        public readonly array $options = [],
        public readonly ?string $placeholder = null,
        public readonly ?string $help = null,
    ) {}

    /** @param array<array-key, mixed> $definition */
    public static function fromConfig(array $definition): self
    {
        $name = $definition['name'] ?? null;

        if (! is_string($name) || preg_match('/^[a-z][a-z0-9_]{0,63}$/', $name) !== 1) {
            throw new InvalidArgumentException('Each Docent contact field needs a `name` of lowercase letters, numbers, and underscores, starting with a letter.');
        }

        $type = $definition['type'] ?? 'text';

        if (! is_string($type) || ! in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException("Docent contact field [{$name}] has an unknown type. Use one of: ".implode(', ', self::TYPES).'.');
        }

        $options = self::options($name, $definition['options'] ?? []);

        if ($type === 'select' && $options === []) {
            throw new InvalidArgumentException("Docent contact field [{$name}] is a select, so it needs `options`.");
        }

        $label = $definition['label'] ?? null;

        return new self(
            name: $name,
            label: __(is_string($label) && $label !== '' ? $label : ucfirst(str_replace('_', ' ', $name))),
            type: $type,
            required: (bool) ($definition['required'] ?? false),
            options: $options,
            placeholder: self::translated($definition['placeholder'] ?? null),
            help: self::translated($definition['help'] ?? null),
        );
    }

    /** @return list<mixed> */
    public function rules(): array
    {
        $presence = $this->required ? 'required' : 'nullable';

        return match ($this->type) {
            'checkbox' => $this->required ? ['accepted'] : ['nullable', 'boolean'],
            'select' => [$presence, 'string', Rule::in(array_map('strval', array_keys($this->options)))],
            'email' => [$presence, 'string', 'email', 'max:255'],
            'url' => [$presence, 'string', 'url', 'max:2048'],
            'textarea' => [$presence, 'string', 'max:5000'],
            default => [$presence, 'string', 'max:255'],
        };
    }

    /** The value as a person reads it: a select's label, a checkbox's yes/no. */
    public function display(mixed $value): string
    {
        return match ($this->type) {
            'checkbox' => filter_var($value, FILTER_VALIDATE_BOOLEAN) ? __('docent::ui.contact.yes') : __('docent::ui.contact.no'),
            'select' => $this->options[(string) $value] ?? (string) $value,
            default => is_scalar($value) ? (string) $value : '',
        };
    }

    /** @return array<string, string> */
    private static function options(string $name, mixed $options): array
    {
        if (! is_array($options)) {
            throw new InvalidArgumentException("Docent contact field [{$name}] has invalid `options`; use a list or a value => label map.");
        }

        $normalized = [];

        foreach ($options as $value => $label) {
            if (! is_scalar($label)) {
                throw new InvalidArgumentException("Docent contact field [{$name}] has an option that is not a string.");
            }

            $normalized[array_is_list($options) ? (string) $label : (string) $value] = __((string) $label);
        }

        return $normalized;
    }

    private static function translated(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? __($value) : null;
    }
}
