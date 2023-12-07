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
            'jobable_id'    => 'numeric|gt:0',
            'jobable_type'  => [
                Rule::in([
                    'orderJob',
                    'putawayJob',
                ]),
                function ($attribute, $value, $fail) {
                    $this->offsetSet('jobable_type', 'orderJob' == $value ? RobotOrderJob::class : RobotPutawayJob::class);
                }
            ],
            'event_name'    => 'string',
            'event_info'    => 'string',
            'is_exception'      => 'boolean',
            'exception_code'    => 'string',
            'exception_reason'  => 'string',
            'event_result'    => 'string',
            'request_id'    => 'string',
            'originator'    => [
                Rule::in([
                    'ZIPTO',
                    'LOCUS',
                ])
            ],
            'meta'          => 'string',
            'created_at'    => 'regex:/\d{4}-\d{2}-\d{2} \- \d{4}-\d{2}-\d{2}/',
        ];
    }

    public function attributes(): array
    {
        return RobotEventLog::$validationAttributes;
    }
}
