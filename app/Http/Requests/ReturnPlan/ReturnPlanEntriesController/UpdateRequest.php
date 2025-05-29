<?php

namespace App\Http\Requests\ReturnPlan\ReturnPlanEntriesController;

use App\Rules\SnowflakeId;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'id' => [
                'bail',
                'required',
                'integer',
                'min:1',
                new SnowflakeId('id'),
            ],
            'data'                        => ['required', 'array'],
            'data.hasCantSoldBarcodes'    => Rule::in(GeneralParameterValidationParams::$validateBoolean),
            'data.is_truck'               => Rule::in(GeneralParameterValidationParams::$validateBoolean),
            'data.is_check_repair'        => Rule::in(GeneralParameterValidationParams::$validateBoolean),
            'data.type'                   => ['required', 'string'],
            'data.boxes'                  => ['required', 'array', 'min:1'],
            'data.boxes.*.box_id'         => ['required', 'integer', 'min:1'],
            'data.boxes.*.items'          => ['required', 'array', 'min:1'],
            'data.boxes.*.items.*.id'     => ['required', 'integer', 'min:1'],
            'data.boxes.*.items.*.count'  => ['required', 'integer', 'min:1'],
            'data.boxes.*.trackingNumber' =>
                array_merge(
                    ['required'],
                    explode(
                        '|',
                        GeneralParameterValidationParams::validateTrackingNumber()['rule']['tracking_number']
                    )
                ),
            'cant_sold_barcodes'          => ['nullable', 'string', 'max:255'],
            'boxes_count'                 => ['nullable', 'integer', 'min:1'],
            'remark'                      => ['nullable', 'string', 'max:255'],
            'sender'                      => ['nullable', 'string', 'max:255'],
            'address'                     => ['nullable', 'string', 'max:255'],
            'zipCode'                     => ['nullable', 'string', 'regex:/^\d{5,6}(-\d{4})?$/'],
            'contact'                     => ['nullable', 'string', 'max:255'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'id' => $this->route('return_plan_entry'),
        ]);
    }
}
