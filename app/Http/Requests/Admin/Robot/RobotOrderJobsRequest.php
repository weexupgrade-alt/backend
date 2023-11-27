<?php

namespace App\Http\Requests\Admin\Robot;

use Illuminate\Foundation\Http\FormRequest;
use App\Models\RobotOrderJob;
use Illuminate\Validation\Rule;

class RobotOrderJobsRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'state' => [
                Rule::in(RobotOrderJob::getStateLists())
            ],
            'job_method' => [
                Rule::in(RobotOrderJob::getJobMethods())
            ],
            'warehouse_id' => 'numeric|gt:0',
            'admin_id' => 'numeric|gt:0',
            'robot_id' => 'numeric|gt:0',
            'tote_id' => 'numeric|gt:0',
            'batch_id' => 'numeric|gt:0',
            'orderId' => 'string',
            'sku' => 'string',
            'barcode' => 'string',
            'job_date' => 'regex:/\d{4}-\d{2}-\d{2} \- \d{4}-\d{2}-\d{2}/',
        ];
    }
}
