<?php

namespace App\Services\ShippingNewChannels;

use App\Exceptions\LogicException;
use App\ShippingNewChannel;
use App\ShippingOrderInterface;

class ZipToHdLtlChannel extends ShippingNewChannel
{
    protected $attributes;
    protected string $name = 'ZIPTO HD LTL';
    protected string $chinese_name = '至美通住宅地址卡车';
    protected string $english_name = 'ZIPTO HD LTL';
    protected string $api = 'void';
    protected string $price_table = 'zipto_ltl';
    protected string $zone_table = 'zipto_ltl_zone';

    public function applyConfig(array $attributes): void
    {
        // 自定义特殊配置
        $attributes['province_extra_price'] = $this->getProvinceExtraPriceValue();
        $attributes['busy_season_price'] = $this->getBusySeasonPrice();
        $attributes['residential_extra_time'] = $this->getResidentialExtraTime();
        $attributes['residential_extra_price'] = '0';
        $attributes['busy_season_time_slot'] = $this->getBusySeasonTimeSlot();
        $attributes['use_price_unit'] = $this->isUsePriceUnit();
        $attributes['lowest_price'] = $this->getLowestPrice();
        $attributes['charge_packing'] = $this->getChargePacking();
        $attributes['charge_service'] = $this->getChargeService();
        $attributes['remote_extra_price_type'] = $this->getRemoteExtraPriceType();
        // 将配置应用到渠道
        $this->attributes = $attributes;
    }

    /**
     * @return array
     * 旺季时间段
     */
    public function getBusySeasonTimeSlot(): array
    {
        return [
            'start_at' => date('Y') . '-01-01',
            'end_at'   => date('Y') . '-12-31', // 截止日期是计算到了当天最后一毫秒
        ];
    }

    /**
     * @return array
     * 旺季附加费的配置
     */
    public function getBusySeasonPrice(): array
    {
        return [
            'large'       => 0,  //超大旺季附加费
            'long_weight' => 0, //超长超重旺季附加费
        ];
    }

    /**
     * @return array
     * 旺季住宅地址收费时间段
     */
    public function getResidentialExtraTime(): array
    {
        return [
            'start_at' => '2022-10-31',
            'end_at'   => '2023-01-15', // 截止日期是计算到了当天最后一毫秒
        ];
    }

    /**
     * 是否可以手动修改订单
     * 默认 否，子类可根据具体渠道需求重写
     * @return bool
     */
    public function canEditOrderManually(): bool
    {
        return true;
    }

    /**
     * 是否可以和其他渠道一起分拣
     * 默认 可以，子类可根据具体渠道需求重写
     * @return bool
     */
    public function canSortWithOhterChannel(): bool
    {
        return false;
    }

    /**
     * 是否单独计算燃油附加费
     * 默认 否，子类可根据具体渠道需求重写
     * @return bool
     */
    public function calcFuelSurchargeSeparate(): bool
    {
        return true;
    }

    /**
     * 偏远地区附加费类型
     * remote_extra_price_type
     */
    public function getRemoteExtraPriceType(): string
    {
        return 'by_weight';
    }

    /**
     * @return bool
     * 是否价格表每个区间的价格都是单价，需要乘以克数
     * use_price_unit
     */
    public function isUsePriceUnit(): bool
    {
        return true;
    }

    /**
     * 获取保底最低价 - 价格表每个区间计算出的价格小于最低价，则使用最低价
     * lowest_price
     */
    public function getLowestPrice(): array
    {
        return [
            'z1' => 123.07,
            'z2' => 128.09,
            'z3' => 131.86,
            'z4' => 135.63,
            'z5' => 138.14,
            'z6' => 139.40
        ];
    }

    /**
     * @return int
     * 包材费固定 $15
     * charge_packing
     */
    public function getChargePacking(): int
    {
        return 15;
    }

    /**
     * TODO 2024年修报价，此处服务费改到附加费中
     * 服务费
     * charge_service
     */
    public function getChargeService(): array
    {
        return [
            'postal_code'  => [
                // 纽约城区政府附加费
                '10000-10499' => 75,
                // 纽约城区政府附加费
                '11000-11999' => 75,
            ],
            'longest_side' => [ // 单位厘米
                '(243-304'   => 100, // 最长边大于243cm，小于等于304cm，多收服务费 $100
                '(304-487'   => 150,
                '(487-609'   => 200,
                '(609-99999' => 350,
            ],
        ]; // 服务费
    }

    /**
     * @return array
     * 获取偏远附加费
     * remote_extra_price
     */
    public function getRemoteExtraPriceValue(): array
    {
        return [
            'zonea' => [
                'per_kg' => 0.38, //每kg附加费
                'min_price' => 50, //最小附加费金额
            ],
            'zoneb' => [
                'per_kg' => 0.55,
                'min_price' => 75,
            ],
        ];
    }

    /**
     * @return array
     * //特定发件或收件省/州附加运费
     * province_extra_price
     */
    public function getProvinceExtraPriceValue(): array
    {
        return [ //特定发件或收件省/州附加运费
                 'shipTo' => [
                     'CA' => 18,
                 ],
                 'shipFrom' => [
                     'CA' => 18,
                 ]
        ];
    }
}
