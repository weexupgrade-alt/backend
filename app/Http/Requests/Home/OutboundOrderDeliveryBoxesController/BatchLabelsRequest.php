<?php

namespace App\Http\Requests\Home\OutboundOrderDeliveryBoxesController;

use App\Rules\IntegerArraySnowflakeId;
use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BatchLabelsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'labels'                   => ['required', 'array'],
            'labels.*.tracking'        => ['nullable', 'regex:/^[a-zA-Z0-9]+$/'],
            'labels.*.label_image_url' => ['required', 'string', 'max:255'],
        ];
    }
}
