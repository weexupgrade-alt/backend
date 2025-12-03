<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Business;

use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Api\SfExpress\SfExpressController;
use App\Models\SfExpress\SfCommodity;
use App\Models\SfExpress\SfUser;
use App\Services\Business\ThirdpartyLogicServices\Repository\Abstract\InternalService;
use App\Services\Business\ThirdpartyLogicServices\Repository\Business\CommodityService;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Abstract\SfService;
use Illuminate\Validation\ValidationException;

class SfCommodityService extends SfService
{
    /**
     * @desc 保存顺丰抽象层商品数据
     *
     * @param  array  $sfCommodity
     * @param  int    $userId
     *
     * @return SfCommodity
     * @throws LogicException
     */
    public function storeSfCommodity(array $sfCommodity, int $userId): SfCommodity
    {
        $preData = Helper::arrayKeyToSnake($sfCommodity);
        $rules = self::getValidateRules($this->getRules());
        try {
            $validatedData = validator($preData, $rules, $this->getMessages())->validate();
        } catch (ValidationException $e) {
            /** @psalm-suppress InvalidArgument */
            throw new LogicException($e->validator->errors()->first(), SfExpressController::ERROR_VALIDATION_FAILED['code']);
        }
        $companyCode = $validatedData['company_code'];

        // 查询这个公司编码是否存在
        $sfUser = SfUser::where('company_code', $companyCode)->first();
        if (!$sfUser) {
            /** @psalm-suppress InvalidArgument */
            throw new LogicException(SfExpressController::ERROR_SF_USER_NOT_FOUND['message'], SfExpressController::ERROR_SF_USER_NOT_FOUND['code']);
        }

        // 构建系统内商品数据
        $commodityData = $this->buildCommodityData($userId, $validatedData);

        // 保存系统内商品数据
        $service = InternalService::getService('commodity');
        /** @var CommodityService $service */
        $commodity = $service->store($commodityData);

        // 关联顺丰用户ID和商品ID
        $validatedData['sf_user_id'] = $sfUser->id;
        $validatedData['commodity_id'] = $commodity->id;
        $validatedData['user_id'] = $userId;

        // 这里特殊处理一下 decimal 类型的字段 顺丰这边有时候传过来的是空串
        $validatedData = $this->handleDecimalField($validatedData);

        // 保存顺丰商品数据创建或者更新
        // TODO: 这里除非顺丰不更新sku_no 否则更新sku_no 相当于创建了新商品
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
     * @desc 获取验证错误消息
     *
     * @return array
     */
    public function getMessages(): array
    {
        return [
            'transaction_id.required'             => 'TransactionId is required.',
            'transaction_id.string'               => 'TransactionId must be a string.',
            'transaction_id.max'                  => 'TransactionId cannot exceed 255 characters.',
            'company_code.required'               => 'CompanyCode is required.',
            'company_code.string'                 => 'CompanyCode must be a string.',
            'company_code.max'                    => 'CompanyCode cannot exceed 255 characters.',
            'sku_no.required'                     => 'SkuNo is required.',
            'sku_no.string'                       => 'SkuNo must be a string.',
            'sku_no.max'                          => 'SkuNo cannot exceed 255 characters.',
            'item_name.required'                  => 'ItemName is required.',
            'item_name.string'                    => 'ItemName must be a string.',
            'item_name.max'                       => 'ItemName cannot exceed 512 characters.',
            'is_present.required'                 => 'IsPresent is required.',
            'is_present.string'                   => 'IsPresent must be a string.',
            'is_present.max'                      => 'IsPresent cannot exceed 255 characters.',
            'is_virtual_product.required'         => 'IsVirtualProduct is required.',
            'is_virtual_product.string'           => 'IsVirtualProduct must be a string.',
            'is_virtual_product.max'              => 'IsVirtualProduct cannot exceed 255 characters.',
            'is_fragile.required'                 => 'IsFragile is required.',
            'is_fragile.string'                   => 'IsFragile must be a string.',
            'is_fragile.max'                      => 'IsFragile cannot exceed 255 characters.',
            'serial_num_track_inbound.required'   => 'SerialNumTrackInbound is required.',
            'serial_num_track_inbound.string'     => 'SerialNumTrackInbound must be a string.',
            'serial_num_track_inbound.max'        => 'SerialNumTrackInbound cannot exceed 255 characters.',
            'serial_num_track_outbound.required'  => 'SerialNumTrackOutbound is required.',
            'serial_num_track_outbound.string'    => 'SerialNumTrackOutbound must be a string.',
            'serial_num_track_outbound.max'       => 'SerialNumTrackOutbound cannot exceed 255 characters.',
            'serial_num_track_inventory.required' => 'SerialNumTrackInventory is required.',
            'serial_num_track_inventory.string'   => 'SerialNumTrackInventory must be a string.',
            'serial_num_track_inventory.max'      => 'SerialNumTrackInventory cannot exceed 255 characters.',
            'bom_action.required'                 => 'BomAction is required.',
            'bom_action.string'                   => 'BomAction must be a string.',
            'bom_action.max'                      => 'BomAction cannot exceed 255 characters.',
            'description.string'                  => 'Description must be a string.',
            'description.max'                     => 'Description cannot exceed 255 characters.',
            'standard_description.string'         => 'StandardDescription must be a string.',
            'standard_description.max'            => 'StandardDescription cannot exceed 255 characters.',
            'qc.string'                           => 'Qc must be a string.',
            'qc.max'                              => 'Qc cannot exceed 2048 characters.',
            'length.numeric'                      => 'Length must be a number.',
            'width.numeric'                       => 'Width must be a number.',
            'height.numeric'                      => 'Height must be a number.',
            'weight.numeric'                      => 'Weight must be a number.',
            'weight_um.string'                    => 'WeightUm must be a string.',
            'weight_um.max'                       => 'WeightUm cannot exceed 255 characters.',
            'quantity_um.string'                  => 'QuantityUm must be a string.',
            'quantity_um.max'                     => 'QuantityUm cannot exceed 255 characters.',
            'quality_proportion.string'           => 'QualityProportion must be a string.',
            'quality_proportion.max'              => 'QualityProportion cannot exceed 255 characters.',
            'transport_property.string'           => 'TransportProperty must be a string.',
            'transport_property.max'              => 'TransportProperty cannot exceed 255 characters.',
            'item_class.string'                   => 'ItemClass must be a string.',
            'item_class.max'                      => 'ItemClass cannot exceed 255 characters.',
            'item_style.string'                   => 'ItemStyle must be a string.',
            'item_style.max'                      => 'ItemStyle cannot exceed 255 characters.',
            'item_color.string'                   => 'ItemColor must be a string.',
            'item_color.max'                      => 'ItemColor cannot exceed 255 characters.',
            'item_size.string'                    => 'ItemSize must be a string.',
            'item_size.max'                       => 'ItemSize cannot exceed 255 characters.',
            'english_name.string'                 => 'EnglishName must be a string.',
            'english_name.max'                    => 'EnglishName cannot exceed 255 characters.',
            'freight_class.string'                => 'FreightClass must be a string.',
            'freight_class.max'                   => 'FreightClass cannot exceed 255 characters.',
            'battery_type.string'                 => 'BatteryType must be a string.',
            'battery_type.max'                    => 'BatteryType cannot exceed 255 characters.',
            'ean.string'                          => 'Ean must be a string.',
            'ean.max'                             => 'Ean cannot exceed 255 characters.',
            'upc.string'                          => 'Upc must be a string.',
            'upc.max'                             => 'Upc cannot exceed 255 characters.',
            'gtin.string'                         => 'Gtin must be a string.',
            'gtin.max'                            => 'Gtin cannot exceed 255 characters.',
            'storage_temperature.string'          => 'StorageTemperature must be a string.',
            'storage_temperature.max'             => 'StorageTemperature cannot exceed 255 characters.',
            'transport_temperature.string'        => 'TransportTemperature must be a string.',
            'transport_temperature.max'           => 'TransportTemperature cannot exceed 255 characters.',
            'expiration_date_days.numeric'        => 'ExpirationDateDays must be a number.',
            'shelf_life.numeric'                  => 'ShelfLife must be a number.',
            'qtymin.numeric'                      => 'Qtymin must be a number.',
            'lot_template.string'                 => 'LotTemplate must be a string.',
            'lot_template.max'                    => 'LotTemplate cannot exceed 255 characters.',
            'item_classify1.string'               => 'ItemClassify1 must be a string.',
            'item_classify1.max'                  => 'ItemClassify1 cannot exceed 255 characters.',
            'item_classify2.string'               => 'ItemClassify2 must be a string.',
            'item_classify2.max'                  => 'ItemClassify2 cannot exceed 255 characters.',
            'item_classify3.string'               => 'ItemClassify3 must be a string.',
            'item_classify3.max'                  => 'ItemClassify3 cannot exceed 255 characters.',
            'user_def1.string'                    => 'UserDef1 must be a string.',
            'user_def1.max'                       => 'UserDef1 cannot exceed 512 characters.',
            'user_def2.string'                    => 'UserDef2 must be a string.',
            'user_def2.max'                       => 'UserDef2 cannot exceed 512 characters.',
            'user_def3.string'                    => 'UserDef3 must be a string.',
            'user_def3.max'                       => 'UserDef3 cannot exceed 512 characters.',
            'user_def4.string'                    => 'UserDef4 must be a string.',
            'user_def4.max'                       => 'UserDef4 cannot exceed 512 characters.',
            'user_def5.string'                    => 'UserDef5 must be a string.',
            'user_def5.max'                       => 'UserDef5 cannot exceed 512 characters.',
            'user_def6.string'                    => 'UserDef6 must be a string.',
            'user_def6.max'                       => 'UserDef6 cannot exceed 512 characters.',
            'user_def7.string'                    => 'UserDef7 must be a string.',
            'user_def7.max'                       => 'UserDef7 cannot exceed 512 characters.',
            'user_def8.string'                    => 'UserDef8 must be a string.',
            'user_def8.max'                       => 'UserDef8 cannot exceed 512 characters.',
            'user_def9.string'                    => 'UserDef9 must be a string.',
            'user_def9.max'                       => 'UserDef9 cannot exceed 512 characters.',
            'user_def10.string'                   => 'UserDef10 must be a string.',
            'user_def10.max'                      => 'UserDef10 cannot exceed 512 characters.',
            'user_def11.string'                   => 'UserDef11 must be a string.',
            'user_def11.max'                      => 'UserDef11 cannot exceed 512 characters.',
            'user_def12.string'                   => 'UserDef12 must be a string.',
            'user_def12.max'                      => 'UserDef12 cannot exceed 512 characters.',
            'user_def13.string'                   => 'UserDef13 must be a string.',
            'user_def13.max'                      => 'UserDef13 cannot exceed 512 characters.',
            'user_def14.string'                   => 'UserDef14 must be a string.',
            'user_def14.max'                      => 'UserDef14 cannot exceed 512 characters.',
            'user_def15.string'                   => 'UserDef15 must be a string.',
            'user_def15.max'                      => 'UserDef15 cannot exceed 512 characters.',
            'user_def16.string'                   => 'UserDef16 must be a string.',
            'user_def16.max'                      => 'UserDef16 cannot exceed 512 characters.',
            'user_def17.string'                   => 'UserDef17 must be a string.',
            'user_def17.max'                      => 'UserDef17 cannot exceed 512 characters.',
            'user_def18.string'                   => 'UserDef18 must be a string.',
            'user_def18.max'                      => 'UserDef18 cannot exceed 512 characters.',
            'user_def19.string'                   => 'UserDef19 must be a string.',
            'user_def19.max'                      => 'UserDef19 cannot exceed 512 characters.',
            'user_def20.string'                   => 'UserDef20 must be a string.',
            'user_def20.max'                      => 'UserDef20 cannot exceed 512 characters.',
            'user_def21.string'                   => 'UserDef21 must be a string.',
            'user_def21.max'                      => 'UserDef21 cannot exceed 512 characters.',
            'user_def22.string'                   => 'UserDef22 must be a string.',
            'user_def22.max'                      => 'UserDef22 cannot exceed 512 characters.',
            'barcode1.string'                     => 'Barcode1 must be a string.',
            'barcode1.max'                        => 'Barcode1 cannot exceed 255 characters.',
            'barcode2.string'                     => 'Barcode2 must be a string.',
            'barcode2.max'                        => 'Barcode2 cannot exceed 255 characters.',
            'barcode3.string'                     => 'Barcode3 must be a string.',
            'barcode3.max'                        => 'Barcode3 cannot exceed 255 characters.',
            'barcode4.string'                     => 'Barcode4 must be a string.',
            'barcode4.max'                        => 'Barcode4 cannot exceed 255 characters.',
            'barcode5.string'                     => 'Barcode5 must be a string.',
            'barcode5.max'                        => 'Barcode5 cannot exceed 255 characters.',
            'item_category1.string'               => 'ItemCategory1 must be a string.',
            'item_category1.max'                  => 'ItemCategory1 cannot exceed 255 characters.',
            'item_category2.string'               => 'ItemCategory2 must be a string.',
            'item_category2.max'                  => 'ItemCategory2 cannot exceed 255 characters.',
            'item_category3.string'               => 'ItemCategory3 must be a string.',
            'item_category3.max'                  => 'ItemCategory3 cannot exceed 255 characters.',
            'item_category4.string'               => 'ItemCategory4 must be a string.',
            'item_category4.max'                  => 'ItemCategory4 cannot exceed 255 characters.',
            'item_category5.string'               => 'ItemCategory5 must be a string.',
            'item_category5.max'                  => 'ItemCategory5 cannot exceed 255 characters.',
            'item_category6.string'               => 'ItemCategory6 must be a string.',
            'item_category6.max'                  => 'ItemCategory6 cannot exceed 255 characters.',
            'item_category7.string'               => 'ItemCategory7 must be a string.',
            'item_category7.max'                  => 'ItemCategory7 cannot exceed 255 characters.',
            'item_category8.string'               => 'ItemCategory8 must be a string.',
            'item_category8.max'                  => 'ItemCategory8 cannot exceed 255 characters.',
            'item_category9.string'               => 'ItemCategory9 must be a string.',
            'item_category9.max'                  => 'ItemCategory9 cannot exceed 255 characters.',
            'item_category10.string'              => 'ItemCategory10 must be a string.',
            'item_category10.max'                 => 'ItemCategory10 cannot exceed 255 characters.',
            'ori_country.string'                  => 'OriCountry must be a string.',
            'ori_country.max'                     => 'OriCountry cannot exceed 512 characters.',
            'default_vendor_id.string'            => 'DefaultVendorId must be a string.',
            'default_vendor_id.max'               => 'DefaultVendorId cannot exceed 512 characters.',
            'inv_uom.string'                      => 'InvUom must be a string.',
            'inv_uom.max'                         => 'InvUom cannot exceed 512 characters.',
            'storage_temp_type.string'            => 'StorageTempType must be a string.',
            'storage_temp_type.max'               => 'StorageTempType cannot exceed 512 characters.',
            'is_import.string'                    => 'IsImport must be a string.',
            'is_import.max'                       => 'IsImport cannot exceed 255 characters.',
            'storage_layers_per_pallet.integer'   => 'StorageLayersPerPallet must be an integer.',
            'storage_cases_per_layer.integer'     => 'StorageCasesPerLayer must be an integer.',
            'storage_cases_per_pallet.integer'    => 'StorageCasesPerPallet must be an integer.',
            'shelf_life_ind.string'               => 'ShelfLifeInd must be a string.',
            'shelf_life_ind.max'                  => 'ShelfLifeInd cannot exceed 255 characters.',
            'shelf_life_type.string'              => 'ShelfLifeType must be a string.',
            'shelf_life_type.max'                 => 'ShelfLifeType cannot exceed 255 characters.',
            'shelf_life_buf_days.string'          => 'ShelfLifeBufDays must be a string.',
            'shelf_life_buf_days.max'             => 'ShelfLifeBufDays cannot exceed 255 characters.',
            'near_validity_days.string'           => 'NearValidityDays must be a string.',
            'near_validity_days.max'              => 'NearValidityDays cannot exceed 255 characters.',
            'in_life_days.string'                 => 'InLifeDays must be a string.',
            'in_life_days.max'                    => 'InLifeDays cannot exceed 255 characters.',
            'out_life_days.string'                => 'OutLifeDays must be a string.',
            'out_life_days.max'                   => 'OutLifeDays cannot exceed 255 characters.',
            'shelf_life_month.string'             => 'ShelfLifeMonth must be a string.',
            'shelf_life_month.max'                => 'ShelfLifeMonth cannot exceed 255 characters.',
            'remark.string'                       => 'Remark must be a string.',
            'remark.max'                          => 'Remark cannot exceed 512 characters.',
            'approval_number.string'              => 'ApprovalNumber must be a string.',
            'approval_number.max'                 => 'ApprovalNumber cannot exceed 255 characters.',
            'manufacturer.string'                 => 'Manufacturer must be a string.',
            'manufacturer.max'                    => 'Manufacturer cannot exceed 255 characters.',
            'is_high_value.string'                => 'IsHighValue must be a string.',
            'is_high_value.max'                   => 'IsHighValue cannot exceed 255 characters.',
            'seller_no.string'                    => 'SellerNo must be a string.',
            'seller_no.max'                       => 'SellerNo cannot exceed 255 characters.',
            'reg_gross_weight.numeric'            => 'RegGrossWeight must be a number.',
            'reg_sku_length.numeric'              => 'RegSkuLength must be a number.',
            'reg_sku_width.numeric'               => 'RegSkuWidth must be a number.',
            'reg_sku_high.numeric'                => 'RegSkuHigh must be a number.',
            'include_package.integer'             => 'IncludePackage must be an integer.',
            'with_battery.integer'                => 'WithBattery must be an integer.',
            'assembly_use_code.string'            => 'AssemblyUseCode must be a string.',
            'assembly_use_code.max'               => 'AssemblyUseCode cannot exceed 255 characters.',
            'technical_size.string'               => 'TechnicalSize must be a string.',
            'technical_size.max'                  => 'TechnicalSize cannot exceed 255 characters.',
            'sku_file_list.string'                => 'SkuFileList must be a string.',
            'sku_file_list.max'                   => 'SkuFileList cannot exceed 512 characters.',
            'active_flag.integer'                 => 'ActiveFlag must be an integer.',
            'length_picture_list.string'          => 'LengthPictureList must be a string.',
            'length_picture_list.max'             => 'LengthPictureList cannot exceed 512 characters.',
            'price.numeric'                       => 'Price must be a number.',
        ];
    }

    /**
     * @desc 构建系统内商品数据
     *
     * @param  int    $userId
     * @param  array  $validatedData
     *
     * @return array
     */
    private function buildCommodityData(int $userId, array $validatedData): array
    {
        return [
            'user_id'            => $userId,
            'barCode'            => $this->getBarcode(),
            'SKU'                => $this->getSku($validatedData),
            'declareEnglishName' => $this->getEnglishName($validatedData),
            'declareChineseName' => $validatedData['item_name'] ?? null,
            'category_id'        => $this->getCategoryId($validatedData),
            'declareValue'       => $this->getDeclareValue($validatedData),
            'length'             => $this->getLength($validatedData),
            'width'              => $this->getWidth($validatedData),
            'height'             => $this->getHeight($validatedData),
            'weight'             => $this->getWeight($validatedData),
            'state'              => $this->getState(),
            // 'description'        => $validatedData['description'] ?? null,
            // 'provenance'         => $validatedData['ori_country'] ?? null
            'hasBattery'         => $this->getHasBattery($validatedData),
        ];
    }

    /**
     * @desc 获取条形码
     *
     * @return null
     */
    private function getBarcode()
    {
        // 这里不取顺丰的条形码字段由至美通用系统生成
        return null;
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
     * @desc 获取英文名称
     *
     * @param  array  $validatedData
     *
     * @return string|null
     */
    private function getEnglishName(array $validatedData): ?string
    {
        // 如果 english_name 为空，则用 item_name 代替
        return ($validatedData['english_name'] ?? null) ?: $validatedData['item_name'];
    }

    /**
     * @desc 获取类别ID
     *
     * @param  array  $param
     *
     * @return int
     */
    private function getCategoryId(array $param): int
    {
        // 1-普货 2-带电 3-带磁 4-带液体 5-纯电 6-化妆品 7-其他 8-赠品 9-道具
        // 映射一下
        $categoryMap = [
            1 => 2,         // 普货 => 日用百货
            2 => 7,         // 带电 => 家用电器
            3 => 10,        // 带磁 => 精密仪器
            4 => 27,        // 带液体 => 食品
            5 => 19,        // 纯电 => 纯电池
            6 => 25,        // 化妆品 => 美妆
            7 => 28,        // 其他 => 其他
            8 => 28,        // 赠品 => 其他
            9 => 2          // 道具 => 日用百货
        ];

        $sfCategory = $param['item_class'] ?? null;
        if ($sfCategory && isset($categoryMap[$sfCategory])) {
            return $categoryMap[$sfCategory];
        }

        return 28;
    }

    /**
     * @desc 获取申报价值
     *
     * @param  array  $param
     *
     * @return float
     */
    private function getDeclareValue(array $param): float
    {
        // 取得的到就用，取不到就默认10 如果为0 默认也是10
        $price = $param['price'] ?? 10;
        return ($price > 0) ? (float)$price : 10.0;
    }

    /**
     * @desc 获取长度
     *
     * @param  array  $param
     *
     * @return float
     */
    private function getLength(array $param): float
    {
        // 顺丰传过来的统一为cm 取得的到就用，取不到就默认10
        $length = $param['length'] ?? 10;
        return ($length > 0) ? $length : 10;
    }

    /**
     * @desc 获取宽度
     *
     * @param  array  $param
     *
     * @return float
     */
    private function getWidth(array $param): float
    {
        // 进行单位转换，统一为cm 取得的到就用，取不到就默认10
        $width = $param['width'] ?? 10;
        return ($width > 0) ? $width : 10;
    }

    /**
     * @desc 获取高度
     *
     * @param  array  $param
     *
     * @return float
     */
    private function getHeight(array $param): float
    {
        // 进行单位转换，统一为cm 取得的到就用，取不到就默认10
        $height = $param['height'] ?? 10;
        return ($height > 0) ? $height : 10;
    }

    /**
     * @desc 获取重量
     *
     * @param  array  $param
     *
     * @return float
     */
    private function getWeight(array $param): float
    {
        $weight = $param['weight'] ?? 10;
        $weight = $weight > 0 ? $weight : 10;
        $weightUm = strtolower($param['weight_um'] ?? 'kg');

        return $weightUm === 'kg' ? $weight * 1000 : $weight;
    }

    /**
     * @desc 获取状态
     *
     * @return string
     */
    private function getState(): string
    {
        // 不取顺丰的状态字段，统一为启用
        return 'enabled';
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
        // 有值就取值，没有就默认false
        $withBattery = $param['with_battery'] ?? null;
        return $withBattery === 1;
    }

    /**
     * @desc 处理小数字段为空的情况，赋值为0
     *
     * @param  array  $validatedData
     *
     * @return array
     */
    private function handleDecimalField(array $validatedData): array
    {
        $decimalFields = [
            'length',
            'width',
            'height',
            'weight',
            'expiration_date_days',
            'shelf_life',
            'qtymin',
            'reg_gross_weight',
            'reg_sku_length',
            'reg_sku_width',
            'reg_sku_high',
            'price'
        ];

        foreach ($decimalFields as $field) {
            if (isset($validatedData[$field]) && empty($validatedData[$field])) {
                $validatedData[$field] = 0;
            }
        }

        return $validatedData;
    }
}
