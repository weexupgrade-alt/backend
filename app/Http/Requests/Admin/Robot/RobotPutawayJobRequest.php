<?php

namespace App\Http\Requests\Admin\Robot;

use Illuminate\Foundation\Http\FormRequest;
use App\Models\RobotPutawayJob;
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
                Rule::in(RobotPutawayJob::getStateLists())
            ],
            'source_type' => [
                Rule::in(RobotPutawayJob::getSourceLists())
            ],
            'id' => 'numeric|gt:0',
            'warehouse_id' => 'numeric|gt:0',
            'admin_id' => 'numeric|gt:0',
            'robot_id' => 'numeric|gt:0',
            'tote_id' => 'numeric|gt:0',
            'stocktake_id' => 'numeric|gt:0',
            'robot_sn' => 'alpha_num',
            'tote_sn' => 'alpha_num',
            'sku_or_barcode' => 'alpha_num',
            'job_date' => 'regex:/\d{4}-\d{2}-\d{2} \- \d{4}-\d{2}-\d{2}/',
        ];
    }
}
