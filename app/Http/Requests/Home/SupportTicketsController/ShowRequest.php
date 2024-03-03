<?php

namespace App\Http\Requests\Home\SupportTicketsController;

use Illuminate\Foundation\Http\FormRequest;

class ShowRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'support_ticket' => [
                'required',
                'integer'
            ]
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge([
            'support_ticket' => $this->route('support_ticket')
        ]);
    }
}
