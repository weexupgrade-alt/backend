<?php

namespace App\Http\Requests\Temu\OutboundOrderFeeController;

use App\Http\Requests\Temu\Common\CommonRequest;
use Illuminate\Foundation\Http\FormRequest;

class GetOutboundOrderFeeRequest extends FormRequest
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
            'cwCustomCode' => 'required|string',
            'cwAccessToken' => 'required|string',
            'platform' => 'required|string',
            'batchOrderNo' => 'required|string',
            'trackingNumber' => 'required',
            'cwAppKey' => 'nullable|string'
        ]);
    }

    public function messages(): array
    {
        return array_merge(self::$commonMessage, [
            'cwProviderCode.required' => 'cwProviderCode is required',
            'cwProviderCode.string' => 'cwProviderCode must be a string',
            'cwProviderName.required' => 'cwProviderName is required',
            'cwProviderName.string' => 'cwProviderName must be a string',
            'cwCustomCode.required' => 'cwCustomCode is required',
            'cwCustomCode.string' => 'cwCustomCode must be a string',
            'cwAccessToken.required' => 'cwAccessToken is required',
            'cwAccessToken.string' => 'cwAccessToken must be a string',
            'platform.required' => 'platform is required',
            'platform.string' => 'platform must be a string',
            'batchOrderNo.required' => 'batchOrderNo is required',
            'batchOrderNo.string' => 'batchOrderNo must be a string',
            'trackingNumber.required' => 'trackingNumber is required',
            'cwAppKey.string' => 'cwAppKey must be a string'
        ]);
    }

    public function attributes(): array
    {
        return array_merge(self::$commonAttributes, [
            'cwProviderCode' => 'Provider Code',
            'cwProviderName' => 'Provider Name',
            'cwCustomCode' => 'Custom Code',
            'cwAccessToken' => 'Access Token',
            'platform' => 'Platform',
            'batchOrderNo' => 'Batch Order Number',
            'trackingNumber' => 'Tracking Number',
            'cwAppKey' => 'App Key'
        ]);
    }
}
