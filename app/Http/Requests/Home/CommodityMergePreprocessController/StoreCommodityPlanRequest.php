<?php

namespace App\Http\Requests\Home\CommodityMergePreprocessController;

use App\Commodity;
use App\CommodityPlan;
use App\Services\CommodityMerge\BaseData;
use App\Services\DataType\Scopes\DataTypeScope;
use App\Warehouse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Validation\Rule;

class StoreCommodityPlanRequest extends FormRequest
{
    use ValidatesRequests;

    public function rules(): array
    {
        return [
            'planType' => [
                'required',
                'string',
                'bail',
                Rule::in(CommodityPlan::$planTypesMap),
            ],
            'fromCommodityIds' => [
                'required',
                'array',
                'bail',
                function ($attribute, $value, $fail) {
                    $fromCommodities = Commodity::query()
                        ->withoutGlobalScope(DataTypeScope::class)
                        ->whereIn('id', $value)
                        ->get();
                    if (0 == $fromCommodities->count()) {
                        return $fail($this->attributes()[$attribute] . '不存在');
                    }

                    // 只能包含一个 SKU
                    if ($fromCommodities->groupBy('SKU')->count() > 1) {
                        return $fail($this->attributes()[$attribute] . ' - 只能包含一个 SKU');
                    }

                    if ($fromCommodities->where('data_type', 'commodity')->count() > 1) {
                        return $fail($this->attributes()[$attribute] . ' - 创建计划时只能提交 1 个小包产品');
                    }

                    $warehouses = Warehouse::getActiveWarehouses();
                    foreach ($fromCommodities as $commodity) {
                        if (\auth()->id() != $commodity->user_id) {
                            return $fail($this->attributes()[$attribute] . ' - ' . $commodity->SKU . ' - 不属于当前客户');
                        }

                        // 是否创建过处理计划
                        if (
                            CommodityPlan::query()
                                ->where('from_commodity_id', $commodity->id)
                                ->exists()
                        ) {
                            return $fail($this->attributes()[$attribute] . ' - ' . $commodity->SKU . ' 已创建过处理计划，请勿重复提交。 ');
                        }

                        // 如果是 delete 类型，判断商品是否有库存
                        if (CommodityPlan::PLAN_TYPE_DELETE == $this->planType) {
                            foreach ($warehouses as $warehouse) {
                                $totalMountedCount = $commodity->warehouseMountedCount($warehouse->id);
                                if ($totalMountedCount > 0) {
                                    return $fail($this->attributes()[$attribute] . ' - ' . $commodity->SKU . ' - 仓库 ' . $warehouse->code . ' - 库存数为：' . $totalMountedCount . ' - 不支持删除');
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
                    }

                    $this->offsetSet('fromCommodities', $fromCommodities);
                },
            ],
            'toCommodity'  => [
                'required_unless:planType,delete',
                'array',
                'bail',
                function ($attribute, $value, $fail) {
                    $rules = Commodity::$rules;
                    $rules['SKU'][] = Rule::unique('v2_commodities')
                        ->whereNull('deleted_at')
                        ->whereNotIn('id', $this->fromCommodityIds);
                    $rules['SKU'][] = Rule::unique('unique_commodities')->whereNull('deleted_at');
                    $rules['barCode'][] = Rule::unique('unique_commodities')->whereNull('deleted_at');
                    $rules['barCode'][] = Rule::unique('v2_commodities')
                        ->whereNull('deleted_at')
                        ->whereNotIn('id', $this->fromCommodityIds);
                    $this->getValidationFactory()
                        ->make($value, $rules)
                        ->validate();

                    $value['user_id'] = \auth()->id();
                    $this->offsetSet('toCommodity', $value);
                },
            ]
        ];
    }

    public function attributes(): array
    {
        return CommodityPlan::$validationAttributes;
    }
}
