<?php

namespace App\Http\Requests\Admin\OutboundOrderDeliveryBoxesController;

use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;

class UploadTrackingRequest extends OutboundOrderBoxRequest
{
    public function rules(): array
    {
        $rules = array_merge(Parent::rules(), [ /** @phpstan-ignore-line */
            'label_image_url' => [
                'string',
               'max:255',
               'nullable',
            ],
            'base_shipping_charge' => [
               'numeric',
               'min:0',
               'nullable',
            ],
            'weight' => [
               'numeric',
               'min:0',
               'nullable',
            ],
            'packing_material_id' => [
               'integer',
               'min:0',
               'nullable',
            ],
        ]);

        $rules = array_merge($rules, GeneralParameterValidationParams::$validateTrackingNo['rule']);
        return $rules;
    }

    public function messages()
    {
        $messages = [];
        $messages = array_merge($messages, GeneralParameterValidationParams::$validateTrackingNo['message']);
        return $messages;
    }
}
