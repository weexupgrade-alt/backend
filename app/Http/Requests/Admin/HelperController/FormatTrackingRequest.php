<?php

namespace App\Http\Requests\Admin\HelperController;

use Illuminate\Foundation\Http\FormRequest;

class FormatTrackingRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'trackingNo' => [
                'string',
                'required',
            ],
        ];
    }
}
