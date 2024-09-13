<?php

namespace App\Http\Requests\Temu\ShippingChannelsController;

use App\Http\Requests\Temu\Common\CommonRequest;
use Illuminate\Foundation\Http\FormRequest;

class WarehouseShippingChannelListRequest extends FormRequest
{
    use CommonRequest;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules(): array
    {
        return array_merge(self::$commonRules, [
            'cwAccessToken' => 'required|string',
            'cwCustomCode' => 'required|string',
            'cwProviderCode' => 'required|string',
            'cwProviderName' => 'required|string',
            'cwWarehouseCode' => 'required|string',
            'platform' => 'required|string'
        ]);
    }

    public function messages(): array
    {
        return array_merge(self::$commonMessage, [
            'cwAccessToken.required' => 'cwAccessToken is required',
            'cwAccessToken.string' => 'cwAccessToken must be a string',
            'cwCustomCode.required' => 'cwCustomCode is required',
            'cwCustomCode.string' => 'cwCustomCode must be a string',
            'cwProviderCode.required' => 'cwProviderCode is required',
            'cwProviderCode.string' => 'cwProviderCode must be a string',
            'cwProviderName.required' => 'cwProviderName is required',
            'cwProviderName.string' => 'cwProviderName must be a string',
            'cwWarehouseCode.required' => 'cwWarehouseCode is required',
            'cwWarehouseCode.string' => 'cwWarehouseCode must be a string',
            'platform.required' => 'platform is required'
        ]);
    }

    public function attributes(): array
    {
        return array_merge(self::$commonAttributes, [
            'cwAccessToken' => 'Access Token',
            'cwCustomCode' => 'Custom Code',
            'cwProviderCode' => 'Provider Code',
            'cwProviderName' => 'Provider Name',
            'cwWarehouseCode' => 'Warehouse Code',
            'platform' => 'Platform'
        ]);
    }
}
