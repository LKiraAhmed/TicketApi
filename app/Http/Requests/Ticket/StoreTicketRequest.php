<?php

namespace App\Http\Requests\Ticket;

use App\Models\Ticket;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'integer', 'min:1'],
            'subject' => ['required', 'string', 'min:3', 'max:255'],
            'description' => ['required', 'string', 'min:5', 'max:5000'],
            'instruction' => ['nullable', 'string', 'max:1000'],
            'priority' => ['sometimes', 'string', Rule::in(Ticket::PRIORITIES)],
            'time' => ['nullable', 'date'],
        ];
    }
}
