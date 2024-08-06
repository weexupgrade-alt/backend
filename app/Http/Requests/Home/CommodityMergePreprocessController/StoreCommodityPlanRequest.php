<?php

namespace App\Http\Requests\Home\CommodityMergePreprocessController;

use App\Commodity;
use App\CommodityPlan;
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

                    $warehouses = Warehouse::getActiveWarehouses();
                    foreach ($fromCommodities as $commodity) {
                        if (\auth()->id() != $commodity->user_id) {
                            return $fail($this->attributes()[$attribute] . ' - ' . $commodity->SKU . ' - 不属于当前客户');
                        }

                        // 如果是 delete 类型，判断商品是否有库存
                        if (CommodityPlan::PLAN_TYPE_DELETE == $this->planType) {
                            foreach ($warehouses as $warehouse) {
                                $totalMountedCount = $commodity->warehouseMountedCount($warehouse->id);
                                if ($totalMountedCount > 0) {
                                    return $fail($this->attributes()[$attribute] . ' - ' . $commodity->SKU . ' - 仓库 ' . $warehouse->code . ' - 库存数为：' . $totalMountedCount . ' - 不支持删除');
                                }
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
