<?php

namespace App\Http\Requests\Admin\CommodityMergePreprocessController;

use App\Http\Requests\Request;

class BatchConfirmCommodityPlanRequest extends Request
{
    public function rules(): array
    {
        return [
            'ids' => [
                'required',
                'string',
                'bail',
                function ($attribute, $value, $fail) {
                    // @phpstan-ignore-next-line
                    if (count(explode(',', $value)) < 1) {
                        return $fail('请勾选需要批量确认的合并计划');
                    }
                },
            ],
        ];
    }

    public function messages()
    {
        return [
            'ids.required' => '请勾选需要批量确认的合并计划'
        ];
    }
}
