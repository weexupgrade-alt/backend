<?php

namespace App\Http\Requests\Admin\BatchOutboundOrders;

use App\Helper;
use App\OutboundOrderPickingBatch;
use Illuminate\Foundation\Http\FormRequest;

class PrintLabelsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'ids' => [
                'required',
                'array',
                'bail',
                function ($attribute, $value, $fail) {
                    $batches = OutboundOrderPickingBatch::query()->withTrashed()->whereIn('id', $value)->get();
                    if (count($batches) !== count($value)) {
                        return $fail(Helper::trans('batch-outbound-orders.print-labels.batch-not-exist'));
                    }
                }
            ],
        ];
    }
}
