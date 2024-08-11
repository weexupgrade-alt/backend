<?php

namespace App\Http\Requests\Admin\CommodityMergePreprocessController;

use App\CommodityPlan;
use App\Http\Requests\Request;

class CancelCommodityPlanRequest extends Request
{
    /**
     * Defining the URL parameters (e.g, `/user/{id}`) allows applying
     * validation rules on them and allows accessing them like request data.
     *
     * @var  array
     */
    protected $urlParameters = [
        'id',
    ];

    public function rules(): array
    {
        return [
            'id' => [
                'required',
                'integer',
                'bail',
                function ($attribute, $value, $fail) {
                    if (
                        !$commodityPlan = CommodityPlan::query()
                            ->where('id', $value)
                            ->first()
                    ) {
                        return $fail($this->attributes()[$attribute] . '不存在');
                    }

                    if (CommodityPlan::STATE_PROCESSED == $commodityPlan->state) {
                        return $fail($this->attributes()[$attribute] . '是「已处理」状态不支持作废');
                    }

                    $this->offsetSet('commodityPlan', $commodityPlan);
                },
            ],
        ];
    }

    public function attributes(): array
    {
        return CommodityPlan::$validationAttributes;
    }
}
