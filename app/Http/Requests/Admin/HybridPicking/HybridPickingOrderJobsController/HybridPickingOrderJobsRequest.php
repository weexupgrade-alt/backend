<?php

namespace App\Http\Requests\Admin\HybridPicking\HybridPickingOrderJobsController;

use App\Models\HybridPickingOrderJob;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class HybridPickingOrderJobsRequest extends FormRequest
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
            'state' => [
                'nullable',
                Rule::in(HybridPickingOrderJob::getStateLists())
            ],
            'job_method' => [
                'nullable',
                Rule::in(HybridPickingOrderJob::getJobMethods())
            ],
            'withTrashed' => 'boolean',
            'filterFailed' => 'boolean',
            'isBulk' => 'boolean',
            'warehouse_id' => 'numeric|gt:0|nullable',
            'admin_id' => 'numeric|gt:0|nullable',
            'robot_id' => 'numeric|gt:0|nullable',
            'tote_id' => 'numeric|gt:0|nullable',
            'batch_id' => 'numeric|gt:0|nullable',
            'orderId' => 'string|nullable',
            'sku' => 'string|nullable',
            'barcode' => 'string|nullable',
            'job_date' => 'nullable|regex:/\d{4}-\d{2}-\d{2} \- \d{4}-\d{2}-\d{2}/',
        ];
    }
}
