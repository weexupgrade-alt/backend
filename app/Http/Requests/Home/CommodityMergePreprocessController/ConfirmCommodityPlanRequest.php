<?php

namespace App\Http\Requests\Home\CommodityMergePreprocessController;

use App\CommodityPlan;
use App\Http\Requests\Request;
use App\Services\CommodityMerge\BaseData;
use App\Warehouse;

class ConfirmCommodityPlanRequest extends Request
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
                            ->where('user_id', \auth()->id())
                            ->where('id', $value)
                            ->first()
                    ) {
                        return $fail($this->attributes()[$attribute] . '不存在');
                    }

                    if (CommodityPlan::STATE_DRAFT != $commodityPlan->state) {
                        return $fail($this->attributes()[$attribute] . '不是「草稿」状态不支持确认');
                    }

                    // 如果是 delete 类型，判断商品是否有库存
                    if (CommodityPlan::PLAN_TYPE_DELETE == $commodityPlan->plan_type) {
                        $warehouses = Warehouse::getActiveWarehouses();
                        $commodity = $commodityPlan->fromCommodity;
                        foreach ($warehouses as $warehouse) {
                            $totalMountedCount = $commodity->warehouseMountedCount($warehouse->id);
                            if ($totalMountedCount > 0) {
                                return $fail($this->attributes()[$attribute] . ' - SKU:' . $commodity->SKU . ' - 仓库 ' . $warehouse->code . ' - 库存数为：' . $totalMountedCount . ' - 不支持删除');
                            }
                        }

                        // 判断是否有未完成的业务
                        $modelList = BaseData::getModelList();

                        // 同步查询
                        $results = BaseData::queryData($modelList, $commodity->id);
                        // 清除查询为空的数据
                        foreach ($results as $modelName => $result) {
                            if (count($result) == 0) {
                                unset($results[$modelName]);
                            }
                        }

                        if (!empty($results)) {
                            return $fail($this->attributes()[$attribute] . ' - ' . $commodity->SKU . ' - 存在未完成的业务 - 不支持删除');
                        }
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
