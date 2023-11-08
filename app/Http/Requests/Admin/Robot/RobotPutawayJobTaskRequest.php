<?php

namespace App\Http\Requests\Admin\Robot;

use Illuminate\Foundation\Http\FormRequest;
use App\Models\RobotPutawayJobTask;
use Illuminate\Validation\Rule;

class RobotPutawayJobTaskRequest extends FormRequest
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
                Rule::in(RobotPutawayJobTask::getStateLists())
            ],
            'task_type' => [
                Rule::in(RobotPutawayJobTask::getTaskTypes())
            ],
            'job_id' => 'numeric|gt:0',
            'tote_id' => 'numeric|gt:0',
            'container_id' => 'numeric|gt:0',
            'storage_area' => 'in:stack,rack',
            'item_no' => 'alpha_num',
            'item_upc' => 'alpha_num',
            'created_at' => 'regex:/\d{4}-\d{2}-\d{2} \- \d{4}-\d{2}-\d{2}/',
        ];
    }
}
