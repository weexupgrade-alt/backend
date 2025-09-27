<?php

namespace App\Http\Requests\SfExpress\CustomerLabelOrdersController;

use App\Http\Requests\SfExpress\CommonRequest;
use Illuminate\Foundation\Http\FormRequest;

// phpcs:ignoreFile
class CustomerLabelOrdersCreateRequest extends FormRequest
{
    use CommonRequest;

    // 默认前缀
    public static string $prefix = "request.Body.DownloadSaleOrderRequest";

    public function rules(): array
    {
        return array_merge(self::$commonRules, [
            // DownloadSaleOrderRequest 基础验证
            self::$prefix                                                                        => ["required", "array"],
            self::$prefix . ".SaleOrders"                                                        => ["required", "array"],
            self::$prefix . ".SaleOrders.SaleOrder"                                              => ["required", "array"],

            // SaleOrder 基础字段验证
            self::$prefix . ".SaleOrders.SaleOrder.*.TransactionId"                              => ["required", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.CompanyCode"                                => ["required", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.WarehouseCode"                              => ["required", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.SfOrderType"                                => ["required", "string", "in:10,20,30,40,50,90,949"],
            self::$prefix . ".SaleOrders.SaleOrder.*.ErpOrder"                                   => ["required", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.ShipmentId"                                 => ["required", "string", "max:255"],
            // SaleOrder 可选字段验证
            self::$prefix . ".SaleOrders.SaleOrder.*.OrderNote"                                  => ["nullable", "string", "max:256"],
            self::$prefix . ".SaleOrders.SaleOrder.*.PackageNote"                                => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.TradeOrderDateTime"                         => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.PayDateTime"                                => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.CompanyNote"                                => ["nullable", "string", "max:256"],
            self::$prefix . ".SaleOrders.SaleOrder.*.ShopName"                                   => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.TradePlatform"                              => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.TradeOrder"                                 => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.CompleteDelivery"                           => ["nullable", "string", "in:Y,N"],
            self::$prefix . ".SaleOrders.SaleOrder.*.DeliveryRequested"                          => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.PaymentMethod"                              => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.Freight"                                    => ["nullable", "numeric"],
            self::$prefix . ".SaleOrders.SaleOrder.*.OrderTotalAmount"                           => ["nullable", "numeric"],
            self::$prefix . ".SaleOrders.SaleOrder.*.OrderDiscount"                              => ["nullable", "numeric"],
            self::$prefix . ".SaleOrders.SaleOrder.*.ActualAmount"                               => ["nullable", "numeric"],
            self::$prefix . ".SaleOrders.SaleOrder.*.ScheduledShipDate"                          => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.IsInvoice"                                  => ["nullable", "string", "in:Y,N"],
            self::$prefix . ".SaleOrders.SaleOrder.*.InvoiceContent"                             => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.Priority"                                   => ["nullable", "integer", "in:1,2,3"],
            // SaleOrder 收件人信息验证
            self::$prefix . ".SaleOrders.SaleOrder.*.ReceiverTo"                                 => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.ReceiverCompany"                            => ["required", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.ReceiverName"                               => ["required", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.ReceiverEmail"                              => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.ReceiverZipCode"                            => ["required", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.ReceiverMobile"                             => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.ReceiverPhone"                              => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.ReceiverCountry"                            => ["required", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.ReceiverProvince"                           => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.ReceiverCity"                               => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.ReceiverCityCode"                           => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.ReceiverArea"                               => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.ReceiverAddress"                            => ["required", "string", "max:512"],

            // SaleOrder 寄件人信息验证
            self::$prefix . ".SaleOrders.SaleOrder.*.SenderCompany"                              => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.SenderName"                                 => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.SenderEmail"                                => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.SenderZipCode"                              => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.SenderMobile"                               => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.SenderPhone"                                => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.SenderCountry"                              => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.SenderProvince"                             => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.SenderCity"                                 => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.SenderCityCode"                             => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.SenderArea"                                 => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.SenderAddress"                              => ["nullable", "string", "max:512"],

            // SaleOrder 其他字段验证
            self::$prefix . ".SaleOrders.SaleOrder.*.DeptCode"                                   => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.Carrier"                                    => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.CarrierProduct"                             => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.WaybillNo"                                  => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.RouteNumbers"                               => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.PaymentOfCharge"                            => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.MonthlyAccount"                             => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.PaymentDistrict"                            => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.ReturnService"                              => ["nullable", "string", "in:Y,N"],
            self::$prefix . ".SaleOrders.SaleOrder.*.ReturnTracking"                             => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.MsgSecurityCode"                            => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.CarrierAttr1"                               => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.CarrierAttr2"                               => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.CarrierAttr3"                               => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.DeliveryDate"                               => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.IdentZno"                                   => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.MarkerValue"                                => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.CustomsType"                                => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.CustomsBatch"                               => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.CustomsNo"                                  => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.TaxPaymentOfCharge"                         => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.TaxAccount"                                 => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserStamp"                                  => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.WaybillNoPrintInvoiceUrl"                   => ["nullable", "string", "max:1024"],
            self::$prefix . ".SaleOrders.SaleOrder.*.WaybillNoPrintSize"                         => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.IntlWaybillNo"                              => ["nullable", "string", "max:256"],
            self::$prefix . ".SaleOrders.SaleOrder.*.ErpOrderType"                               => ["nullable", "string", "max:256"],
            self::$prefix . ".SaleOrders.SaleOrder.*.ShopId"                                     => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.RequiredDeliveryDate"                       => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.WaybillNoPrintLabelUrl"                     => ["nullable", "string", "max:1024"],

            // SaleOrder 买方信息验证
            self::$prefix . ".SaleOrders.SaleOrder.*.BuyerCompany"                               => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.BuyerName"                                  => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.BuyerCardType"                              => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.BuyerCardNo"                                => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.BuyerAccountNo"                             => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.BuyerEmail"                                 => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.BuyerZipCode"                               => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.BuyerMobile"                                => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.BuyerPhone"                                 => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.BuyerCountry"                               => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.BuyerProvince"                              => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.BuyerCity"                                  => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.BuyerArea"                                  => ["nullable", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.BuyerAddress"                               => ["nullable", "string", "max:512"],

            // SaleOrder 预留字段 UserDef1-50
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef1"                                   => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef2"                                   => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef3"                                   => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef4"                                   => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef5"                                   => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef6"                                   => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef7"                                   => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef8"                                   => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef9"                                   => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef10"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef11"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef12"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef13"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef14"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef15"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef16"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef17"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef18"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef19"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef20"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef21"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef22"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef23"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef24"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef25"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef26"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef27"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef28"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef29"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef30"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef31"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef32"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef33"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef34"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef35"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef36"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef37"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef38"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef39"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef40"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef41"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef42"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef43"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef44"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef45"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef46"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef47"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef48"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef49"                                  => ["nullable", "string", "max:512"],
            self::$prefix . ".SaleOrders.SaleOrder.*.UserDef50"                                  => ["nullable", "string", "max:512"],
            // OrderDetails 验证规则
            self::$prefix . ".SaleOrders.SaleOrder.*.OrderDetails"                               => ["nullable", "array"],
            self::$prefix . ".SaleOrders.SaleOrder.*.OrderDetails.OrderDetail"                   => ["required", "array"],
            self::$prefix . ".SaleOrders.SaleOrder.*.OrderDetails.OrderDetail.*.ErpOrderLineNum" => ["required", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.OrderDetails.OrderDetail.*.SkuNo"           => ["required", "string", "max:255"],
            self::$prefix . ".SaleOrders.SaleOrder.*.OrderDetails.OrderDetail.*.ItemQuantity"    => ["required", "numeric"],
        ]);
    }

    /**
     * 自定义错误消息
     */
    public function messages(): array
    {
        return array_merge(self::$commonMessage, [
            // 基础字段错误消息
            self::$prefix . '.required'                                      => 'DownloadSaleOrderRequest is required.',
            self::$prefix . '.array'                                         => 'DownloadSaleOrderRequest must be an array.',

            // SaleOrders 相关错误消息
            self::$prefix . '.SaleOrders.required'                           => 'SaleOrders is required.',
            self::$prefix . '.SaleOrders.array'                              => 'SaleOrders must be an array.',
            self::$prefix . '.SaleOrders.SaleOrder.required'                 => 'SaleOrder is required.',
            self::$prefix . '.SaleOrders.SaleOrder.array'                    => 'SaleOrder must be an array.',

            // SaleOrder 必选字段错误消息
            self::$prefix . '.SaleOrders.SaleOrder.*.TransactionId.required' => 'TransactionId is required.',
            self::$prefix . '.SaleOrders.SaleOrder.*.TransactionId.string'   => 'TransactionId must be a string.',
            self::$prefix . '.SaleOrders.SaleOrder.*.TransactionId.max'      => 'TransactionId cannot exceed 255 characters.',

            self::$prefix . '.SaleOrders.SaleOrder.*.CompanyCode.required' => 'CompanyCode is required.',
            self::$prefix . '.SaleOrders.SaleOrder.*.CompanyCode.string'   => 'CompanyCode must be a string.',
            self::$prefix . '.SaleOrders.SaleOrder.*.CompanyCode.max'      => 'CompanyCode cannot exceed 255 characters.',

            self::$prefix . '.SaleOrders.SaleOrder.*.WarehouseCode.required' => 'WarehouseCode is required.',
            self::$prefix . '.SaleOrders.SaleOrder.*.WarehouseCode.string'   => 'WarehouseCode must be a string.',
            self::$prefix . '.SaleOrders.SaleOrder.*.WarehouseCode.max'      => 'WarehouseCode cannot exceed 255 characters.',

            self::$prefix . '.SaleOrders.SaleOrder.*.SfOrderType.required' => 'SfOrderType is required.',
            self::$prefix . '.SaleOrders.SaleOrder.*.SfOrderType.in'       => 'SfOrderType must be 10, 20, 30, 40, 50, 90, or 949.',

            self::$prefix . '.SaleOrders.SaleOrder.*.ErpOrder.required' => 'ErpOrder is required.',
            self::$prefix . '.SaleOrders.SaleOrder.*.ErpOrder.string'   => 'ErpOrder must be a string.',
            self::$prefix . '.SaleOrders.SaleOrder.*.ErpOrder.max'      => 'ErpOrder cannot exceed 255 characters.',

            self::$prefix . '.SaleOrders.SaleOrder.*.ShipmentId.required'                                 => 'ShipmentId is required.',
            self::$prefix . '.SaleOrders.SaleOrder.*.ShipmentId.string'                                   => 'ShipmentId must be a string.',
            self::$prefix . '.SaleOrders.SaleOrder.*.ShipmentId.max'                                      => 'ShipmentId cannot exceed 255 characters.',

            // 收件人必选字段错误消息
            self::$prefix . '.SaleOrders.SaleOrder.*.ReceiverCompany.required'                            => 'ReceiverCompany is required.',
            self::$prefix . '.SaleOrders.SaleOrder.*.ReceiverName.required'                               => 'ReceiverName is required.',
            self::$prefix . '.SaleOrders.SaleOrder.*.ReceiverZipCode.required'                            => 'ReceiverZipCode is required.',
            self::$prefix . '.SaleOrders.SaleOrder.*.ReceiverCountry.required'                            => 'ReceiverCountry is required.',
            self::$prefix . '.SaleOrders.SaleOrder.*.ReceiverAddress.required'                            => 'ReceiverAddress is required.',

            // 枚举值错误消息
            self::$prefix . '.SaleOrders.SaleOrder.*.CompleteDelivery.in'                                 => 'CompleteDelivery must be Y or N.',
            self::$prefix . '.SaleOrders.SaleOrder.*.IsInvoice.in'                                        => 'IsInvoice must be Y or N.',
            self::$prefix . '.SaleOrders.SaleOrder.*.Priority.in'                                         => 'Priority must be 1, 2, or 3.',
            self::$prefix . '.SaleOrders.SaleOrder.*.ReturnService.in'                                    => 'ReturnService must be Y or N.',

            // OrderDetails 相关错误消息
            self::$prefix . '.SaleOrders.SaleOrder.*.OrderDetails.array'                                  => 'OrderDetails must be an array.',
            self::$prefix . '.SaleOrders.SaleOrder.*.OrderDetails.OrderDetail.required'                   => 'OrderDetail is required.',
            self::$prefix . '.SaleOrders.SaleOrder.*.OrderDetails.OrderDetail.array'                      => 'OrderDetail must be an array.',

            // OrderDetail 必选字段错误消息
            self::$prefix . '.SaleOrders.SaleOrder.*.OrderDetails.OrderDetail.*.ErpOrderLineNum.required' => 'ErpOrderLineNum is required.',
            self::$prefix . '.SaleOrders.SaleOrder.*.OrderDetails.OrderDetail.*.ErpOrderLineNum.string'   => 'ErpOrderLineNum must be a string.',
            self::$prefix . '.SaleOrders.SaleOrder.*.OrderDetails.OrderDetail.*.ErpOrderLineNum.max'      => 'ErpOrderLineNum cannot exceed 255 characters.',

            self::$prefix . '.SaleOrders.SaleOrder.*.OrderDetails.OrderDetail.*.SkuNo.required' => 'SkuNo is required.',
            self::$prefix . '.SaleOrders.SaleOrder.*.OrderDetails.OrderDetail.*.SkuNo.string'   => 'SkuNo must be a string.',
            self::$prefix . '.SaleOrders.SaleOrder.*.OrderDetails.OrderDetail.*.SkuNo.max'      => 'SkuNo cannot exceed 255 characters.',

            self::$prefix . '.SaleOrders.SaleOrder.*.OrderDetails.OrderDetail.*.ItemQuantity.required' => 'ItemQuantity is required.',
            self::$prefix . '.SaleOrders.SaleOrder.*.OrderDetails.OrderDetail.*.ItemQuantity.numeric'  => 'ItemQuantity must be a number.',

            self::$prefix . '.SaleOrders.SaleOrder.*.OrderDetails.OrderDetail.*.BomAction.in'          => 'BomAction must be Y or N.',
            self::$prefix . '.SaleOrders.SaleOrder.*.OrderDetails.OrderDetail.*.IsPresent.in'          => 'IsPresent must be Y or N.',
            self::$prefix . '.SaleOrders.SaleOrder.*.OrderDetails.OrderDetail.*.IsVirtualProduct.in'   => 'IsVirtualProduct must be Y or N.',
            self::$prefix . '.SaleOrders.SaleOrder.*.OrderDetails.OrderDetail.*.InventoryStatus.in'    => 'InventoryStatus must be 10 or 20.',
        ]);
    }
}
