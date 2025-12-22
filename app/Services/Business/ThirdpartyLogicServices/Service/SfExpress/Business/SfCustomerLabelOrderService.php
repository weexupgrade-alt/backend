<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Business;

use App\Helper;
use App\Http\Controllers\Api\SfExpress\SfExpressController;
use App\Models\SfExpress\SfCommodity;
use App\Models\SfExpress\SfCustomerLabelOrder;
use App\Models\SfExpress\SfUser;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Repository\Abstract\InternalService;
use App\Services\Business\ThirdpartyLogicServices\Repository\Business\CustomerLabelOrderService;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Abstract\SfService;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use App\ShippingOrder;
use Illuminate\Support\Collection;
use App\Exceptions\LogicException;
use Illuminate\Validation\ValidationException;
use Throwable;

class SfCustomerLabelOrderService extends SfService
{
    /**
     * 保存顺丰三方上传带面单订单数据
     *
     * @param  array  $saleOrder
     * @param  int    $userId
     *
     * @return SfCustomerLabelOrder
     * @throws LogicException|Throwable
     */
    public function storeSfCustomerLabelOrder(array $saleOrder, int $userId): SfCustomerLabelOrder
    {
        // 预处理数据，验证数据
        $preData = Helper::arrayKeyToSnake($saleOrder);
        $rules = self::getValidateRules($this->getRules());

        try {
            $validatedData = validator($preData, $rules, $this->getMessages())->validate();
        } catch (ValidationException $e) {
            /** @psalm-suppress InvalidArgument */
            throw new LogicException($e->validator->errors()->first(), SfExpressController::ERROR_VALIDATION_FAILED['code']);
        }

        // 查询这个公司编码是否存在
        $sfUser = SfUser::where('company_code', $validatedData['company_code'])->first();
        if (!$sfUser) {
            /** @psalm-suppress InvalidArgument */
            throw new LogicException(SfExpressController::ERROR_SF_USER_NOT_FOUND['message'], SfExpressController::ERROR_SF_USER_NOT_FOUND['code']);
        }

        // 业务检查
        $this->check($validatedData);

        /** @var CustomerLabelOrderService $service */
        $service = InternalService::getService(InternalService::TYPE_CUSTOMER_LABEL);

        // 构建至美通三方上传带面单订单数据
        $data = $this->buildCustomerLabelOrder($validatedData, $sfUser, $userId);
        // 保存至美通三方上传带面单订单数据
        $bulkOrder = $service::store($data);

        // 构建顺丰抽象层订单数据
        $validatedData = $this->buildSfCustomerLabelOrderData($validatedData, $bulkOrder, $sfUser, $userId);
        // 保存顺丰三方上传数据
        $sfCustomerLabelOrder = new SfCustomerLabelOrder($validatedData);
        $sfCustomerLabelOrder->save();

        return $sfCustomerLabelOrder;
    }

    /**
     * @desc 获取验证规则
     *
     * @return array
     */
    public function getRules(): array
    {
        $rules = [
            'transaction_id'                              => ['required', 'string', 'max:255'],
            'company_code'                                => ['required', 'string', 'max:255'],
            'warehouse_code'                              => ['required', 'string', 'max:255'],
            'sf_order_type'                               => ['required', 'string', 'in:10,20,30,40,50,90,949', 'max:255'],
            'erp_order'                                   => ['required', 'string', 'max:255'],
            'shipment_id'                                 => ['required', 'string', 'max:255'],
            'order_note'                                  => ['nullable', 'string', 'max:512'],
            'package_note'                                => ['nullable', 'string', 'max:255'],
            'trade_order_datetime'                        => ['nullable', 'date'],
            'pay_datetime'                                => ['nullable', 'date'],
            'company_note'                                => ['nullable', 'string', 'max:512'],
            'shop_name'                                   => ['nullable', 'string', 'max:255'],
            'trade_platform'                              => ['nullable', 'string', 'max:255'],
            'trade_order'                                 => ['nullable', 'string', 'max:255'],
            'complete_delivery'                           => ['nullable', 'string', 'in:Y,N', 'max:255'],
            'delivery_requested'                          => ['nullable', 'string', 'max:255'],
            'payment_method'                              => ['nullable', 'string', 'max:255'],
            'freight'                                     => ['nullable', 'numeric'],
            'order_total_amount'                          => ['nullable', 'numeric'],
            'order_discount'                              => ['nullable', 'numeric'],
            'actual_amount'                               => ['nullable', 'numeric'],
            'scheduled_ship_date'                         => ['nullable', 'string', 'max:255'],
            'is_invoice'                                  => ['nullable', 'string', 'max:255'],
            'invoice_content'                             => ['nullable', 'string', 'max:255'],
            'priority'                                    => ['nullable', 'integer', 'min:1'],
            'receiver_to'                                 => ['nullable', 'string', 'max:255'],
            'receiver_company'                            => ['required', 'string', 'max:255'],
            'receiver_name'                               => ['required', 'string', 'max:255'],
            'receiver_email'                              => ['nullable', 'string', 'max:255'],
            'receiver_zip_code'                           => ['required', 'string', 'max:255'],
            'receiver_mobile'                             => ['nullable', 'string', 'max:255'],
            'receiver_phone'                              => ['nullable', 'string', 'max:255'],
            'receiver_country'                            => ['required', 'string', 'max:255'],
            'receiver_province'                           => ['nullable', 'string', 'max:255'],
            'receiver_city'                               => ['nullable', 'string', 'max:255'],
            'receiver_city_code'                          => ['nullable', 'string', 'max:255'],
            'receiver_area'                               => ['nullable', 'string', 'max:255'],
            'receiver_address'                            => ['required', 'string', 'max:512'],
            'sender_company'                              => ['nullable', 'string', 'max:255'],
            'sender_name'                                 => ['nullable', 'string', 'max:255'],
            'sender_email'                                => ['nullable', 'string', 'max:255'],
            'sender_zip_code'                             => ['nullable', 'string', 'max:255'],
            'sender_mobile'                               => ['nullable', 'string', 'max:255'],
            'sender_phone'                                => ['nullable', 'string', 'max:255'],
            'sender_country'                              => ['nullable', 'string', 'max:255'],
            'sender_province'                             => ['nullable', 'string', 'max:255'],
            'sender_city'                                 => ['nullable', 'string', 'max:255'],
            'sender_city_code'                            => ['nullable', 'string', 'max:255'],
            'sender_area'                                 => ['nullable', 'string', 'max:255'],
            'sender_address'                              => ['nullable', 'string', 'max:512'],
            'dept_code'                                   => ['nullable', 'string', 'max:255'],
            'carrier'                                     => ['required', 'string', 'max:255'],
            'carrier_product'                             => ['required', 'string', 'max:255'],
            'waybill_no'                                  => ['required', 'string', 'max:255'],
            'route_numbers'                               => ['nullable', 'string', 'max:255'],
            'payment_of_charge'                           => ['nullable', 'string', 'max:255'],
            'monthly_account'                             => ['nullable', 'string', 'max:255'],
            'payment_district'                            => ['nullable', 'string', 'max:255'],
            'return_service'                              => ['nullable', 'string', 'in:Y,N', 'max:255'],
            'return_tracking'                             => ['nullable', 'string', 'max:255'],
            'msg_security_code'                           => ['nullable', 'string', 'max:255'],
            'carrier_attr1'                               => ['nullable', 'string', 'max:255'],
            'carrier_attr2'                               => ['nullable', 'string', 'max:255'],
            'carrier_attr3'                               => ['nullable', 'string', 'max:255'],
            'delivery_date'                               => ['nullable', 'string', 'max:255'],
            'ident_zno'                                   => ['nullable', 'string', 'max:255'],
            'marker_value'                                => ['nullable', 'string', 'max:255'],
            'customs_type'                                => ['nullable', 'string', 'max:255'],
            'customs_batch'                               => ['nullable', 'string', 'max:255'],
            'customs_no'                                  => ['nullable', 'string', 'max:255'],
            'tax_payment_of_charge'                       => ['nullable', 'string', 'max:255'],
            'tax_account'                                 => ['nullable', 'string', 'max:255'],
            'user_stamp'                                  => ['nullable', 'string', 'max:255'],
            'waybill_no_print_label_url'                  => ['required', 'string', 'max:1024'],
            'waybill_no_print_invoice_url'                => ['nullable', 'string', 'max:1024'],
            'waybill_no_print_size'                       => ['nullable', 'string', 'max:512'],
            'intl_waybill_no'                             => ['nullable', 'string', 'max:512'],
            'erp_order_type'                              => ['nullable', 'string', 'max:512'],
            'shop_id'                                     => ['nullable', 'string', 'max:255'],
            'required_delivery_date'                      => ['nullable', 'string', 'max:255'],
            'buyer_company'                               => ['nullable', 'string', 'max:255'],
            'buyer_name'                                  => ['nullable', 'string', 'max:255'],
            'buyer_card_type'                             => ['nullable', 'string', 'max:255'],
            'buyer_card_no'                               => ['nullable', 'string', 'max:255'],
            'buyer_account_no'                            => ['nullable', 'string', 'max:255'],
            'buyer_email'                                 => ['nullable', 'string', 'max:255'],
            'buyer_zip_code'                              => ['nullable', 'string', 'max:255'],
            'buyer_mobile'                                => ['nullable', 'string', 'max:255'],
            'buyer_phone'                                 => ['nullable', 'string', 'max:255'],
            'buyer_country'                               => ['nullable', 'string', 'max:255'],
            'buyer_province'                              => ['nullable', 'string', 'max:255'],
            'buyer_city'                                  => ['nullable', 'string', 'max:255'],
            'buyer_area'                                  => ['nullable', 'string', 'max:255'],
            'buyer_address'                               => ['nullable', 'string', 'max:512'],
            'order_added_services'                        => ['nullable', 'array'],
            'carrier_added_services'                      => ['nullable', 'array'],
            'order_invoice'                               => ['nullable', 'array'],
            'order_fees'                                  => ['nullable', 'array'],
            'order_parcel_customers'                      => ['nullable', 'array'],
            'order_shop_infos'                            => ['nullable', 'array'],
            'order_details'                               => ['required', 'array'],
            'order_details.OrderDetail'                   => ['required', 'array'],
            'order_details.OrderDetail.*.ErpOrderLineNum' => ['required', 'string', 'max:32'],
            'order_details.OrderDetail.*.SkuNo'           => ['required', 'string', 'max:64'],
            'order_details.OrderDetail.*.ItemName'        => ['nullable', 'string', 'max:255'],
            'order_details.OrderDetail.*.ItemUom'         => ['nullable', 'string', 'max:32'],
            'order_details.OrderDetail.*.ItemQuantity'    => ['required', 'numeric', 'min:1'],
            'order_details.OrderDetail.*.ItemPrice'       => ['nullable', 'numeric'],
        ];

        // 动态添加 user_def1 ~ user_def50
        $userDefRules = [];
        for ($i = 1; $i <= 50; $i++) {
            $userDefRules["user_def$i"] = ['nullable', 'string', 'max:512']; // 用户自定义字段
        }

        return array_merge($rules, $userDefRules);
    }

    /**
     * @desc 获取验证错误消息
     *
     * @return array
     */
    public function getMessages(): array
    {
        $messages = [
            'transaction_id.required'                              => 'TransactionId is required.',
            'transaction_id.string'                                => 'TransactionId must be a string.',
            'transaction_id.max'                                   => 'TransactionId cannot exceed 255 characters.',
            'company_code.required'                                => 'CompanyCode is required.',
            'company_code.string'                                  => 'CompanyCode must be a string.',
            'company_code.max'                                     => 'CompanyCode cannot exceed 255 characters.',
            'warehouse_code.required'                              => 'WarehouseCode is required.',
            'warehouse_code.string'                                => 'WarehouseCode must be a string.',
            'warehouse_code.max'                                   => 'WarehouseCode cannot exceed 255 characters.',
            'sf_order_type.required'                               => 'SfOrderType is required.',
            'sf_order_type.string'                                 => 'SfOrderType must be a string.',
            'sf_order_type.in'                                     => 'SfOrderType must be 10, 20, 30, 40, 50, 90, or 949.',
            'sf_order_type.max'                                    => 'SfOrderType cannot exceed 255 characters.',
            'erp_order.required'                                   => 'ErpOrder is required.',
            'erp_order.string'                                     => 'ErpOrder must be a string.',
            'erp_order.max'                                        => 'ErpOrder cannot exceed 255 characters.',
            'shipment_id.required'                                 => 'ShipmentId is required.',
            'shipment_id.string'                                   => 'ShipmentId must be a string.',
            'shipment_id.max'                                      => 'ShipmentId cannot exceed 255 characters.',
            'receiver_company.required'                            => 'ReceiverCompany is required.',
            'receiver_company.string'                              => 'ReceiverCompany must be a string.',
            'receiver_company.max'                                 => 'ReceiverCompany cannot exceed 255 characters.',
            'receiver_name.required'                               => 'ReceiverName is required.',
            'receiver_name.string'                                 => 'ReceiverName must be a string.',
            'receiver_name.max'                                    => 'ReceiverName cannot exceed 255 characters.',
            'receiver_zip_code.required'                           => 'ReceiverZipCode is required.',
            'receiver_zip_code.string'                             => 'ReceiverZipCode must be a string.',
            'receiver_zip_code.max'                                => 'ReceiverZipCode cannot exceed 255 characters.',
            'receiver_country.required'                            => 'ReceiverCountry is required.',
            'receiver_country.string'                              => 'ReceiverCountry must be a string.',
            'receiver_country.max'                                 => 'ReceiverCountry cannot exceed 255 characters.',
            'receiver_address.required'                            => 'ReceiverAddress is required.',
            'receiver_address.string'                              => 'ReceiverAddress must be a string.',
            'receiver_address.max'                                 => 'ReceiverAddress cannot exceed 512 characters.',
            'carrier.required'                                     => 'Carrier is required.',
            'carrier.string'                                       => 'Carrier must be a string.',
            'carrier.max'                                          => 'Carrier cannot exceed 255 characters.',
            'carrier_product.required'                             => 'CarrierProduct is required.',
            'carrier_product.string'                               => 'CarrierProduct must be a string.',
            'carrier_product.max'                                  => 'CarrierProduct cannot exceed 255 characters.',
            'waybill_no.required'                                  => 'WaybillNo is required.',
            'waybill_no.string'                                    => 'WaybillNo must be a string.',
            'waybill_no.max'                                       => 'WaybillNo cannot exceed 255 characters.',
            'waybill_no_print_label_url.required'                  => 'WaybillNoPrintLabelUrl is required.',
            'waybill_no_print_label_url.string'                    => 'WaybillNoPrintLabelUrl must be a string.',
            'waybill_no_print_label_url.max'                       => 'WaybillNoPrintLabelUrl cannot exceed 1024 characters.',
            'order_details.required'                               => 'OrderDetails is required.',
            'order_details.array'                                  => 'OrderDetails must be an array.',
            'order_details.OrderDetail.required'                   => 'OrderDetail is required.',
            'order_details.OrderDetail.array'                      => 'OrderDetail must be an array.',
            'order_details.OrderDetail.*.ErpOrderLineNum.required' => 'ErpOrderLineNum is required.',
            'order_details.OrderDetail.*.ErpOrderLineNum.string'   => 'ErpOrderLineNum must be a string.',
            'order_details.OrderDetail.*.ErpOrderLineNum.max'      => 'ErpOrderLineNum cannot exceed 32 characters.',
            'order_details.OrderDetail.*.SkuNo.required'           => 'SkuNo is required.',
            'order_details.OrderDetail.*.SkuNo.string'             => 'SkuNo must be a string.',
            'order_details.OrderDetail.*.SkuNo.max'                => 'SkuNo cannot exceed 64 characters.',
            'order_details.OrderDetail.*.ItemQuantity.required'    => 'ItemQuantity is required.',
            'order_details.OrderDetail.*.ItemQuantity.numeric'     => 'ItemQuantity must be a number.',
            'order_details.OrderDetail.*.ItemQuantity.min'         => 'ItemQuantity must be at least 1.',
            'order_note.string'                                    => 'OrderNote must be a string.',
            'order_note.max'                                       => 'OrderNote cannot exceed 512 characters.',
            'package_note.string'                                  => 'PackageNote must be a string.',
            'package_note.max'                                     => 'PackageNote cannot exceed 255 characters.',
            'trade_order_datetime.date'                            => 'TradeOrderDateTime must be a valid date.',
            'pay_datetime.date'                                    => 'PayDateTime must be a valid date.',
            'company_note.string'                                  => 'CompanyNote must be a string.',
            'company_note.max'                                     => 'CompanyNote cannot exceed 512 characters.',
            'shop_name.string'                                     => 'ShopName must be a string.',
            'shop_name.max'                                        => 'ShopName cannot exceed 255 characters.',
            'trade_platform.string'                                => 'TradePlatform must be a string.',
            'trade_platform.max'                                   => 'TradePlatform cannot exceed 255 characters.',
            'trade_order.string'                                   => 'TradeOrder must be a string.',
            'trade_order.max'                                      => 'TradeOrder cannot exceed 255 characters.',
            'complete_delivery.string'                             => 'CompleteDelivery must be a string.',
            'complete_delivery.in'                                 => 'CompleteDelivery must be Y or N.',
            'complete_delivery.max'                                => 'CompleteDelivery cannot exceed 255 characters.',
            'delivery_requested.string'                            => 'DeliveryRequested must be a string.',
            'delivery_requested.max'                               => 'DeliveryRequested cannot exceed 255 characters.',
            'payment_method.string'                                => 'PaymentMethod must be a string.',
            'payment_method.max'                                   => 'PaymentMethod cannot exceed 255 characters.',
            'freight.numeric'                                      => 'Freight must be a number.',
            'order_total_amount.numeric'                           => 'OrderTotalAmount must be a number.',
            'order_discount.numeric'                               => 'OrderDiscount must be a number.',
            'actual_amount.numeric'                                => 'ActualAmount must be a number.',
            'scheduled_ship_date.string'                           => 'ScheduledShipDate must be a string.',
            'scheduled_ship_date.max'                              => 'ScheduledShipDate cannot exceed 255 characters.',
            'is_invoice.string'                                    => 'IsInvoice must be a string.',
            'is_invoice.max'                                       => 'IsInvoice cannot exceed 255 characters.',
            'invoice_content.string'                               => 'InvoiceContent must be a string.',
            'invoice_content.max'                                  => 'InvoiceContent cannot exceed 255 characters.',
            'priority.integer'                                     => 'Priority must be an integer.',
            'priority.min'                                         => 'Priority must be at least 1.',
            'receiver_to.string'                                   => 'ReceiverTo must be a string.',
            'receiver_to.max'                                      => 'ReceiverTo cannot exceed 255 characters.',
            'receiver_email.string'                                => 'ReceiverEmail must be a string.',
            'receiver_email.max'                                   => 'ReceiverEmail cannot exceed 255 characters.',
            'receiver_mobile.string'                               => 'ReceiverMobile must be a string.',
            'receiver_mobile.max'                                  => 'ReceiverMobile cannot exceed 255 characters.',
            'receiver_phone.string'                                => 'ReceiverPhone must be a string.',
            'receiver_phone.max'                                   => 'ReceiverPhone cannot exceed 255 characters.',
            'receiver_province.string'                             => 'ReceiverProvince must be a string.',
            'receiver_province.max'                                => 'ReceiverProvince cannot exceed 255 characters.',
            'receiver_city.string'                                 => 'ReceiverCity must be a string.',
            'receiver_city.max'                                    => 'ReceiverCity cannot exceed 255 characters.',
            'receiver_city_code.string'                            => 'ReceiverCityCode must be a string.',
            'receiver_city_code.max'                               => 'ReceiverCityCode cannot exceed 255 characters.',
            'receiver_area.string'                                 => 'ReceiverArea must be a string.',
            'receiver_area.max'                                    => 'ReceiverArea cannot exceed 255 characters.',
            'sender_company.string'                                => 'SenderCompany must be a string.',
            'sender_company.max'                                   => 'SenderCompany cannot exceed 255 characters.',
            'sender_name.string'                                   => 'SenderName must be a string.',
            'sender_name.max'                                      => 'SenderName cannot exceed 255 characters.',
            'sender_email.string'                                  => 'SenderEmail must be a string.',
            'sender_email.max'                                     => 'SenderEmail cannot exceed 255 characters.',
            'sender_zip_code.string'                               => 'SenderZipCode must be a string.',
            'sender_zip_code.max'                                  => 'SenderZipCode cannot exceed 255 characters.',
            'sender_mobile.string'                                 => 'SenderMobile must be a string.',
            'sender_mobile.max'                                    => 'SenderMobile cannot exceed 255 characters.',
            'sender_phone.string'                                  => 'SenderPhone must be a string.',
            'sender_phone.max'                                     => 'SenderPhone cannot exceed 255 characters.',
            'sender_country.string'                                => 'SenderCountry must be a string.',
            'sender_country.max'                                   => 'SenderCountry cannot exceed 255 characters.',
            'sender_province.string'                               => 'SenderProvince must be a string.',
            'sender_province.max'                                  => 'SenderProvince cannot exceed 255 characters.',
            'sender_city.string'                                   => 'SenderCity must be a string.',
            'sender_city.max'                                      => 'SenderCity cannot exceed 255 characters.',
            'sender_city_code.string'                              => 'SenderCityCode must be a string.',
            'sender_city_code.max'                                 => 'SenderCityCode cannot exceed 255 characters.',
            'sender_area.string'                                   => 'SenderArea must be a string.',
            'sender_area.max'                                      => 'SenderArea cannot exceed 255 characters.',
            'sender_address.string'                                => 'SenderAddress must be a string.',
            'sender_address.max'                                   => 'SenderAddress cannot exceed 512 characters.',
            'dept_code.string'                                     => 'DeptCode must be a string.',
            'dept_code.max'                                        => 'DeptCode cannot exceed 255 characters.',
            'route_numbers.string'                                 => 'RouteNumbers must be a string.',
            'route_numbers.max'                                    => 'RouteNumbers cannot exceed 255 characters.',
            'payment_of_charge.string'                             => 'PaymentOfCharge must be a string.',
            'payment_of_charge.max'                                => 'PaymentOfCharge cannot exceed 255 characters.',
            'monthly_account.string'                               => 'MonthlyAccount must be a string.',
            'monthly_account.max'                                  => 'MonthlyAccount cannot exceed 255 characters.',
            'payment_district.string'                              => 'PaymentDistrict must be a string.',
            'payment_district.max'                                 => 'PaymentDistrict cannot exceed 255 characters.',
            'return_service.string'                                => 'ReturnService must be a string.',
            'return_service.in'                                    => 'ReturnService must be Y or N.',
            'return_service.max'                                   => 'ReturnService cannot exceed 255 characters.',
            'return_tracking.string'                               => 'ReturnTracking must be a string.',
            'return_tracking.max'                                  => 'ReturnTracking cannot exceed 255 characters.',
            'msg_security_code.string'                             => 'MsgSecurityCode must be a string.',
            'msg_security_code.max'                                => 'MsgSecurityCode cannot exceed 255 characters.',
            'carrier_attr1.string'                                 => 'CarrierAttr1 must be a string.',
            'carrier_attr1.max'                                    => 'CarrierAttr1 cannot exceed 255 characters.',
            'carrier_attr2.string'                                 => 'CarrierAttr2 must be a string.',
            'carrier_attr2.max'                                    => 'CarrierAttr2 cannot exceed 255 characters.',
            'carrier_attr3.string'                                 => 'CarrierAttr3 must be a string.',
            'carrier_attr3.max'                                    => 'CarrierAttr3 cannot exceed 255 characters.',
            'delivery_date.string'                                 => 'DeliveryDate must be a string.',
            'delivery_date.max'                                    => 'DeliveryDate cannot exceed 255 characters.',
            'ident_zno.string'                                     => 'IdentZno must be a string.',
            'ident_zno.max'                                        => 'IdentZno cannot exceed 255 characters.',
            'marker_value.string'                                  => 'MarkerValue must be a string.',
            'marker_value.max'                                     => 'MarkerValue cannot exceed 255 characters.',
            'customs_type.string'                                  => 'CustomsType must be a string.',
            'customs_type.max'                                     => 'CustomsType cannot exceed 255 characters.',
            'customs_batch.string'                                 => 'CustomsBatch must be a string.',
            'customs_batch.max'                                    => 'CustomsBatch cannot exceed 255 characters.',
            'customs_no.string'                                    => 'CustomsNo must be a string.',
            'customs_no.max'                                       => 'CustomsNo cannot exceed 255 characters.',
            'tax_payment_of_charge.string'                         => 'TaxPaymentOfCharge must be a string.',
            'tax_payment_of_charge.max'                            => 'TaxPaymentOfCharge cannot exceed 255 characters.',
            'tax_account.string'                                   => 'TaxAccount must be a string.',
            'tax_account.max'                                      => 'TaxAccount cannot exceed 255 characters.',
            'user_stamp.string'                                    => 'UserStamp must be a string.',
            'user_stamp.max'                                       => 'UserStamp cannot exceed 255 characters.',
            'waybill_no_print_invoice_url.string'                  => 'WaybillNoPrintInvoiceUrl must be a string.',
            'waybill_no_print_invoice_url.max'                     => 'WaybillNoPrintInvoiceUrl cannot exceed 1024 characters.',
            'waybill_no_print_size.string'                         => 'WaybillNoPrintSize must be a string.',
            'waybill_no_print_size.max'                            => 'WaybillNoPrintSize cannot exceed 512 characters.',
            'intl_waybill_no.string'                               => 'IntlWaybillNo must be a string.',
            'intl_waybill_no.max'                                  => 'IntlWaybillNo cannot exceed 512 characters.',
            'erp_order_type.string'                                => 'ErpOrderType must be a string.',
            'erp_order_type.max'                                   => 'ErpOrderType cannot exceed 512 characters.',
            'shop_id.string'                                       => 'ShopId must be a string.',
            'shop_id.max'                                          => 'ShopId cannot exceed 255 characters.',
            'required_delivery_date.string'                        => 'RequiredDeliveryDate must be a string.',
            'required_delivery_date.max'                           => 'RequiredDeliveryDate cannot exceed 255 characters.',
            'buyer_company.string'                                 => 'BuyerCompany must be a string.',
            'buyer_company.max'                                    => 'BuyerCompany cannot exceed 255 characters.',
            'buyer_name.string'                                    => 'BuyerName must be a string.',
            'buyer_name.max'                                       => 'BuyerName cannot exceed 255 characters.',
            'buyer_card_type.string'                               => 'BuyerCardType must be a string.',
            'buyer_card_type.max'                                  => 'BuyerCardType cannot exceed 255 characters.',
            'buyer_card_no.string'                                 => 'BuyerCardNo must be a string.',
            'buyer_card_no.max'                                    => 'BuyerCardNo cannot exceed 255 characters.',
            'buyer_account_no.string'                              => 'BuyerAccountNo must be a string.',
            'buyer_account_no.max'                                 => 'BuyerAccountNo cannot exceed 255 characters.',
            'buyer_email.string'                                   => 'BuyerEmail must be a string.',
            'buyer_email.max'                                      => 'BuyerEmail cannot exceed 255 characters.',
            'buyer_zip_code.string'                                => 'BuyerZipCode must be a string.',
            'buyer_zip_code.max'                                   => 'BuyerZipCode cannot exceed 255 characters.',
            'buyer_mobile.string'                                  => 'BuyerMobile must be a string.',
            'buyer_mobile.max'                                     => 'BuyerMobile cannot exceed 255 characters.',
            'buyer_phone.string'                                   => 'BuyerPhone must be a string.',
            'buyer_phone.max'                                      => 'BuyerPhone cannot exceed 255 characters.',
            'buyer_country.string'                                 => 'BuyerCountry must be a string.',
            'buyer_country.max'                                    => 'BuyerCountry cannot exceed 255 characters.',
            'buyer_province.string'                                => 'BuyerProvince must be a string.',
            'buyer_province.max'                                   => 'BuyerProvince cannot exceed 255 characters.',
            'buyer_city.string'                                    => 'BuyerCity must be a string.',
            'buyer_city.max'                                       => 'BuyerCity cannot exceed 255 characters.',
            'buyer_area.string'                                    => 'BuyerArea must be a string.',
            'buyer_area.max'                                       => 'BuyerArea cannot exceed 255 characters.',
            'buyer_address.string'                                 => 'BuyerAddress must be a string.',
            'buyer_address.max'                                    => 'BuyerAddress cannot exceed 512 characters.',
            'order_added_services.array'                           => 'OrderAddedServices must be an array.',
            'carrier_added_services.array'                         => 'CarrierAddedServices must be an array.',
            'order_invoice.array'                                  => 'OrderInvoice must be an array.',
            'order_fees.array'                                     => 'OrderFees must be an array.',
            'order_parcel_customers.array'                         => 'OrderParcelCustomers must be an array.',
            'order_shop_infos.array'                               => 'OrderShopInfos must be an array.',
            'order_details.OrderDetail.*.ItemName.string'          => 'ItemName must be a string.',
            'order_details.OrderDetail.*.ItemName.max'             => 'ItemName cannot exceed 255 characters.',
            'order_details.OrderDetail.*.ItemUom.string'           => 'ItemUom must be a string.',
            'order_details.OrderDetail.*.ItemUom.max'              => 'ItemUom cannot exceed 32 characters.',
            'order_details.OrderDetail.*.ItemPrice.numeric'        => 'ItemPrice must be a number.',
        ];

        // 动态添加 user_def1 ~ user_def50 的错误消息
        $userDefMessages = [];
        for ($i = 1; $i <= 50; $i++) {
            $userDefMessages["user_def$i.string"] = "UserDef$i must be a string.";
            $userDefMessages["user_def$i.max"] = "UserDef$i cannot exceed 512 characters.";
        }

        return array_merge($messages, $userDefMessages);
    }

    /**
     * 业务检查
     *
     * @param  array  $validatedData
     *
     * @throws LogicException
     * @throws Throwable
     */
    private function check(array $validatedData): void
    {
        // 重复下单检测是否已经创建过订单  保证幂等性 重试的时候，transaction_id 不会变化 以shipment_id为准
        $sfCustomerLabelOrder = SfCustomerLabelOrder::where([
            'shipment_id' => $validatedData['shipment_id']
        ])->exists();
        if ($sfCustomerLabelOrder) {
            /** @psalm-suppress InvalidArgument */
            throw new LogicException(SfExpressController::ERROR_ORDER_ALREADY_EXISTS['message'], SfExpressController::ERROR_ORDER_ALREADY_EXISTS['code']);
        }

        // 检查相同订单号是不是已经被取消过
        $canceledSfCustomerLabelOrder = SfCustomerLabelOrder::onlyTrashed()->where([
            'shipment_id' => $validatedData['shipment_id']
        ])->exists();
        if ($canceledSfCustomerLabelOrder) {
            /** @psalm-suppress InvalidArgument */
            throw new LogicException(SfExpressController::ERROR_ORDER_ALREADY_CANCELED['message'], SfExpressController::ERROR_ORDER_ALREADY_CANCELED['code']);
        }

        // 检查仓库是否支持
        if (!SfTools::checkSupportWarehouseCode(SfTools::mapWarehouseCode($validatedData['warehouse_code']))) {
            /** @psalm-suppress InvalidArgument */
            throw new LogicException(SfExpressController::ERROR_WAREHOUSE_CODE_NOT_SUPPORTED['message'], SfExpressController::ERROR_WAREHOUSE_CODE_NOT_SUPPORTED['code']);
        }

        // 检查物流渠道是否支持 顺丰这边同意会传 carrier & carrier_product 字段
        // if ($validatedData['carrier_product'] && !SfTools::checkBulkSupportLogisticsProduct(SfTools::mapWarehouseCode($validatedData['warehouse_code']), $validatedData['carrier_product'])) {
        //     /** @psalm-suppress InvalidArgument */
        //     throw new LogicException(SfExpressController::ERROR_CARRIER_NOT_SUPPORTED['message'], SfExpressController::ERROR_CARRIER_NOT_SUPPORTED['code']);
        // }
    }

    /**
     * @desc 构建至美通三方上传带面单订单数据
     *
     * @param  array   $validatedData
     * @param  SfUser  $sfUser
     * @param  int     $userId
     *
     * @return array
     * @throws LogicException
     * @throws Throwable
     */
    private function buildCustomerLabelOrder(array $validatedData, SfUser $sfUser, int $userId): array
    {
        $warehouseId = SfTools::getWarehouse($validatedData['warehouse_code'])->id;
        $type = ShippingOrder::TYPE_CUSTOMER_LABEL;
        $isTransport = false;

        // 参考号非必填，这里写顺丰的订单号
        $refNo = $validatedData['erp_order'];
        $deliveries = [
            'reference_1' => 'sf_order_' . $validatedData['erp_order']
        ];

        // 拿出顺丰订单中的订单明细
        $orderDetails = $validatedData['order_details']['OrderDetail'] ?? [];

        // 提取顺丰订单明细中所有的SkuNo
        $allSkus = collect($orderDetails)->pluck('SkuNo')->unique()->toArray();

        // 如果有不存在的SkuNo报错
        $existingSkus = SfCommodity::whereIn('sku_no', $allSkus)->where('sf_user_id', $sfUser->id)->get();
        $missingSkus = array_diff($allSkus, $existingSkus->pluck('sku_no')->toArray());
        if (!empty($missingSkus)) {
            /** @psalm-suppress InvalidArgument */
            throw new LogicException(SfExpressController::ERROR_SF_SKU_NOT_FOUND['message'] . implode(', ', $missingSkus), SfExpressController::ERROR_SF_SKU_NOT_FOUND['code']);
        }

        // 按 SkuNo 聚合数量，并映射为至美通商品ID + 数量
        $items = $this->getItems($orderDetails, $existingSkus);

        // 获取一下顺丰的面单图片
        $labelImageBase64 = SfTools::getSfLabelImageBase64($validatedData['waybill_no_print_label_url']);

        $boxes = [
            [
                "_id"                => $validatedData['transaction_id'],
                'items'              => $items,
                'label_image_base64' => $labelImageBase64,
                'tracking_no'        => $validatedData['waybill_no'],
            ]
        ];

        return [
            'warehouse_id' => $warehouseId,
            'order_type'   => $type,
            'is_transport' => $isTransport,
            'user_id'      => $userId,
            'ref_no'       => $refNo,
            'deliveries'   => $deliveries,
            'boxes'        => $boxes
        ];
    }

    /**
     * 按 SkuNo 聚合数量，并映射为系统商品ID + 数量
     *
     * @param  array       $orderDetails
     * @param  Collection  $existingSkus
     *
     * @return array
     */
    protected function getItems(array $orderDetails, Collection $existingSkus): array
    {
        // sku => SfCommodity
        $sfCommodityMap = collect($existingSkus)->keyBy('sku_no');

        // 转换函数：将原始数量校验并转为正整数
        $toIntQty = function ($rawQty): int {
            $numQty = is_numeric($rawQty) ? (float)$rawQty : 0.0;
            if (fmod($numQty, 1.0) != 0.0) {
                /** @psalm-suppress InvalidArgument */
                throw new LogicException(SfExpressController::ERROR_ITEM_QUANTITY_INVALID['message'], SfExpressController::ERROR_ITEM_QUANTITY_INVALID['code']);
            }
            // 已在上方确保 $numQty 为整数值，因此无需 round，直接强转为 int
            $intQty = (int)$numQty;
            if ($intQty <= 0) {
                /** @psalm-suppress InvalidArgument */
                throw new LogicException(SfExpressController::ERROR_ITEM_QUANTITY_NOT_POSITIVE['message'], SfExpressController::ERROR_ITEM_QUANTITY_NOT_POSITIVE['code']);
            }
            return $intQty;
        };

        // 链式 + 箭头函数：按 SkuNo 聚合为整数数量
        return collect($orderDetails)
            ->groupBy('SkuNo')
            ->map(fn($rows, $sku) => [
                'SkuNo' => $sku,
                'Qty'   => (int)collect($rows)->reduce(fn($carry, $row) => $carry + $toIntQty($row['ItemQuantity'] ?? 0), 0),
            ])->map(fn($g) => [
                'id'    => $sfCommodityMap->get($g['SkuNo'])->commodity_id,
                'count' => (int)$g['Qty'],
            ])->values()->toArray();
    }

    /**
     * @desc 构建顺丰抽象层订单数据
     *
     * @param  array               $validatedData
     * @param  OutboundOrder|null  $bulkOrder
     * @param  SfUser              $sfUser
     * @param  int                 $userId
     *
     * @return array
     */
    private function buildSfCustomerLabelOrderData(array $validatedData, ?OutboundOrder $bulkOrder, SfUser $sfUser, int $userId): array
    {
        // 将顺丰抽象成数据中的 user_def1 ~ user_def50 提取到一个单独的数组中
        $userDefs = [];
        for ($i = 1; $i <= 50; $i++) {
            $key = "user_def$i";
            if (isset($validatedData[$key])) {
                $userDefs[$key] = $validatedData[$key];
                unset($validatedData[$key]); // 从主数据中移除
            }
        }

        // 特殊处理 decimal 字段 顺丰这边有可能传的是 空字符串
        $validatedData = $this->handleDecimalField($validatedData);

        // 关联至美通三方上传带面单订单数据和顺丰抽象层订单数据
        $validatedData['outbound_order_id'] = $bulkOrder->id;
        $validatedData['user_defs'] = $userDefs;
        // 归属的顺丰用户ID应来自 company_code 匹配到的 SfUser
        $validatedData['sf_user_id'] = $sfUser->id;
        // 归属的系统用户ID
        $validatedData['user_id'] = $userId;

        return $validatedData;
    }


    /**
     * 处理顺丰的 decimal 字段，空字符串转为 0
     *
     * @param  array  $validatedData
     *
     * @return array
     */
    private function handleDecimalField(array $validatedData): array
    {
        $decimalFields = [
            'freight',
            'order_total_amount',
            'order_discount',
            'actual_amount'
        ];

        foreach ($decimalFields as $field) {
            if (isset($validatedData[$field]) && empty($validatedData[$field])) {
                $validatedData[$field] = 0;
            }
        }

        return $validatedData;
    }
}
