<?php

namespace App\Http\Requests\ReturnPlan\ReturnPlanEntriesController;

use App\Http\Requests\Request;

class BatchConfirmRequest extends Request
{
    public function rules(): array
    {
        return [
            'ids' => 'required|array', // 确保 ids 是数组
            'ids.*' => [
                'required',
                'integer',
                'min:1'
            ],
        ];
    }
}
