<?php

namespace App\Http\Requests\ReturnPlan\ReturnPlanEntriesController;

use Illuminate\Foundation\Http\FormRequest;

class BatchConfirmRequest extends FormRequest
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
