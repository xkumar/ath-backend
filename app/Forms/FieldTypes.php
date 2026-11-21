<?php

namespace App\Forms;

use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Field definitions live as JSON on the form, so the admin can add, remove and relabel fields without code changes.
 * A field: id, name, label, type, required, placeholder, help, options[{value,label}], width (full|half), role, prefill.
 */
class FieldTypes
{
    public const TYPES = [
        'text' => 'Single line text', 'email' => 'Email', 'tel' => 'Phone number', 'number' => 'Number', 'textarea' => 'Paragraph text',
        'select' => 'Dropdown', 'country' => 'Country (with flag)', 'radio' => 'Radio buttons', 'checkboxes' => 'Checkboxes (pick several)', 'checkbox' => 'Single checkbox (e.g. terms)',
        'date' => 'Date', 'hidden' => 'Hidden (filled in automatically)',
    ];

    /** Which entry column a field feeds, so the entries list can show name, email, phone and country. */
    public const ROLES = ['name' => 'Sender name', 'email' => 'Sender email', 'phone' => 'Phone', 'country' => 'Country / nationality'];

    /** What a hidden field is filled with. */
    public const PREFILLS = ['trip_title' => 'Trip name', 'trip_slug' => 'Trip address', 'page_url' => 'Page the form was sent from'];

    /** @return list<string> country names from the built-in list (ISO 3166 with dial codes) */
    public static function countryNames(): array
    {
        static $names;

        return $names ??= array_column(json_decode(file_get_contents(database_path('data/countries.json')), true), 1);
    }

    public static function hasOptions(string $type): bool
    {
        return in_array($type, ['select', 'radio', 'checkboxes'], true);
    }

    public static function slug(string $label): string
    {
        return Str::of($label)->ascii()->lower()->replaceMatches('/[^a-z0-9]+/', '_')->trim('_')->toString() ?: 'field';
    }

    /** @return array<int, mixed> Laravel validation rules for one field */
    public static function rules(array $f): array
    {
        $required = ! empty($f['required']);
        $rules = [$required ? 'required' : 'nullable'];
        $values = collect($f['options'] ?? [])->pluck('value')->map(fn ($v) => (string) $v)->all();

        return array_merge($rules, match ($f['type']) {
            'email' => ['string', 'email:rfc', 'max:190'],
            'tel' => ['string', 'max:25', 'regex:/^[0-9+().\-\s]{6,25}$/'],
            'number' => ['numeric'],
            'textarea' => ['string', 'max:5000'],
            'select', 'radio' => ['string', Rule::in($values)],
            'country' => ['string', Rule::in(self::countryNames())],
            'checkboxes' => ['array'],
            'checkbox' => $required ? ['accepted'] : ['boolean'],
            'date' => empty($f['future_only']) ? ['date'] : ['date', 'after_or_equal:today'],
            'hidden' => ['string', 'max:500'],
            default => ['string', 'max:255'],
        });
    }

    /** Extra rules for array items (several checkboxes). */
    public static function itemRules(array $f): ?array
    {
        return $f['type'] === 'checkboxes' ? [Rule::in(collect($f['options'] ?? [])->pluck('value')->map(fn ($v) => (string) $v)->all())] : null;
    }

    /** The answer as readable text. */
    public static function display(array $f, mixed $value): string
    {
        if (is_array($value)) {
            return implode(', ', array_map('strval', $value));
        }
        if ($f['type'] === 'checkbox') {
            return $value ? 'Yes' : 'No';
        }

        return (string) $value;
    }
}
