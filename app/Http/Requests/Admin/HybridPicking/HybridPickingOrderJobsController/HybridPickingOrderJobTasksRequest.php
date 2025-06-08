<?php

namespace App\Http\Requests\Admin\HybridPicking\HybridPickingOrderJobsController;

use App\Models\HybridPickingOrderJobTask;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class HybridPickingOrderJobTasksRequest extends FormRequest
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
                'nullable',
                Rule::in(HybridPickingOrderJobTask::getStateLists())
            ],
            'task_type' => [
                'nullable',
                Rule::in(HybridPickingOrderJobTask::getTaskTypes())
            ],
            'job_id' => 'numeric|gt:0|nullable',
            'tote_id' => 'numeric|gt:0|nullable',
            'container_id' => 'numeric|gt:0|nullable',
            'storage_area' => 'in:stack,rack|nullable',
            'item_no' => 'alpha_dash|nullable',
            'item_upc' => 'alpha_dash|nullable',
            'created_at' => 'nullable|regex:/\d{4}-\d{2}-\d{2} \- \d{4}-\d{2}-\d{2}/',
        ];
    }
}
