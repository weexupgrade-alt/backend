<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Business;

use App\Helper;
use App\Models\SfExpress\SfCommodity;
use App\Models\SfExpress\SfUser;
use App\Services\Business\ThirdpartyLogicServices\Repository\Abstract\InternalService;
use App\Services\Business\ThirdpartyLogicServices\Repository\Business\CommodityService;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Abstract\SfService;
use LogicException;

class SfCommodityService extends SfService
{
    /**
     * @desc 保存顺丰抽象层商品数据
     *
     * @param  array  $sfCommodity
     * @param  int    $userId
     *
     * @return SfCommodity
     */
    public function storeSfCommodity(array $sfCommodity, int $userId): SfCommodity
    {
        $preData = Helper::arrayKeyToSnake($sfCommodity);
        $rules = self::getValidateRules($this->getRules());
        $validatedData = validator($preData, $rules)->validate();
        $companyCode = $validatedData['company_code'];

        // 查询这个公司编码是否存在
        $sfUser = SfUser::where('company_code', $companyCode)->first();
        if (!$sfUser) {
            throw new LogicException('Cannot find the corresponding SF user information');
        }

        // 构建系统内商品数据
        $commodityData = [
            'user_id'            => $userId,
            'barCode'            => $this->getBarcode($validatedData),
            'SKU'                => $this->getSku($validatedData),
            'declareEnglishName' => $validatedData['english_name'] ?? null,
            'declareChineseName' => $validatedData['item_name'] ?? null,
            'category_id'        => $this->getCategoryId($validatedData),
            'declareValue'       => $this->getDeclareValue($validatedData),
            'length'             => $this->getLength($validatedData),
            'width'              => $this->getWidth($validatedData),
            'height'             => $this->getHeight($validatedData),
            'weight'             => $this->getWeight($validatedData),
            'state'              => $this->getState($validatedData),
            // 'description'        => $validatedData['description'] ?? null,
            // 'provenance'         => $validatedData['ori_country'] ?? null
            'hasBattery'         => $this->getHasBattery($validatedData),
        ];

        // 保存系统内商品数据
        $service = InternalService::getService('commodity');
        /** @var CommodityService $service */
        $commodity = $service->store($commodityData);

        // 关联顺丰用户ID和商品ID
        $validatedData['sf_user_id'] = $sfUser->id;
        $validatedData['commodity_id'] = $commodity->id;

        // 保存顺丰商品数据创建或者更新
        // TODO: 这里的唯一性待定 transaction_id 是否要拿上来 ？
        return SfCommodity::updateOrCreate(
            [
                'company_code' => $companyCode,
                'sku_no'       => $validatedData['sku_no'],
            ],
            $validatedData
        );
    }

    /**
     * @desc 获取验证规则
     *
     * @return array
     */
    public function getRules(): array
    {
        return [
            'transaction_id'             => 'required|string|max:255',
            'company_code'               => 'required|string|max:255',
            'sku_no'                     => 'required|string|max:255',
            'item_name'                  => 'required|string|max:512',
            'description'                => 'nullable|string|max:255',
            'standard_description'       => 'nullable|string|max:255',
            'qc'                         => 'nullable|string|max:2048',
            'length'                     => 'nullable|numeric',
            'width'                      => 'nullable|numeric',
            'height'                     => 'nullable|numeric',
            'weight'                     => 'nullable|numeric',
            'weight_um'                  => 'nullable|string|max:255',
            'quantity_um'                => 'nullable|string|max:255',
            'quality_proportion'         => 'nullable|string|max:255',
            'is_present'                 => 'required|string|max:255',
            'is_virtual_product'         => 'required|string|max:255',
            'transport_property'         => 'nullable|string|max:255',
            'is_fragile'                 => 'required|string|max:255',
            'item_class'                 => 'nullable|string|max:255',
            'item_style'                 => 'nullable|string|max:255',
            'item_color'                 => 'nullable|string|max:255',
            'item_size'                  => 'nullable|string|max:255',
            'english_name'               => 'nullable|string|max:255',
            'freight_class'              => 'nullable|string|max:255',
            'battery_type'               => 'nullable|string|max:255',
            'ean'                        => 'nullable|string|max:255',
            'upc'                        => 'nullable|string|max:255',
            'gtin'                       => 'nullable|string|max:255',
            'storage_temperature'        => 'nullable|string|max:255',
            'transport_temperature'      => 'nullable|string|max:255',
            'expiration_date_days'       => 'nullable|numeric',
            'shelf_life'                 => 'nullable|numeric',
            'qtymin'                     => 'nullable|numeric',
            'lot_template'               => 'nullable|string|max:255',
            'serial_num_track_inbound'   => 'required|string|max:255',
            'serial_num_track_outbound'  => 'required|string|max:255',
            'serial_num_track_inventory' => 'required|string|max:255',
            'bom_action'                 => 'required|string|max:255',
            'item_classify1'             => 'nullable|string|max:255',
            'item_classify2'             => 'nullable|string|max:255',
            'item_classify3'             => 'nullable|string|max:255',
            'user_def1'                  => 'nullable|string|max:512',
            'user_def2'                  => 'nullable|string|max:512',
            'user_def3'                  => 'nullable|string|max:512',
            'user_def4'                  => 'nullable|string|max:512',
            'user_def5'                  => 'nullable|string|max:512',
            'user_def6'                  => 'nullable|string|max:512',
            'user_def7'                  => 'nullable|string|max:512',
            'user_def8'                  => 'nullable|string|max:512',
            'user_def9'                  => 'nullable|string|max:512',
            'user_def10'                 => 'nullable|string|max:512',
            'user_def11'                 => 'nullable|string|max:512',
            'user_def12'                 => 'nullable|string|max:512',
            'user_def13'                 => 'nullable|string|max:512',
            'user_def14'                 => 'nullable|string|max:512',
            'user_def15'                 => 'nullable|string|max:512',
            'user_def16'                 => 'nullable|string|max:512',
            'user_def17'                 => 'nullable|string|max:512',
            'user_def18'                 => 'nullable|string|max:512',
            'user_def19'                 => 'nullable|string|max:512',
            'user_def20'                 => 'nullable|string|max:512',
            'user_def21'                 => 'nullable|string|max:512',
            'user_def22'                 => 'nullable|string|max:512',
            'barcode1'                   => 'nullable|string|max:255',
            'barcode2'                   => 'nullable|string|max:255',
            'barcode3'                   => 'nullable|string|max:255',
            'barcode4'                   => 'nullable|string|max:255',
            'barcode5'                   => 'nullable|string|max:255',
            'item_category1'             => 'nullable|string|max:255',
            'item_category2'             => 'nullable|string|max:255',
            'item_category3'             => 'nullable|string|max:255',
            'item_category4'             => 'nullable|string|max:255',
            'item_category5'             => 'nullable|string|max:255',
            'item_category6'             => 'nullable|string|max:255',
            'item_category7'             => 'nullable|string|max:255',
            'item_category8'             => 'nullable|string|max:255',
            'item_category9'             => 'nullable|string|max:255',
            'item_category10'            => 'nullable|string|max:255',
            'ori_country'                => 'nullable|string|max:512',
            'default_vendor_id'          => 'nullable|string|max:512',
            'inv_uom'                    => 'nullable|string|max:512',
            'storage_temp_type'          => 'nullable|string|max:512',
            'is_import'                  => 'nullable|string|max:255',
            'storage_layers_per_pallet'  => 'nullable|integer',
            'storage_cases_per_layer'    => 'nullable|integer',
            'storage_cases_per_pallet'   => 'nullable|integer',
            'shelf_life_ind'             => 'nullable|string|max:255',
            'shelf_life_type'            => 'nullable|string|max:255',
            'shelf_life_buf_days'        => 'nullable|string|max:255',
            'near_validity_days'         => 'nullable|string|max:255',
            'in_life_days'               => 'nullable|string|max:255',
            'out_life_days'              => 'nullable|string|max:255',
            'shelf_life_month'           => 'nullable|string|max:255',
            'remark'                     => 'nullable|string|max:512',
            'approval_number'            => 'nullable|string|max:255',
            'manufacturer'               => 'nullable|string|max:255',
            'is_high_value'              => 'nullable|string|max:255',
            'seller_no'                  => 'nullable|string|max:255',
            'reg_gross_weight'           => 'nullable|numeric',
            'reg_sku_length'             => 'nullable|numeric',
            'reg_sku_width'              => 'nullable|numeric',
            'reg_sku_high'               => 'nullable|numeric',
            'include_package'            => 'nullable|integer',
            'with_battery'               => 'nullable|integer',
            'assembly_use_code'          => 'nullable|string|max:255',
            'technical_size'             => 'nullable|string|max:255',
            'sku_file_list'              => 'nullable|string|max:512',
            'active_flag'                => 'nullable|integer',
            'length_picture_list'        => 'nullable|string|max:512',
            'price'                      => 'nullable|numeric',
            'containers'                 => 'nullable'
        ];
    }

    /**
     * @desc 获取条形码
     *
     * @param  array  $param
     *
     * @return string|null
     */
    private function getBarcode(array $param): ?string
    {
        // TODO: 取值待定 或者直接 为空 感觉设置为空更好
        return null;
        // return $param['barcode1'] ?? null;
    }

    /**
     * @desc 获取SKU
     *
     * @param  array  $validatedData
     *
     * @return string
     */
    private function getSku(array $validatedData): string
    {
        return 'sf_' . $validatedData['company_code'] . '_' . $validatedData['sku_no'];
    }

    /**
     * @desc 获取类别ID
     *
     * @param  array  $param
     *
     * @return int|null
     */
    private function getCategoryId(array $param): ?int
    {
        // TODO: 根据顺丰的类别映射到系统内类别
        return 28;
        // $param['item_classify1'] ?? null;
    }

    /**
     * @desc 获取申报价值
     *
     * @param  array  $param
     *
     * @return float|null
     */
    private function getDeclareValue(array $param): ?float
    {
        // TODO: 取值待定 目前文档中没有这个字段
        return $param['price'] ?? null;
    }

    /**
     * @desc 获取长度
     *
     * @param  array  $param
     *
     * @return float|null
     */
    private function getLength(array $param): ?float
    {
        // TODO: 取值待定&单位待定
        // 进行单位转换，统一为cm
        return $param['length'] ?? null;
    }

    /**
     * @desc 获取宽度
     *
     * @param  array  $param
     *
     * @return float|null
     */
    private function getWidth(array $param): ?float
    {
        // TODO: 取值待定&单位待定
        // 进行单位转换，统一为cm
        return $param['width'] ?? null;
    }

    /**
     * @desc 获取高度
     *
     * @param  array  $param
     *
     * @return float|null
     */
    private function getHeight(array $param): ?float
    {
        // TODO: 取值待定&单位待定
        // 进行单位转换，统一为cm
        return $param['height'] ?? null;
    }

    /**
     * @desc 获取重量
     *
     * @param  array  $param
     *
     * @return float|null
     */
    private function getWeight(array $param): ?float
    {
        // TODO: 取值待定&单位待定
        // 进行单位转换，统一为g
        $weight = $param['weight'] ?? null;
        $weightUm = $param['weight_um'] ?? null;
        if ($weight && $weightUm) {
            return match (strtolower($weightUm)) {
                'kg' => $weight * 1000,
                default => $weight,
            };
        }
        return null;
    }

    /**
     * @desc 获取状态
     *
     * @param  array  $param
     *
     * @return string
     */
    private function getState(array $param): string
    {
        return 'enabled';
        // TODO: 取值待定 & 状态待定
        // $isActive = $param['active_flag'] ?? null;
        // return $isActive === 1 ? 'enabled' : 'disabled';
    }

    /**
     * @desc 获取是否含电池
     *
     * @param  array  $param
     *
     * @return bool
     */
    private function getHasBattery(array $param): bool
    {
        // TODO: 取值待定 & 非必传？
        $withBattery = $param['with_battery'] ?? null;
        return $withBattery === 1;
    }
}
