<?php

namespace App\Http\Requests\Temu\OrderTrackingController;

use App\Http\Requests\Temu\Common\CommonRequest;
use Illuminate\Foundation\Http\FormRequest;

class OrderTrackingRequest extends FormRequest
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
            'trackingNo' => 'required|string',
            'cwProviderCode' => 'required|string',
            'cwProviderName' => 'required|string',
            'cwCustomCode' => 'required|string',
            'cwAppKey' => 'nullable|string',
            'cwAccessToken' => 'required|string',
            'platform' => 'required|string'
        ]);
    }

    public function messages(): array
    {
        return array_merge(self::$commonMessage, [
            'trackingNo.required' => 'trackingNo is required',
            'trackingNo.string' => 'trackingNo must be a string',
            'cwProviderCode.required' => 'cwProviderCode is required',
            'cwProviderCode.string' => 'cwProviderCode must be a string',
            'cwProviderName.required' => 'cwProviderName is required',
            'cwProviderName.string' => 'cwProviderName must be a string',
            'cwCustomCode.required' => 'cwCustomCode is required',
            'cwCustomCode.string' => 'cwCustomCode must be a string',
            'cwAppKey.string' => 'cwAppKey must be a string',
            'cwAccessToken.required' => 'cwAccessToken is required',
            'cwAccessToken.string' => 'cwAccessToken must be a string',
            'platform.required' => 'platform is required',
            'platform.string' => 'platform must be a string',
        ]);
    }

    public function attributes(): array
    {
        return array_merge(self::$commonAttributes, [
            'trackingNo' => 'Tracking Number',
            'cwProviderCode' => 'Provider Code',
            'cwProviderName' => 'Provider Name',
            'cwCustomCode' => 'Custom Code',
            'cwAppKey' => 'App Key',
            'cwAccessToken' => 'Access Token',
            'platform' => 'Platform'
        ]);
    }
}
