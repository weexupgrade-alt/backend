<?php

namespace App\Http\Requests\Temu\InventoryController;

use App\Http\Requests\Temu\Common\CommonRequest;
use Illuminate\Foundation\Http\FormRequest;

class InventoryChangeListRequest extends FormRequest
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
            'cwProviderCode' => 'required|string',
            'cwProviderName' => 'required|string',
            'cwSkuCode' => 'required|string',
            'cwCustomCode' => 'required|string',
            'cwAppKey' => 'nullable|string',
            'cwAccessToken' => 'required|string',
            'platform' => 'required|string',
            'cwWarehouseCode' => 'required|string',
            'startTime' => 'required|integer',
            'endTime' => 'required|integer',
            'pageNo' => 'required|integer',
            'pageSize' => 'required|integer',
        ]);
    }

    public function messages(): array
    {
        return array_merge(self::$commonMessage, [
            'cwProviderCode.required' => 'cwProviderCode is required',
            'cwProviderCode.string' => 'cwProviderCode must be a string',
            'cwProviderName.required' => 'cwProviderName is required',
            'cwProviderName.string' => 'cwProviderName must be a string',
            'cwSkuCode.required' => 'cwSkuCode is required',
            'cwSkuCode.string' => 'cwSkuCode must be a string',
            'cwCustomCode.required' => 'cwCustomCode is required',
            'cwCustomCode.string' => 'cwCustomCode must be a string',
            'cwAppKey.string' => 'cwAppKey must be a string',
            'cwAccessToken.required' => 'cwAccessToken is required',
            'cwAccessToken.string' => 'cwAccessToken must be a string',
            'platform.required' => 'platform is required',
            'platform.string' => 'platform must be a string',
            'cwWarehouseCode.required' => 'cwWarehouseCode is required',
            'cwWarehouseCode.string' => 'cwWarehouseCode must be a string',
            'startTime.required' => 'startTime is required',
            'startTime.integer' => 'startTime must be a integer',
            'endTime.required' => 'endTime is required',
            'endTime.integer' => 'endTime must be a integer',
            'pageNo.required' => 'pageNo is required',
            'pageNo.integer' => 'pageNo must be a integer',
            'pageSize.required' => 'pageSize is required',
            'pageSize.integer' => 'pageSize must be a integer'
        ]);
    }

    public function attributes(): array
    {
        return array_merge(self::$commonAttributes, [
            'cwProviderCode' => 'Provider Code',
            'cwProviderName' => 'Provider Name',
            'cwSkuCode' => 'Sku Code',
            'cwCustomCode' => 'Custom Code',
            'cwAppKey' => 'App Key',
            'cwAccessToken' => 'Access Token',
            'platform' => 'Platform',
            'cwWarehouseCode' => 'Warehouse Code',
            'startTime' => 'Start Time',
            'endTime' => 'End Time',
            'pageNo' => 'Page No',
            'pageSize' => 'Page Size'
        ]);
    }
}
