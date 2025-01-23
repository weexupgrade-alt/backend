<?php

namespace App\Http\Requests\Admin\Robot;

use App\Models\RobotPutawayJob;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RobotPutawayJobRequest extends FormRequest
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
                Rule::in(RobotPutawayJob::getStateLists())
            ],
            'source_type' => [
                'nullable',
                Rule::in(RobotPutawayJob::getSourceLists())
            ],
            'id' => 'numeric|gt:0|nullable',
            'warehouse_id' => 'numeric|gt:0|nullable',
            'admin_id' => 'numeric|gt:0|nullable',
            'robot_id' => 'numeric|gt:0|nullable',
            'tote_id' => 'numeric|gt:0|nullable',
            'stocktake_id' => 'numeric|gt:0|nullable',
            'robot_sn' => 'alpha_dash|nullable',
            'tote_sn' => 'alpha_dash|nullable',
            'sku_or_barcode' => 'alpha_dash|nullable',
            'job_date' => 'nullable|regex:/\d{4}-\d{2}-\d{2} \- \d{4}-\d{2}-\d{2}/',
        ];
    }
}
