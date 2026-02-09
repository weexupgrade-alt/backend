<?php

namespace App\Http\Requests\Admin\WarehouseAddressController;

use App\Helper;
use App\Rules\SnowflakeId;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Warehouse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRequest extends FormRequest
{
    public function rules()
    {
        return [
            'id' => [
                'required',
                'integer',
                'min:1',
                'bail',
                new SnowflakeId('id'),
            ],
            'phone' => 'required',
            'postal_code' => 'required',
            'state' => 'required',
            'city' => 'required',
            'street1' => 'required',
            'contact_name' => 'required',
            'code' => 'required',
            'active' => [
                'required',
                Rule::in(GeneralParameterValidationParams::$validateBoolean),
            ],
            'gmt_offset' => 'required',
            'currency' => [
                'nullable',
                Rule::in(Warehouse::getCurrencyList()),
            ],
            'feature_config' => 'nullable|array',
            'feature_config.inbound_create' => 'boolean',
            'feature_config.outbound_create' => 'array',
            'feature_config.outbound_create.outbound_order' => 'boolean',
            'feature_config.outbound_create.customer_label' => 'boolean',
            'feature_config.outbound_create.bill_to_third' => 'boolean',
            'feature_config.outbound_create.transfer' => 'boolean',
            'feature_config.return_create' => 'boolean',
            'feature_config.return_warehouse_create' => 'boolean',
        ];
    }

    public function messages()
    {
        return [
            'state.required' => Helper::trans('warehouse-address.update.state-required')
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge([
            'id' => $this->route('warehouse_address'),
        ]);
    }
}
