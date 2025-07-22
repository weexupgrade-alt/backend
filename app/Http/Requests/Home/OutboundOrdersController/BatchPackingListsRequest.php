<?php

namespace App\Http\Requests\Home\OutboundOrdersController;

use Illuminate\Foundation\Http\FormRequest;

class BatchPackingListsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'PackingLists' => ['required', 'array'],
            'PackingLists.*.orderId'        => ['required', 'string'],
            'PackingLists.*.packing_list_url' => ['required', 'string', 'max:255', 'regex:/\.pdf$/i'],
        ];
    }
}
