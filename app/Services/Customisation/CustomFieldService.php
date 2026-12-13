<?php

namespace App\Services\Customisation;

use App\Models\CustomField;
use App\Models\CustomFieldValue;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/** Workspace-defined extra fields (employee records), with validation and storage. */
class CustomFieldService
{
    /** @return Collection<int, CustomField> */
    public function fields(string $entity = 'employee', bool $activeOnly = true): Collection
    {
        return CustomField::query()->where('entity', $entity)->when($activeOnly, fn ($q) => $q->where('is_active', true))->orderBy('sort_order')->orderBy('id')->get();
    }

    /** Validation rules for request keys custom.{key}. */
    public function rules(string $entity = 'employee'): array
    {
        $rules = [];
        foreach ($this->fields($entity) as $f) {
            $base = [$f->is_required && $f->type !== 'checkbox' ? 'required' : 'nullable'];
            $rules['custom.'.$f->key] = array_merge($base, match ($f->type) {
                'number' => ['numeric', 'between:-999999999999,999999999999'],
                'date' => ['date'],
                'select' => [Rule::in($f->options ?? [])],
                'checkbox' => ['boolean'],
                'textarea' => ['string', 'max:5000'],
                default => ['string', 'max:500'],
            });
        }

        return $rules;
    }

    /** @return array<string, string|null> key => value */
    public function values(string $entityType, int $entityId): array
    {
        $fields = $this->fields(explode(':', $entityType)[0], false)->keyBy('id');
        $out = [];
        foreach (CustomFieldValue::query()->where('entity_type', $entityType)->where('entity_id', $entityId)->get() as $v) {
            if ($f = $fields->get($v->custom_field_id)) {
                $out[$f->key] = $v->value;
            }
        }

        return $out;
    }

    /** @param array<string, mixed> $input custom.{key} values (missing checkbox = false) */
    public function save(string $entityType, int $entityId, array $input): void
    {
        foreach ($this->fields(explode(':', $entityType)[0]) as $f) {
            if (! array_key_exists($f->key, $input) && $f->type !== 'checkbox') {
                continue;
            }
            $raw = $input[$f->key] ?? null;
            $value = match ($f->type) {
                'checkbox' => filter_var($raw, FILTER_VALIDATE_BOOLEAN) ? '1' : '0',
                default => $raw === null || $raw === '' ? null : (string) $raw,
            };
            CustomFieldValue::query()->updateOrCreate(['custom_field_id' => $f->id, 'entity_type' => $entityType, 'entity_id' => $entityId], ['value' => $value]);
        }
    }

    public static function display(CustomField $field, ?string $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return match ($field->type) {
            'checkbox' => $value === '1' ? __('common.yes') : __('common.no'),
            'date' => \Illuminate\Support\Carbon::parse($value)->toFormattedDateString(),
            default => $value,
        };
    }
}
