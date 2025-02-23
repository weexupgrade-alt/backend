<?php

namespace App\Http\Requests\Home\OutboundOrderDeliveriesController;

use App\OutboundOrder;
use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class BatchUploadTrackingRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'id'               => [
                'required',
                'bail',
                'integer',
                'min:1',
                new SnowflakeId('id'),
            ],
            'tracking_numbers' => [
                'required',
                'string',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'id.required'               => 'id 不能为空',
            'id.integer'                => 'id 必须是整数',
            'id.min'                    => 'id 最小值为 1',
            'id.snowflake_id'           => 'id 不是有效的雪花算法 id',
            'tracking_numbers.required' => 'Trackings 不可留空',
            'tracking_numbers.string'   => 'Trackings 必须是字符串',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'id' => $this->route('id')
        ]);
    }
}
