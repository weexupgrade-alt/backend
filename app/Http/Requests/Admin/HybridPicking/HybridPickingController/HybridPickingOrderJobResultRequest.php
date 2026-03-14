<?php

namespace App\Http\Requests\Admin\HybridPicking\HybridPickingController;

use App\Http\Requests\Request;

class HybridPickingOrderJobResultRequest extends Request
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'order_jobs'                            => 'required|array',
            'order_jobs.*.id'                        => 'required|integer',
            'order_jobs.*.tasks'                     => 'required|array',
            'order_jobs.*.tasks.*'                   => 'required|array',
            'order_jobs.*.tasks.*.id'                => 'required|integer',
            'order_jobs.*.tasks.*.exec_qty'          => 'required|integer|min:0',
            'order_jobs.*.tasks.*.exec_user'         => 'nullable|string|max:50',
            'order_jobs.*.tasks.*.exception_code'    => 'nullable|string',
            'order_jobs.*.tasks.*.exception_reason'  => 'nullable|string',
        ];
    }

    public function attributes()
    {
        // @codingStandardsIgnoreStart
        return [
            'order_jobs'                            => '拣货作业列表',
            'order_jobs.*.id'                        => '拣货作业id',
            'order_jobs.*.tasks'                     => '拣货作业子任务列表',
            'order_jobs.*.tasks.*.id'                => '拣货作业子任务id',
            'order_jobs.*.tasks.*.exec_qty'          => '拣货作业子任务执行数量',
            'order_jobs.*.tasks.*.exec_user'         => '拣货作业子任务执行人',
            'order_jobs.*.tasks.*.exception_code'    => '拣货作业子任务异常码',
            'order_jobs.*.tasks.*.exception_reason'  => '拣货作业子任务异常原因',
        ];
        // @codingStandardsIgnoreEnd
    }
}
