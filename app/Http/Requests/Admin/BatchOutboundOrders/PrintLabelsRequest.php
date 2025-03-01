<?php

namespace App\Http\Requests\Admin\BatchOutboundOrders;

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
                    if (!count($value)) {
                        return $fail('请选择分拣批次');
                    }

                    $batches = OutboundOrderPickingBatch::query()->withTrashed()->whereIn('id', $value)->get();
                    if (count($batches) !== count($value)) {
                        return $fail('分拣批次不存在');
                    }

                    $type = null;
                    foreach ($batches as $key => $batch) {
                        if ($type === null) {
                            $type = $batch->batchable_type;
                        } elseif ($type != $batch->batchable_type) {
                            return $fail('平台自提 和 代发，不能同时打印');
                        }
                    }

                    $this->offsetSet('type', $type);
                }
            ],
        ];
    }
}
