<?php

namespace App\Http\Requests\SfExpress\CustomerLabelOrdersController;

use App\Http\Requests\SfExpress\CommonRequest;
use Illuminate\Foundation\Http\FormRequest;

// phpcs:ignoreFile
class CustomerLabelOrdersCancelRequest extends FormRequest
{
    use CommonRequest;

    // 默认前缀
    public static string $prefix = "request.Body.DownloadBatchCancelOrderRequest";

    public function rules(): array
    {
        return array_merge(self::$commonRules, [
            // DownloadBatchCancelOrderRequest 基础验证
            self::$prefix                                   => ["required", "array"],
            self::$prefix . ".Orders.Order"                 => ["required", "array"],

            // Order 数组内每个元素字段验证
            self::$prefix . ".Orders.Order.*.CompanyCode"   => ["required", "string", "max:255"],
            self::$prefix . ".Orders.Order.*.WarehouseCode" => ["required", "string", "max:255"],
            self::$prefix . ".Orders.Order.*.OrderCode"     => ["required", "string", "max:255"],
            self::$prefix . ".Orders.Order.*.ErpOrder"      => ["required", "string", "max:255"],
        ]);
    }

    /**
     * 自定义错误消息
     */
    public function messages(): array
    {
        return array_merge(self::$commonMessage, [
            // 基础字段错误消息
            self::$prefix . '.required'                              => 'DownloadBatchCancelOrderRequest is required.',
            self::$prefix . '.array'                                 => 'DownloadBatchCancelOrderRequest must be an array.',
            // Order 相关错误消息
            self::$prefix . '.Orders.Order.required'                 => 'Order is required.',
            self::$prefix . '.Orders.Order.array'                    => 'Order must be an array.',
            // Order 必选字段错误消息（数组每项）
            self::$prefix . '.Orders.Order.*.CompanyCode.required'   => 'CompanyCode is required.',
            self::$prefix . '.Orders.Order.*.CompanyCode.string'     => 'CompanyCode must be a string.',
            self::$prefix . '.Orders.Order.*.CompanyCode.max'        => 'CompanyCode cannot exceed 255 characters.',
            self::$prefix . '.Orders.Order.*.WarehouseCode.required' => 'WarehouseCode is required.',
            self::$prefix . '.Orders.Order.*.WarehouseCode.string'   => 'WarehouseCode must be a string.',
            self::$prefix . '.Orders.Order.*.WarehouseCode.max'      => 'WarehouseCode cannot exceed 255 characters.',
            self::$prefix . '.Orders.Order.*.OrderCode.required'     => 'OrderCode is required.',
            self::$prefix . '.Orders.Order.*.OrderCode.string'       => 'OrderCode must be a string.',
            self::$prefix . '.Orders.Order.*.OrderCode.max'          => 'OrderCode cannot exceed 255 characters.',
            self::$prefix . '.Orders.Order.*.ErpOrder.required'      => 'ErpOrder is required.',
            self::$prefix . '.Orders.Order.*.ErpOrder.string'        => 'ErpOrder must be a string.',
            self::$prefix . '.Orders.Order.*.ErpOrder.max'           => 'ErpOrder cannot exceed 255 characters.',
        ]);
    }
}