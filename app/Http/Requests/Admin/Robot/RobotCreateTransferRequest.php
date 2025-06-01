<?php

namespace App\Http\Requests\Admin\Robot;

use App\Helper;
use Illuminate\Foundation\Http\FormRequest;

class RobotCreateTransferRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'storage_id' => 'required|numeric'
        ];
    }

    public function messages()
    {
        return [
            'storage_id.required' => Helper::trans('robot-create-transfer.messages.storage-id-required'),
            'storage_id.numeric' => Helper::trans('robot-create-transfer.messages.storage-id-numeric'),
        ];
    }
}
