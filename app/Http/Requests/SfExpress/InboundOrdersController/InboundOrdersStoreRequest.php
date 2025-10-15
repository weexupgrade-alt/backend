<?php

namespace App\Http\Requests\SfExpress\InboundOrdersController;

use App\Http\Requests\SfExpress\CommonRequest;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// phpcs:ignoreFile
class InboundOrdersStoreRequest extends FormRequest
{
    use CommonRequest;

    // 默认前缀
    public static string $prefix = "request.Body.DownloadPurchaseOrderRequest";

    public function rules(): array
    {
        return array_merge(self::$commonRules, [
            // PurchaseOrders 基础验证
            self::$prefix                                                                                                => ["required", "array"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder"                                                              => ["required", "array"],
            // PurchaseOrder 基础字段验证
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.TransactionId"                                              => ["required", "string", "max:255"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.CompanyCode"                                                => ["required", "string", "max:255"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.WarehouseCode"                                              => ["required", "string", "max:255"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.MonthlyAccount"                                             => ["nullable", "string", "max:255"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.ReceiptId"                                                  => ["required", "string", "max:255"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.ErpOrder"                                                   => ["required", "string", "max:255"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.ErpOrderType"                                               => ["required", "string", "max:255"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.SFOrderType"                                                => ["required", "string", "in:10,20,30,40,50,60"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.OrderDate"                                                  => ["nullable", "string", "max:255"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Buyer"                                                      => ["nullable", "string", "max:255"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.BuyerPhone"                                                 => ["nullable", "string", "max:256"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.ScheduledReceiptDate"                                       => ["required", "string", "max:255"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.VendorCode"                                                 => ["nullable", "string", "max:255"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.OriginalOrderNo"                                            => ["nullable", "string", "max:255"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Note"                                                       => ["nullable", "string", "max:1024"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.LicensePlateNumber"                                         => ["nullable", "string", "max:255"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Driver"                                                     => ["nullable", "string", "max:255"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.DriverCalls"                                                => ["nullable", "string", "max:255"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.TradePlatform"                                              => ["nullable", "string", "max:255"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.TradeOrder"                                                 => ["nullable", "string", "max:255"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.CarrierCode"                                                => ["nullable", "string", "max:255"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.TotalWeight"                                                => ["nullable", "numeric"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.TotalVolume"                                                => ["nullable", "numeric"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.TayNum"                                                     => ["nullable", "numeric"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.BoxNum"                                                     => ["nullable", "numeric"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.TransportType"                                              => ["nullable", "string", "max:255"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.NeedClearanceDoc"                                           => ["nullable", Rule::in(GeneralParameterValidationParams::$validateBoolean)],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Vat"                                                        => ["nullable", "string", "max:255"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.InternationalType"                                          => ["nullable", "string", "max:255"],
            // PurchaseOrder 预留字段 UserDef1-20
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.UserDef1"                                                   => ["nullable", "string", "max:512"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.UserDef2"                                                   => ["nullable", "string", "max:512"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.UserDef3"                                                   => ["nullable", "string", "max:512"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.UserDef4"                                                   => ["nullable", "string", "max:512"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.UserDef5"                                                   => ["nullable", "string", "max:512"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.UserDef6"                                                   => ["nullable", "string", "max:512"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.UserDef7"                                                   => ["nullable", "string", "max:512"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.UserDef8"                                                   => ["nullable", "string", "max:512"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.UserDef9"                                                   => ["nullable", "string", "max:512"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.UserDef10"                                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.UserDef11"                                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.UserDef12"                                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.UserDef13"                                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.UserDef14"                                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.UserDef15"                                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.UserDef16"                                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.UserDef17"                                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.UserDef18"                                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.UserDef19"                                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.UserDef20"                                                  => ["nullable", "string", "max:512"],
            // Details 验证规则
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Details"                                                    => ["nullable", "array"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Details.Detail"                                             => ["required", "array"],
            // Detail 字段验证
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Details.Detail.*.ErpOrderLineNum"                           => ["nullable", "string", "max:255"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Details.Detail.*.SkuNo"                                     => ["required", "string", "max:255"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Details.Detail.*.Qty"                                       => ["required", "numeric"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Details.Detail.*.QtyUm"                                     => ["nullable", "string", "max:255"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Details.Detail.*.Price"                                     => ["nullable", "numeric"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Details.Detail.*.InventoryStatus"                           => ["nullable", "string", "in:10,20"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Details.Detail.*.Lot"                                       => ["nullable", "string", "max:255"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Details.Detail.*.Location"                                  => ["nullable", "string", "max:255"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Details.Detail.*.Note"                                      => ["nullable", "string", "max:1024"],
            // Detail 批号属性 LotAttr1-12
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Details.Detail.*.LotAttr1"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Details.Detail.*.LotAttr2"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Details.Detail.*.LotAttr3"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Details.Detail.*.LotAttr4"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Details.Detail.*.LotAttr5"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Details.Detail.*.LotAttr6"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Details.Detail.*.LotAttr7"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Details.Detail.*.LotAttr8"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Details.Detail.*.LotAttr9"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Details.Detail.*.LotAttr10"                                 => ["nullable", "string", "max:512"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Details.Detail.*.LotAttr11"                                 => ["nullable", "string", "max:512"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Details.Detail.*.LotAttr12"                                 => ["nullable", "string", "max:512"],
            // Detail 预留字段 UserDef1-8
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Details.Detail.*.UserDef1"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Details.Detail.*.UserDef2"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Details.Detail.*.UserDef3"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Details.Detail.*.UserDef4"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Details.Detail.*.UserDef5"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Details.Detail.*.UserDef6"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Details.Detail.*.UserDef7"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Details.Detail.*.UserDef8"                                  => ["nullable", "string", "max:512"],
            // SerialNumbers 验证规则
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Details.Detail.*.SerialNumbers"                             => ["nullable", "array"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Details.Detail.*.SerialNumbers.SerialNumber"                => ["nullable", "array"],
            // SerialNumber 字段验证
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Details.Detail.*.SerialNumbers.SerialNumber.*.SerialNumber" => ["nullable", "string", "max:255"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Details.Detail.*.SerialNumbers.SerialNumber.*.UserDef1"     => ["nullable", "string", "max:256"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Details.Detail.*.SerialNumbers.SerialNumber.*.UserDef2"     => ["nullable", "string", "max:256"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Details.Detail.*.SerialNumbers.SerialNumber.*.UserDef3"     => ["nullable", "string", "max:256"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Details.Detail.*.SerialNumbers.SerialNumber.*.UserDef4"     => ["nullable", "string", "max:256"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Details.Detail.*.SerialNumbers.SerialNumber.*.UserDef5"     => ["nullable", "string", "max:512"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Details.Detail.*.SerialNumbers.SerialNumber.*.UserDef6"     => ["nullable", "string", "max:512"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Details.Detail.*.SerialNumbers.SerialNumber.*.UserDef7"     => ["nullable", "string", "max:512"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Details.Detail.*.SerialNumbers.SerialNumber.*.UserDef8"     => ["nullable", "string", "max:512"],
            // Cabinets 验证规则
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Cabinets"                                                   => ["nullable", "array"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Cabinets.Cabinet"                                           => ["nullable", "array"],
            // Cabinet 字段验证
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Cabinets.Cabinet.*.CabinetNo"                               => ["nullable", "string", "max:255"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Cabinets.Cabinet.*.CabinetType"                             => ["nullable", "integer"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Cabinets.Cabinet.*.CabinetNum"                              => ["nullable", "numeric"],
            // Vehicles 验证规则
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Vehicles"                                                   => ["nullable", "array"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Vehicles.Vehicle"                                           => ["nullable", "array"],
            // Vehicle 字段验证
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Vehicles.Vehicle.*.VehicleNo"                               => ["nullable", "string", "max:255"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Vehicles.Vehicle.*.VehicleType"                             => ["nullable", "integer"],
            self::$prefix . ".PurchaseOrders.PurchaseOrder.*.Vehicles.Vehicle.*.VehicleNum"                              => ["nullable", "numeric"],
        ]);
    }

    /**
     * 自定义错误消息
     */
    public function messages(): array
    {
        return array_merge(self::$commonMessage, [
            // 基础字段错误消息
            self::$prefix . '.required'                                                                                         => 'DownloadPurchaseOrderRequest is required.',
            self::$prefix . '.array'                                                                                            => 'DownloadPurchaseOrderRequest must be an array.',
            // PurchaseOrder 相关错误消息
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.required'                                                          => 'PurchaseOrder is required.',
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.array'                                                             => 'PurchaseOrder must be an array.',
            // PurchaseOrder 必选字段错误消息
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.TransactionId.required'                                            => 'TransactionId is required.',
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.TransactionId.string'                                              => 'TransactionId must be a string.',
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.TransactionId.max'                                                 => 'TransactionId cannot exceed 255 characters.',
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.CompanyCode.required'                                              => 'CompanyCode is required.',
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.CompanyCode.string'                                                => 'CompanyCode must be a string.',
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.CompanyCode.max'                                                   => 'CompanyCode cannot exceed 255 characters.',
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.WarehouseCode.required'                                            => 'WarehouseCode is required.',
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.WarehouseCode.string'                                              => 'WarehouseCode must be a string.',
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.WarehouseCode.max'                                                 => 'WarehouseCode cannot exceed 255 characters.',
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.ReceiptId.required'                                                => 'ReceiptId is required.',
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.ReceiptId.string'                                                  => 'ReceiptId must be a string.',
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.ReceiptId.max'                                                     => 'ReceiptId cannot exceed 255 characters.',
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.ErpOrder.required'                                                 => 'ErpOrder is required.',
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.ErpOrder.string'                                                   => 'ErpOrder must be a string.',
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.ErpOrder.max'                                                      => 'ErpOrder cannot exceed 255 characters.',
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.ErpOrderType.required'                                             => 'ErpOrderType is required.',
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.ErpOrderType.string'                                               => 'ErpOrderType must be a string.',
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.ErpOrderType.max'                                                  => 'ErpOrderType cannot exceed 255 characters.',
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.SFOrderType.required'                                              => 'SFOrderType is required.',
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.SFOrderType.in'                                                    => 'SFOrderType must be 10, 20, 30, 40, 50, or 60.',
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.ScheduledReceiptDate.required'                                     => 'ScheduledReceiptDate is required.',
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.ScheduledReceiptDate.date'                                         => 'ScheduledReceiptDate must be a valid date.',
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.VendorCode.string'                                                 => 'VendorCode must be a string.',
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.VendorCode.max'                                                    => 'VendorCode cannot exceed 255 characters.',
            // Details 相关错误消息
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.Details.array'                                                     => 'Details must be an array.',
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.Details.Detail.required'                                           => 'Detail is required.',
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.Details.Detail.array'                                              => 'Detail must be an array.',
            // Detail 必选字段错误消息
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.Details.Detail.*.SkuNo.required'                                   => 'SkuNo is required.',
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.Details.Detail.*.SkuNo.string'                                     => 'SkuNo must be a string.',
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.Details.Detail.*.SkuNo.max'                                        => 'SkuNo cannot exceed 255 characters.',
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.Details.Detail.*.Qty.required'                                     => 'Qty is required.',
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.Details.Detail.*.Qty.numeric'                                      => 'Qty must be a number.',
            // Detail 枚举值错误消息
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.Details.Detail.*.InventoryStatus.in'                               => 'InventoryStatus must be 10 or 20.',
            // SerialNumbers 相关错误消息
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.Details.Detail.*.SerialNumbers.array'                              => 'SerialNumbers must be an array.',
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.Details.Detail.*.SerialNumbers.SerialNumber.required'              => 'SerialNumber is required.',
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.Details.Detail.*.SerialNumbers.SerialNumber.array'                 => 'SerialNumber must be an array.',
            // SerialNumber 必选字段错误消息
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.Details.Detail.*.SerialNumbers.SerialNumber.*.SerialNumber.string' => 'SerialNumber must be a string.',
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.Details.Detail.*.SerialNumbers.SerialNumber.*.SerialNumber.max'    => 'SerialNumber cannot exceed 255 characters.',
            // Cabinets 相关错误消息
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.Cabinets.array'                                                    => 'Cabinets must be an array.',
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.Cabinets.Cabinet.array'                                            => 'Cabinet must be an array.',
            // Vehicles 相关错误消息
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.Vehicles.array'                                                    => 'Vehicles must be an array.',
            self::$prefix . '.PurchaseOrders.PurchaseOrder.*.Vehicles.Vehicle.array'                                            => 'Vehicle must be an array.',
        ]);
    }
}
