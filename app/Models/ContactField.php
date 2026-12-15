<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** One field on a form (Contact > Forms). Added, changed, hidden and reordered in the dashboard. */
class ContactField extends Model
{
    public const TYPES = [
        'text' => 'Short text',
        'email' => 'Email address',
        'phone' => 'Phone number',
        'textarea' => 'Long text',
        'select' => 'Dropdown',
        'checkbox' => 'Tick box',
    ];

    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return ['options' => 'array', 'required' => 'boolean', 'half' => 'boolean', 'active' => 'boolean'];
    }

    protected static function booted(): void
    {
        // The key is the input's name. It's made once and never changes, so renaming the
        // label doesn't break anything.
        static::creating(function (self $field) {
            $base = Str::limit(Str::slug($field->label, '_'), 50, '') ?: 'field';
            $key = $base;
            $siblings = fn () => static::where('contact_form_id', $field->contact_form_id);
            for ($i = 2; $siblings()->where('key', $key)->exists(); $i++) {
                $key = "{$base}_{$i}";
            }
            $field->key = $key;
            $field->position ??= (int) $siblings()->max('position') + 1;
        });
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(ContactForm::class, 'contact_form_id');
    }

    public function scopeShown(Builder $query): void
    {
        $query->where('active', true)->orderBy('position')->orderBy('id');
    }

    /** @return list<string> validation rules for this field's input */
    public function rules(): array
    {
        if ($this->type === 'checkbox') {
            return $this->required ? ['accepted'] : ['nullable', 'boolean'];
        }

        return [
            $this->required ? 'required' : 'nullable',
            ...match ($this->type) {
                'email' => ['email', 'max:255'],
                'phone' => ['string', 'max:40', 'regex:/^[0-9 +()\-]{6,}$/'],
                'textarea' => ['string', 'max:5000'],
                'select' => [Rule::in($this->options ?? [])],
                default => ['string', 'max:200'],
            },
        ];
    }

    /** How an answer reads in the email and the dashboard. */
    public function display(mixed $value): string
    {
        if ($this->type === 'checkbox') {
            return $value ? 'Yes' : 'No';
        }

        return trim((string) $value);
    }
}
