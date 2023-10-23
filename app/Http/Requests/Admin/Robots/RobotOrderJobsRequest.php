<?php

namespace App\Http\Requests\Admin\Robots;

use Illuminate\Foundation\Http\FormRequest;
use App\Models\RobotOrderJobs;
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
                Rule::in(RobotOrderJobs::getStateLists())
            ],
            'job_method' => [
                Rule::in(RobotOrderJobs::getJobMethods())
            ],
            'warehouse_id' => 'numeric|gt:0',
            'admin_id' => 'numeric|gt:0',
            'robot_id' => 'numeric|gt:0',
            'tote_id' => 'numeric|gt:0',
            'job_date' => 'regex:/\d{4}-\d{2}-\d{2} \- \d{4}-\d{2}-\d{2}/',
        ];
    }
}
