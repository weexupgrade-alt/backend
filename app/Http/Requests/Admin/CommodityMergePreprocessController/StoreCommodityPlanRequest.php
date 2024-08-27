<?php

namespace App\Http\Requests\Admin\CommodityMergePreprocessController;

use App\Commodity;
use App\CommodityPlan;
use App\Services\CommodityMerge\BaseData;
use App\Services\DataType\Scopes\DataTypeScope;
use App\Services\Notify\Feishu;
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
            'userId' => [
                'required',
                'integer',
                'bail',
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

                    // 合并类型判断是否提交了该用户该 SKU 的所有待处理产品
                    if (CommodityPlan::PLAN_TYPE_MERGE == $this->planType) {
                        $skuAllCommodities = Commodity::query()
                            ->withoutGlobalScope(DataTypeScope::class)
                            ->where('user_id', $this->userId)
                            ->where("SKU", $fromCommodities->first()->SKU)
                            ->whereNull('unique_commodity_id')
                            ->whereDoesntHave('commodityPlan')
                            ->get();

                        foreach ($skuAllCommodities as $skuCommodity) {
                            if (!in_array($skuCommodity->id, $value)) {
                                return $fail($this->attributes()[$attribute] . ' - 必须包含 ' . $this->userId . ' SKU 为 ' . $fromCommodities->first()->SKU . ' 的所有待处理产品');
                            }
                        }
                    }

                    $warehouses = Warehouse::getActiveWarehouses();
                    foreach ($fromCommodities as $commodity) {
                        if ($this->userId != $commodity->user_id) {
                            return $fail($this->attributes()[$attribute] . ' - ' . $commodity->SKU . ' - 不属于客户 - ' . $this->userId);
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
                    // 过滤掉来源商品
                    $rules['SKU'][] = Rule::unique('v2_commodities')
                        ->whereNull('deleted_at')
                        ->whereNotIn('id', $this->fromCommodityIds);
                    $rules['SKU'][] = Rule::unique('unique_commodities')->whereNull('deleted_at');
                    $rules['barCode'][] = Rule::unique('unique_commodities')->whereNull('deleted_at');
                    $rules['barCode'][] = Rule::unique('v2_commodities')
                        ->whereNull('deleted_at')
                        ->whereNotIn('id', $this->fromCommodityIds);
                    $rules['state'] = Rule::in(['disabled', 'enabled']);
                    $this->getValidationFactory()
                        ->make($value, $rules)
                        ->validate();

                    $key = array_keys($value);
                    $validateKeys = [
//                        'id',
//                        'data_type',
                        'SKU',
                        'declareEnglishName',
                        'declareChineseName',
                        //'description',
                        'declareValue',
                        'weight',
                        'length',
                        'width',
                        'height',
                        //'platformSKU',
//                        'platformSKUs',
//                        'hsCode',
//                        'provenance',
                        'hasBattery',
                        'state',
//                        'image',
//                        'url',
                        'category_id',
//                        'sorting_count',
//                        'deprecated_storage_count',
//                        'user_id',
//                        'lower_than',
//                        'return_scan',
//                        'shopify_id',
//                        'merged_at',
//                        'merged_commodity_id',
//                        'created_at',
//                        'updated_at',
//                        'deleted_at',
//                        'need_measure',
                    ];
                    foreach ($validateKeys as $validateKey) {
                        if (!in_array($validateKey, $key)) {
                            $sendMsg = '【' . $this->attributes()[$attribute] . ' - ' . $value['SKU'] . ' - 目标产品属性缺失，无法创建处理计划，请联系管理人员' . '】' . PHP_EOL;
                            $sendMsg .= '**传递字段列表：' . json_encode($key, JSON_PRETTY_PRINT) . PHP_EOL;
                            $sendMsg .= '**错误信息：' . $validateKey . '，字段未传递' . PHP_EOL;
                            $sendMsg .= json_encode($value, JSON_PRETTY_PRINT);
                            Feishu::sendNotifyText($sendMsg, Feishu::LEVEL_ERROR);

                            return $fail($this->attributes()[$attribute] . ' - ' . $value['SKU'] . ' - 目标产品属性缺失，无法创建处理计划，请联系管理人员');
                        }
                    }

                    $value['user_id'] = $this->userId;

                    // 去掉 image 字段中的 oss url
                    if (!empty($value['image'])) {
                        $value['image'] = str_replace(config('filesystems.disks.oss.domains'), '', $value['image']);
                    }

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
