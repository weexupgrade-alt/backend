<?php

namespace App\Http\Requests\Home\OutboundOrderDeliveriesController;

use App\OutboundOrder;
use App\Rules\SnowflakeId;
use App\Helper;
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
            'id.required'               => Helper::trans('outbound-order-deliveries.batch-upload-tracking.id-required'),
            'id.integer'                => Helper::trans('outbound-order-deliveries.batch-upload-tracking.id-integer'),
            'id.min'                    => Helper::trans('outbound-order-deliveries.batch-upload-tracking.id-min'),
            'id.snowflake_id'           => Helper::trans('outbound-order-deliveries.batch-upload-tracking.id-snowflake-id'),
            'tracking_numbers.required' => Helper::trans('outbound-order-deliveries.batch-upload-tracking.tracking-numbers-required'),
            'tracking_numbers.string'   => Helper::trans('outbound-order-deliveries.batch-upload-tracking.tracking-numbers-string'),
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'id' => $this->route('id')
        ]);
    }
}
