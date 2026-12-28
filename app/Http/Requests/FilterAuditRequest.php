<?php

namespace App\Http\Requests;

use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FilterAuditRequest extends FormRequest
{
    /** Un filtro inválido vuelve al listado, también si se llegó escribiendo la URL. */
    protected $redirectRoute = 'audit.index';

    public function authorize(): bool
    {
        return true; // Lo exige la ruta con permission:audit.view.
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'user' => ['nullable', 'integer', 'min:1'],
            'event' => ['nullable', 'string', 'max:50'],
            'subject_type' => ['nullable', 'required_with:subject_id', 'string', Rule::in(array_keys(Relation::morphMap()))],
            'subject_id' => ['nullable', 'integer', 'min:1'],
            'session' => ['nullable', 'uuid'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', Rule::when($this->filled('from'), 'after_or_equal:from')],
        ];
    }
}
