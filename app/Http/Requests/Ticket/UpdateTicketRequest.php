<?php

namespace App\Http\Requests\Ticket;

use App\Models\Ticket;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'subject' => ['sometimes', 'string', 'min:3', 'max:255'],
            'description' => ['sometimes', 'string', 'min:5', 'max:5000'],
            'status' => ['sometimes', 'string', Rule::in(Ticket::STATUSES)],
            'priority' => ['sometimes', 'string', Rule::in(Ticket::PRIORITIES)],
            'rating' => ['sometimes', 'nullable', 'integer', 'between:1,5'],
        ];
    }
}
