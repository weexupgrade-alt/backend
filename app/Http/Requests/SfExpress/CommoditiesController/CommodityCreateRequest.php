<?php

namespace App\Http\Requests\SfExpress\CommoditiesController;

use App\Http\Requests\SfExpress\CommonRequest;
use Illuminate\Foundation\Http\FormRequest;

// phpcs:ignoreFile
class CommodityCreateRequest extends FormRequest
{
    use CommonRequest;

    // 默认前缀
    public static string $prefix = "request.Body.DownloadOmsItemRequest";

    public function rules(): array
    {
        return array_merge(self::$commonRules, [
            self::$prefix                                                        => ["required", "array"],
            self::$prefix . ".Items"                                             => ["required", "array"],
            self::$prefix . ".Items.Item"                                        => ["required", "array"],
            self::$prefix . ".Items.Item.*.TransactionId"                        => ["required", "string", "max:255"],
            self::$prefix . ".Items.Item.*.CompanyCode"                          => ["required", "string", "max:255"],
            self::$prefix . ".Items.Item.*.SkuNo"                                => ["required", "string", "max:255"],
            self::$prefix . ".Items.Item.*.ItemName"                             => ["required", "string", "max:512"],
            self::$prefix . ".Items.Item.*.Description"                          => ["nullable", "string", "max:512"],
            self::$prefix . ".Items.Item.*.StandardDescription"                  => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.Qc"                                   => ["nullable", "string", "max:2048"],
            self::$prefix . ".Items.Item.*.Length"                               => ["nullable", "numeric"],
            self::$prefix . ".Items.Item.*.Width"                                => ["nullable", "numeric"],
            self::$prefix . ".Items.Item.*.Height"                               => ["nullable", "numeric"],
            self::$prefix . ".Items.Item.*.Weight"                               => ["nullable", "numeric"],
            self::$prefix . ".Items.Item.*.WeightUm"                             => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.QuantityUm"                           => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.QualityProportion"                    => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.IsPresent"                            => ["nullable", "string", "in:Y,N"],
            self::$prefix . ".Items.Item.*.IsVirtualProduct"                     => ["nullable", "string", "in:Y,N"],
            self::$prefix . ".Items.Item.*.TransportProperty"                    => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.IsFragile"                            => ["nullable", "string", "in:Y,N"],
            self::$prefix . ".Items.Item.*.ItemClass"                            => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.ItemStyle"                            => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.ItemColor"                            => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.ItemSize"                             => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.EnglishName"                          => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.FreightClass"                         => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.BatteryType"                          => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.EAN"                                  => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.UPC"                                  => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.GTIN"                                 => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.Price"                                => ["nullable", "numeric"],
            self::$prefix . ".Items.Item.*.StorageTemperature"                   => ["nullable", "string", "max:255", 'in:0,1,2,3,4,5,6'],
            self::$prefix . ".Items.Item.*.TransportTemperature"                 => ["nullable", "string", "max:255", 'in:0,1,2,3,4,5,6'],
            self::$prefix . ".Items.Item.*.ExpirationDateDays"                   => ["nullable", "numeric", "max:99999"],
            self::$prefix . ".Items.Item.*.ShelfLife"                            => ["nullable", "numeric"],
            self::$prefix . ".Items.Item.*.Qtymin"                               => ["nullable", "numeric"],
            self::$prefix . ".Items.Item.*.LotTemplate"                          => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.SerialNumTrackInbound"                => ["nullable", "string", "in:Y,N"],
            self::$prefix . ".Items.Item.*.SerialNumTrackOutbound"               => ["nullable", "string", "in:Y,N"],
            self::$prefix . ".Items.Item.*.SerialNumTrackInventory"              => ["nullable", "string", "in:Y,N"],
            self::$prefix . ".Items.Item.*.BomAction"                            => ["nullable", "string", "in:Y,N"],
            self::$prefix . ".Items.Item.*.ItemClassify1"                        => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.ItemClassify2"                        => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.ItemClassify3"                        => ["nullable", "string", "max:255"],
            // 预留字段 UserDef1-22
            self::$prefix . ".Items.Item.*.UserDef1"                             => ["nullable", "string", "max:512"],
            self::$prefix . ".Items.Item.*.UserDef2"                             => ["nullable", "string", "max:512"],
            self::$prefix . ".Items.Item.*.UserDef3"                             => ["nullable", "string", "max:512"],
            self::$prefix . ".Items.Item.*.UserDef4"                             => ["nullable", "string", "max:512"],
            self::$prefix . ".Items.Item.*.UserDef5"                             => ["nullable", "string", "max:512"],
            self::$prefix . ".Items.Item.*.UserDef6"                             => ["nullable", "string", "max:512"],
            self::$prefix . ".Items.Item.*.UserDef7"                             => ["nullable", "string", "max:512"],
            self::$prefix . ".Items.Item.*.UserDef8"                             => ["nullable", "string", "max:512"],
            self::$prefix . ".Items.Item.*.UserDef9"                             => ["nullable", "string", "max:512"],
            self::$prefix . ".Items.Item.*.UserDef10"                            => ["nullable", "string", "max:512"],
            self::$prefix . ".Items.Item.*.UserDef11"                            => ["nullable", "string", "max:512"],
            self::$prefix . ".Items.Item.*.UserDef12"                            => ["nullable", "string", "max:512"],
            self::$prefix . ".Items.Item.*.UserDef13"                            => ["nullable", "string", "max:512"],
            self::$prefix . ".Items.Item.*.UserDef14"                            => ["nullable", "string", "max:512"],
            self::$prefix . ".Items.Item.*.UserDef15"                            => ["nullable", "string", "max:512"],
            self::$prefix . ".Items.Item.*.UserDef16"                            => ["nullable", "string", "max:512"],
            self::$prefix . ".Items.Item.*.UserDef17"                            => ["nullable", "string", "max:512"],
            self::$prefix . ".Items.Item.*.UserDef18"                            => ["nullable", "string", "max:512"],
            self::$prefix . ".Items.Item.*.UserDef19"                            => ["nullable", "string", "max:512"],
            self::$prefix . ".Items.Item.*.UserDef20"                            => ["nullable", "string", "max:512"],
            self::$prefix . ".Items.Item.*.UserDef21"                            => ["nullable", "string", "max:512"],
            self::$prefix . ".Items.Item.*.UserDef22"                            => ["nullable", "string", "max:512"],
            // 条码字段 BarCode1-5
            self::$prefix . ".Items.Item.*.BarCode1"                             => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.BarCode2"                             => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.BarCode3"                             => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.BarCode4"                             => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.BarCode5"                             => ["nullable", "string", "max:255"],
            // 商品种类 ItemCategory1-10
            self::$prefix . ".Items.Item.*.ItemCategory1"                        => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.ItemCategory2"                        => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.ItemCategory3"                        => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.ItemCategory4"                        => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.ItemCategory5"                        => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.ItemCategory6"                        => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.ItemCategory7"                        => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.ItemCategory8"                        => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.ItemCategory9"                        => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.ItemCategory10"                       => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.OriCountry"                           => ["nullable", "string", "max:512"],
            self::$prefix . ".Items.Item.*.DefaultVendorId"                      => ["nullable", "string", "max:512"],
            self::$prefix . ".Items.Item.*.InvUom"                               => ["nullable", "string", "max:512"],
            self::$prefix . ".Items.Item.*.StorageTempType"                      => ["nullable", "string", "max:512"],
            self::$prefix . ".Items.Item.*.IsImport"                             => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.StorageLayersPerPallet"               => ["nullable", "integer"],
            self::$prefix . ".Items.Item.*.StorageCasesPerLayer"                 => ["nullable", "integer"],
            self::$prefix . ".Items.Item.*.StorageCasesPerPallet"                => ["nullable", "integer"],
            self::$prefix . ".Items.Item.*.ShelfLifeInd"                         => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.ShelfLifeType"                        => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.ShelfLifeBufDays"                     => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.NearValidityDays"                     => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.InLifeDays"                           => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.OutLifeDays"                          => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.ShelfLifeMonth"                       => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.Remark"                               => ["nullable", "string", "max:512"],
            self::$prefix . ".Items.Item.*.ApprovalNumber"                       => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.Manufacturer"                         => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.IsHighValue"                          => ["nullable", "string", "max:255", "in:Y,N"],
            self::$prefix . ".Items.Item.*.SellerNo"                             => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.RegGrossWeight"                       => ["nullable", "numeric"],
            self::$prefix . ".Items.Item.*.RegSkuLength"                         => ["nullable", "numeric"],
            self::$prefix . ".Items.Item.*.RegSkuWidth"                          => ["nullable", "numeric"],
            self::$prefix . ".Items.Item.*.RegSkuHigh"                           => ["nullable", "numeric"],
            self::$prefix . ".Items.Item.*.IncludePackage"                       => ["nullable", "integer", "in:1,2"],
            self::$prefix . ".Items.Item.*.WithBattery"                          => ["nullable", "integer", "in:1,2"],
            self::$prefix . ".Items.Item.*.AssemblyUseCode"                      => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.TechnicalSize"                        => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.SkuFileList"                          => ["nullable", "string", "max:512"],
            self::$prefix . ".Items.Item.*.ActiveFlag"                           => ["nullable", "integer"],
            self::$prefix . ".Items.Item.*.LengthPictureList"                    => ["nullable", "string", "max:512"],
            // Containers rules
            self::$prefix . ".Items.Item.*.Containers"                           => ["array"],
            self::$prefix . ".Items.Item.*.Containers.*.Container"               => ["array"],
            self::$prefix . ".Items.Item.*.Containers.*.Container.Sequence"      => ["required", "integer"],
            self::$prefix . ".Items.Item.*.Containers.*.Container.PackUm"        => ["required", "string", "max:255"],
            self::$prefix . ".Items.Item.*.Containers.*.Container.UmDescr"       => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.Containers.*.Container.ConversionQty" => ["nullable", "numeric"],
            self::$prefix . ".Items.Item.*.Containers.*.Container.Height"        => ["nullable", "numeric"],
            self::$prefix . ".Items.Item.*.Containers.*.Container.Width"         => ["nullable", "numeric"],
            self::$prefix . ".Items.Item.*.Containers.*.Container.Length"        => ["nullable", "numeric"],
            self::$prefix . ".Items.Item.*.Containers.*.Container.DimensionUm"   => ["nullable", "string", "max:255"],
            self::$prefix . ".Items.Item.*.Containers.*.Container.Weight"        => ["nullable", "numeric"],
            self::$prefix . ".Items.Item.*.Containers.*.Container.WeightUm"      => ["nullable", "string", "max:255"],
            // Container预留字段 UserDef1-8
            self::$prefix . ".Items.Item.*.Containers.*.Container.UserDef1"      => ["nullable", "string", "max:512"],
            self::$prefix . ".Items.Item.*.Containers.*.Container.UserDef2"      => ["nullable", "string", "max:512"],
            self::$prefix . ".Items.Item.*.Containers.*.Container.UserDef3"      => ["nullable", "string", "max:512"],
            self::$prefix . ".Items.Item.*.Containers.*.Container.UserDef4"      => ["nullable", "string", "max:512"],
            self::$prefix . ".Items.Item.*.Containers.*.Container.UserDef5"      => ["nullable", "string", "max:512"],
            self::$prefix . ".Items.Item.*.Containers.*.Container.UserDef6"      => ["nullable", "string", "max:512"],
            self::$prefix . ".Items.Item.*.Containers.*.Container.UserDef7"      => ["nullable", "string", "max:512"],
            self::$prefix . ".Items.Item.*.Containers.*.Container.UserDef8"      => ["nullable", "string", "max:512"],
        ]);
    }

    /**
     * 自定义错误消息
     */
    public function messages(): array
    {
        return array_merge(self::$commonMessage, [
            self::$prefix . '.required' => 'DownloadOmsItemRequest is required.',
            self::$prefix . '.array'    => 'DownloadOmsItemRequest must be an array.',

            self::$prefix . '.Items.required'      => 'Items is required.',
            self::$prefix . '.Items.array'         => 'Items must be an array.',
            self::$prefix . '.Items.Item.required' => 'Item is required.',
            self::$prefix . '.Items.Item.array'    => 'Item must be an array.',

            self::$prefix . '.Items.Item.*.TransactionId.required' => 'TransactionId is required.',
            self::$prefix . '.Items.Item.*.TransactionId.string'   => 'TransactionId must be a string.',
            self::$prefix . '.Items.Item.*.TransactionId.max'      => 'TransactionId cannot exceed 255 characters.',

            self::$prefix . '.Items.Item.*.CompanyCode.required' => 'CompanyCode is required.',
            self::$prefix . '.Items.Item.*.CompanyCode.string'   => 'CompanyCode must be a string.',
            self::$prefix . '.Items.Item.*.CompanyCode.max'      => 'CompanyCode cannot exceed 255 characters.',

            self::$prefix . '.Items.Item.*.SkuNo.required' => 'SkuNo is required.',
            self::$prefix . '.Items.Item.*.SkuNo.string'   => 'SkuNo must be a string.',
            self::$prefix . '.Items.Item.*.SkuNo.max'      => 'SkuNo cannot exceed 255 characters.',

            self::$prefix . '.Items.Item.*.ItemName.required' => 'ItemName is required.',
            self::$prefix . '.Items.Item.*.ItemName.string'   => 'ItemName must be a string.',
            self::$prefix . '.Items.Item.*.ItemName.max'      => 'ItemName cannot exceed 512 characters.',

            self::$prefix . '.Items.Item.*.IsPresent.in'       => 'IsPresent must be Y or N.',

            self::$prefix . '.Items.Item.*.IsVirtualProduct.in'       => 'IsVirtualProduct must be Y or N.',

            self::$prefix . '.Items.Item.*.TransportProperty.in' => 'TransportProperty must be 1, 2, or 3.',

            self::$prefix . '.Items.Item.*.IsFragile.in'       => 'IsFragile must be Y or N.',

            self::$prefix . '.Items.Item.*.StorageTemperature.in'   => 'StorageTemperature must be 1, 2, 3, 4, 5, or 6.',
            self::$prefix . '.Items.Item.*.TransportTemperature.in' => 'TransportTemperature must be 1, 2, 3, 4, 5, or 6.',

            self::$prefix . '.Items.Item.*.FreightClass.in' => 'FreightClass must be 1, 2, 3, 4, 5, 6, 7, 8, or 9.',

            self::$prefix . '.Items.Item.*.SerialNumTrackInbound.in'       => 'SerialNumTrackInbound must be Y or N.',

            self::$prefix . '.Items.Item.*.SerialNumTrackOutbound.in'       => 'SerialNumTrackOutbound must be Y or N.',

            self::$prefix . '.Items.Item.*.SerialNumTrackInventory.in'       => 'SerialNumTrackInventory must be Y or N.',

            self::$prefix . '.Items.Item.*.BomAction.in'       => 'BomAction must be Y or N.',

            self::$prefix . '.Items.Item.*.ExpirationDateDays.integer' => 'ExpirationDateDays must be an integer.',
            self::$prefix . '.Items.Item.*.ExpirationDateDays.between' => 'ExpirationDateDays must be between 0 and 99999.',

            self::$prefix . '.Items.Item.*.AssemblyUseCode.in' => 'AssemblyUseCode must be GENERAL, PREPACKING, PROCESSING, or DISASSEMBLE.',

            self::$prefix . '.Items.Item.*.ActiveFlag.in' => 'ActiveFlag must be 1 or 2.',

            self::$prefix . '.Items.Item.*.IncludePackage.in' => 'IncludePackage must be 1 or 2.',

            self::$prefix . '.Items.Item.*.WithBattery.in' => 'WithBattery must be 1 or 2.',

            self::$prefix . '.Items.Item.*.Containers.array'                => 'Containers must be an array.',
            self::$prefix . '.Items.Item.*.Containers.*.Container.required' => 'Container is required.',
            self::$prefix . '.Items.Item.*.Containers.*.Container.array'    => 'Container must be an array.',

            self::$prefix . '.Items.Item.*.Containers.*.Container.Sequence.required' => 'Sequence is required.',
            self::$prefix . '.Items.Item.*.Containers.*.Container.Sequence.integer'  => 'Sequence must be an integer.',
            self::$prefix . '.Items.Item.*.Containers.*.Container.Sequence.between'  => 'Sequence must be between 1 and 9999.',

            self::$prefix . '.Items.Item.*.Containers.*.Container.PackUm.required' => 'PackUm is required.',
            self::$prefix . '.Items.Item.*.Containers.*.Container.PackUm.in'       => 'PackUm must be CS.',

            self::$prefix . '.Items.Item.*.Containers.*.Container.UmDescr.max'      => 'UmDescr cannot exceed 255 characters.',

            self::$prefix . '.Items.Item.*.Containers.*.Container.DimensionUm.in' => 'DimensionUm must be CM.',
            self::$prefix . '.Items.Item.*.Containers.*.Container.WeightUm.in'    => 'WeightUm must be KG.',
        ]);
    }
}
