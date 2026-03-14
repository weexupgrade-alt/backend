<?php

namespace App\Http\Requests\Admin\HybridPicking\HybridPickingOrderJobsController;

use App\Models\HybridPickingOrderJob;
use App\Models\HybridPickingOrderJobTask;
use App\Rules\SnowflakeId;
use App\Http\Requests\Request;
use Illuminate\Validation\Rule;

class HybridPickingCompleteTaskRequest extends Request
{
    public function rules()
    {
        return [
            'id' => [
                'required',
                'integer',
                'bail',
                new SnowflakeId('id')
            ],
            'tasks' => [
                'required',
                'array'
            ],
            'tasks.*.id' => [
                'required',
                'integer',
                'bail',
                new SnowflakeId('id')
            ],
            'task.*.exec_qty' => [
                'required',
                'integer',
                'min:0'
            ],
            'task.*.execption_code' => [
                'required',
                Rule::in([
                    HybridPickingOrderJobTask::EXCEPTION_CODE_SHORT,
                    HybridPickingOrderJobTask::EXCEPTION_CODE_TOTEFULL,
                    HybridPickingOrderJobTask::EXCEPTION_CODE_DAMAGED,
                ])
            ],
        ];
    }
}
