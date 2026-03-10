<?php

namespace App\Http\Requests\Admin\HelperController;

use App\Http\Requests\Request;

class FormatTrackingRequest extends Request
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
