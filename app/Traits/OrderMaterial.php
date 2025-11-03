<?php

namespace App\Traits;

use App\Helper;
use App\OutboundOrder;
use App\PackingMaterial;

/**
 * 小包订单 和 第三方直连/上传 订单， 其包材规则一样，这个 Trait 里放置公用方法
 */
trait OrderMaterial
{
    /**
     * 判断提交的包材类型，是否有效
     */
    public static function isValidPackageTypes($type)
    {
        return in_array($type, [
            OutboundOrder::PACKAGE_TYPE_CUSTOM,
            OutboundOrder::PACKAGE_TYPE_PLASTIC,
            OutboundOrder::PACKAGE_TYPE_BUBBLE,
            OutboundOrder::PACKAGE_TYPE_BOX,
            OutboundOrder::PACKAGE_TYPE_NULL,
        ]);
    }

    /**
     * 判断管理员出库时，是否选择了客户要求的包材
     * 校验规则：https://github.com/zipto/backend-app/issues/1928#issue-1998284953
     */
    public function isCorrectPackage(PackingMaterial $material)
    {
        // 客户未指定包材，那么可以任意选择
        if ($this->package_type == null) {
            return true;
        }
        // 此判断为了兼容未完成的订单，因为历史数据订单的 package_type 都为 package，先暂时当做任意选择，避免程序报错
        // 如业务方有处理意见，再进行处理
        if ($this->package_type == 'package') {
            return true;
        }

        if ($this->package_type == OutboundOrder::PACKAGE_TYPE_CUSTOM) {
            // 仓库自选，可以任意选择
            return true;
        }
        //‘添加塑料袋（仓库自选）’ - 必须为’PAK_MD‘
        if ($this->package_type == OutboundOrder::PACKAGE_TYPE_PLASTIC) {
            // 因为加元的包材条码是有 _CAD后缀的，所以条码可能为： PAK_MD 或 PAK_MD_CAD ； 所以用 str_starts_with() 函数判断
            // 后面的 PKG_PAD 和 BOX 判断同理
            return str_starts_with($material->barcode, 'PAK_MD');
        }
        //‘添加气泡袋（仓库自选）‘ - 必须为'PAK_PAD'
        if ($this->package_type == OutboundOrder::PACKAGE_TYPE_BUBBLE) {
            return str_starts_with($material->barcode, 'PAK_PAD');
        }
        //‘添加纸箱（仓库自选）’ - 必须为'BOX_*'(四种中的一种）
        if ($this->package_type == OutboundOrder::PACKAGE_TYPE_BOX) {
            return str_starts_with($material->barcode, 'BOX_');
        }
        return false;
    }

    /**
     * 判断用户选择的包材，是否和订单币种匹配
     * 规则：USD 只能选择 USD 包材， CAD 只能选择 CAD 包材
     */
    public function isMaterialMatchCurrency($material)
    {
        /** @psalm-suppress UndefinedThisPropertyFetch */
        $warehouse = $this->warehouse;
        if (!$warehouse) {
            return true;
        }
        $currency = $warehouse->currency;
        return $currency == $material->currency;
    }

    /*
     * 获得 package_type 字段的中文解释
     * 以便错误提示能更友好
     */
    public function getPackageTypeName()
    {
        switch ($this->package_type) {
            case OutboundOrder::PACKAGE_TYPE_BOX:
                return Helper::trans('order-material.get-package-type-name.box');
            case OutboundOrder::PACKAGE_TYPE_BUBBLE:
                return Helper::trans('order-material.get-package-type-name.bubble');
            case OutboundOrder::PACKAGE_TYPE_PLASTIC:
                return Helper::trans('order-material.get-package-type-name.plastic');
            case OutboundOrder::PACKAGE_TYPE_CUSTOM:
                return Helper::trans('order-material.get-package-type-name.custom');
        }
        return '-';
    }
}
