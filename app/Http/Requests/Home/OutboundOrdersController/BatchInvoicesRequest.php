<?php

namespace App\Http\Requests\Home\OutboundOrdersController;

use Illuminate\Foundation\Http\FormRequest;

class BatchInvoicesRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'invoices' => ['required', 'array'],
            'invoices.*.orderId'        => ['required', 'string'],
            'invoices.*.invoice_url' => ['required', 'string', 'max:255', 'regex:/\.pdf$/i'],
        ];
    }
}
