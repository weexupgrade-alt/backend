<?php

namespace App\Http\Requests\Admin\Robot;

use App\Models\RobotEventLog;
use Illuminate\Foundation\Http\FormRequest;
use App\Models\RobotOrderJob;
use App\Models\RobotPutawayJob;
use Illuminate\Validation\Rule;

class RobotEventLogsRequest extends FormRequest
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
            'jobable_type'  => [
                'nullable',
                Rule::in([
                    'orderJob',
                    'putawayJob',
                ]),
                function ($attribute, $value, $fail) {
                    $this->offsetSet('jobable_type', 'orderJob' == $value ? RobotOrderJob::class : RobotPutawayJob::class);
                }
            ],
            'event_name'    => 'string|nullable',
            'event_info'    => 'string|nullable',
            'is_exception'      => 'boolean|nullable',
            'exception_code'    => 'string|nullable',
            'exception_reason'  => 'string|nullable',
            'event_result'    => 'string|nullable',
            'request_id'    => 'string||nullable',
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
        return RobotEventLog::$validationAttributes;
    }
}
