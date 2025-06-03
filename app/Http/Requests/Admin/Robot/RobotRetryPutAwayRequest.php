<?php

namespace App\Http\Requests\Admin\Robot;

use App\Helper;
use Illuminate\Foundation\Http\FormRequest;

class RobotRetryPutAwayRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'job_id' => 'required|numeric',
        ];
    }

    public function messages()
    {
        return [
            'job_id.required' => Helper::trans('robot-retry-put-away.messages.job-id-required'),
            'job_id.numeric' => Helper::trans('robot-retry-put-away.messages.job-id-numeric'),
        ];
    }
}
