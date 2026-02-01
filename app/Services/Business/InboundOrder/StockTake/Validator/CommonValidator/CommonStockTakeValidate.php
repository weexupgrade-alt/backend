<?php

namespace App\Services\Business\InboundOrder\StockTake\Validator\CommonValidator;

use App\Helper;
use App\InboundOrder;
use App\InboundOrderStocktake;
use App\Rules\SnowflakeId;
use Illuminate\Validation\Rule;

class CommonStockTakeValidate
{
    // 关于清点产品的验证规则
    public static $weightAndLengthRule = [
        'numeric',
        'gt:0',
        'max:999999',
    ];

    /**
     * 验证来源相关
     * @return array[]
     */
    public static function sourceValidate(): array
    {
        return [
            'rule' => [
                // 清点来源类型，根据 InboundOrderStocktake::getSourceList() 里面的内容选择对应的来源
                'source_type' => [
                    'required',
                    'string',
                    Rule::in(InboundOrderStocktake::getSourceList())
                ],
                // 来源id， 如果是头程的话，填写头程订单id， 退件相对于的就是退件单id，退仓同理
                'source_id' => [
                    'required',
                    'integer',
                ],
            ],
            'message' => [
                'source_type.required' => Helper::trans('admin-warehouse-entries.stocktake-source-type-required'),
                'source_type.in' => Helper::trans('robot-putaway-jobs.warehouse-entry-stocktake.invalid-source-type'),
                'source_id.required' => Helper::trans('admin-warehouse-entries.stocktake-source-id-required'),
            ],
        ];
    }

    /**
     * 验证货柜相关
     * @return array
     */
    public static function containerValidate(): array
    {
        return [
            'rule' => [
                // 货箱规格，20GP，40GP，40HQ，45HQ， 没有则不填
                'container_standard' => [
                    'string',
                ],
                // 是否有当场卸柜费
                'has_live_unloading_charge' => [
                    'bool',
                ],
                // 整柜装载类型，分为：落地柜/地板散装，打板柜/托盘整装
                'loadType' => [
                    'nullable',
                    'string',
                    Rule::in([
                        InboundOrder::LOAD_TYPE_FLOOR,
                        InboundOrder::LOAD_TYPE_PALLET
                    ]),
                ],
            ],
            'message' => [
                'loadType.in' => Helper::trans('warehouses-storage.stock-take.load-type-invalid'),
            ],
        ];
    }

    /**
     * 验证清点上架的产品相关
     * @return array[]
     */
    public static function commodityValidate(): array
    {
        return [
            'rule' => [
                // 清点产品相关, 非转运头程是按照商品清点的， 转运头程是按照箱子来清点的。
                'commodities' => [
                    'required',
                    'array',
                ],
                // 商品id
                'commodities.*.id' => [
                    'required',
                    'integer',
                    'bail',
                    new SnowflakeId('commodityId')
                ],
                // 清点的产品数量
                'commodities.*.count' => [
                    'integer',
                    'min:0',
                    'max:100000'
                ],
                // 清点不合格数量
                'commodities.*.unqualified_count' => [
                    'integer',
                    'min:0',
                ],
                'commodities.*.weight' => self::$weightAndLengthRule,
                'commodities.*.length' => self::$weightAndLengthRule,
                'commodities.*.width' => self::$weightAndLengthRule,
                'commodities.*.height' => self::$weightAndLengthRule,
            ],
            'message' => [
                'commodities.*.id.required' => Helper::trans('warehouses-storage.stock-take.commodity-id-required'),
                'commodities.*.id.integer' => Helper::trans('warehouses-storage.stock-take.commodity-id-integer'),
                'commodities.*.count.required' => Helper::trans('warehouses-storage.stock-take.commodity-count-required'),
                'commodities.*.count.integer' => Helper::trans('warehouses-storage.stock-take.commodity-count-numeric'),
                'commodities.*.unqualified_count.integer' => Helper::trans('warehouses-storage.stock-take.unqualified-count-numeric'),
                'commodities.*.unqualified_count.min' => Helper::trans('warehouses-storage.stock-take.unqualified-count-min'),
                'commodities.*.count.min' => Helper::trans('warehouses-storage.stock-take.commodity-count-min'),
                'commodities.*.count.max' => Helper::trans('warehouses-storage.stock-take.commodity-count-max'),
                'commodities.*.weight.gt' => Helper::trans('warehouses-storage.stock-take.weight-gt'),
                'commodities.*.length.gt' => Helper::trans('warehouses-storage.stock-take.length-gt'),
                'commodities.*.width.gt' => Helper::trans('warehouses-storage.stock-take.width-gt'),
                'commodities.*.height.gt' => Helper::trans('warehouses-storage.stock-take.height-gt'),
                'commodities.*.weight.max' => Helper::trans('warehouses-storage.stock-take.weight-max'),
                'commodities.*.length.max' => Helper::trans('warehouses-storage.stock-take.length-max'),
                'commodities.*.width.max' => Helper::trans('warehouses-storage.stock-take.width-max'),
                'commodities.*.height.max' => Helper::trans('warehouses-storage.stock-take.height-max'),
                'commodities.required' => Helper::trans('warehouses-storage.stock-take.commodities-required'),
                'commodities.array' => Helper::trans('warehouses-storage.stock-take.commodities-array'),
            ],
        ];
    }
}
