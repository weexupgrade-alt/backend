<?php

namespace App\Http\Requests\Home\SupportTicketsController;

use App\Http\Requests\Request;

class ShowRequest extends Request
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
