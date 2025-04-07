<?php

namespace App\Http\Requests\Admin\HybridPicking\HybridPickingController;

use Illuminate\Foundation\Http\FormRequest;

class HybridPickingOrderJobResultRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            // 顶层数组验证
            '*.EventType' => 'required|string|max:50',
            '*.EventInfo' => 'nullable|string',
            '*.JobId' => 'required|integer',
            '*.JobStatus' => 'required|string',
            '*.JobDate' => 'required|date_format:Y-m-d\TH:i:s',
            '*.JobStation' => 'required|string|max:50',
            '*.ToteId' => 'required|string|max:20',
            '*.JobRobot' => 'nullable|string',
            '*.JobMethod' => 'required|string|max:50',
            '*.RequestId' => 'required|string|max:50',

            // 验证JobTasks下的OrderJobResultTask数组
            '*.JobTasks.OrderJobResultTask' => 'required|array',
            '*.JobTasks.OrderJobResultTask.*' => 'array',

            // 订单任务详细验证
            '*.JobTasks.OrderJobResultTask.*.JobTaskId' => 'required|integer',
            '*.JobTasks.OrderJobResultTask.*.OrderId' => 'required|string|max:50',
            '*.JobTasks.OrderJobResultTask.*.OrderLineId' => 'nullable|string|max:10',
            '*.JobTasks.OrderJobResultTask.*.OrderTaskId' => 'required|string|max:50',
            '*.JobTasks.OrderJobResultTask.*.CustOwner' => 'nullable|string|max:50',
            '*.JobTasks.OrderJobResultTask.*.SiteId' => 'nullable|string|max:10',
            '*.JobTasks.OrderJobResultTask.*.TaskStatus' => 'required|string',
            '*.JobTasks.OrderJobResultTask.*.TaskType' => 'required|string',
            '*.JobTasks.OrderJobResultTask.*.TaskLocation' => 'required|string|max:50',
            '*.JobTasks.OrderJobResultTask.*.TaskQty' => 'required|integer|min:1',
            '*.JobTasks.OrderJobResultTask.*.ExecQty' => 'required|integer|min:0',
            '*.JobTasks.OrderJobResultTask.*.ExecUser' => 'required|string|max:50',
            '*.JobTasks.OrderJobResultTask.*.ExecDate' => 'required|date_format:Y-m-d\TH:i:s',
            '*.JobTasks.OrderJobResultTask.*.ExecRobot' => 'nullable|string',
            '*.JobTasks.OrderJobResultTask.*.ItemNo' => 'required|string|max:50',
            '*.JobTasks.OrderJobResultTask.*.ExceptionCode' => 'nullable|string',
            '*.JobTasks.OrderJobResultTask.*.ExceptionReason' => 'nullable|string',
        ];
    }
}
