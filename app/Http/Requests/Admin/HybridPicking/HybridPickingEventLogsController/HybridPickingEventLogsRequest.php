<?php

namespace App\Http\Requests\Admin\HybridPicking\HybridPickingEventLogsController;

use App\Models\HybridPickingOrderJob;
use App\Models\HybridPickingOrderJobEventLog;
use App\Http\Requests\Request;
use Illuminate\Validation\Rule;

class HybridPickingEventLogsRequest extends Request
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'id' => 'numeric|gt:0|nullable',
            'jobable_id'    => 'numeric|gt:0|nullable',
            'warehouse_id'  => 'numeric|gt:0|nullable',
            'jobable_type'  => [
                'nullable',
                Rule::in([
                    'hybridPickingOrderJob',
                ]),
                function ($attribute, $value, $fail) {
                    // 目前只有一个类型，保留机器人的这种写法，方便后续扩展其他类型
                    $this->offsetSet('jobable_type', 'hybridPickingOrderJob' == $value ? HybridPickingOrderJob::class : HybridPickingOrderJob::class);
                }
            ],
            'event_name'    => 'string|nullable',
            'event_info'    => 'string|nullable',
            'is_exception'      => 'boolean|nullable',
            'exception_code'    => 'string|nullable',
            'exception_reason'  => 'string|nullable',
            'event_result'    => 'string|nullable',
            'request_id'    => 'string||nullable',
            'request_source' => 'string|nullable',
            'originator'    => [
                'nullable',
                Rule::in([
                    'ZIPTO',
                    'LOCUS',
                ])
            ],
            'meta'          => 'string|nullable',
            'created_at'    => 'regex:/\d{4}-\d{2}-\d{2} \- \d{4}-\d{2}-\d{2}/',
        ];
    }

    public function attributes(): array
    {
        return HybridPickingOrderJobEventLog::$validationAttributes;
    }
}
