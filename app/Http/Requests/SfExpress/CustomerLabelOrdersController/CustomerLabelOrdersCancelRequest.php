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
            self::$prefix                          => ["required", "array"],
            self::$prefix . ".Order"               => ["required", "array"],

            // Order 字段验证
            self::$prefix . ".Order.CompanyCode"   => ["required", "string", "max:255"],
            self::$prefix . ".Order.WarehouseCode" => ["required", "string", "max:255"],
            self::$prefix . ".Order.OrderCode"     => ["required", "string", "max:255"],
            self::$prefix . ".Order.ErpOrder"      => ["required", "string", "max:255"],
        ]);
    }

    /**
     * 自定义错误消息
     */
    public function messages(): array
    {
        return array_merge(self::$commonMessage, [
            // 基础字段错误消息
            self::$prefix . '.required'                     => 'DownloadBatchCancelOrderRequest is required.',
            self::$prefix . '.array'                        => 'DownloadBatchCancelOrderRequest must be an array.',
            // Order 相关错误消息
            self::$prefix . '.Order.required'               => 'Order is required.',
            self::$prefix . '.Order.array'                  => 'Order must be an array.',
            // Order 必选字段错误消息
            self::$prefix . '.Order.CompanyCode.required'   => 'CompanyCode is required.',
            self::$prefix . '.Order.CompanyCode.string'     => 'CompanyCode must be a string.',
            self::$prefix . '.Order.CompanyCode.max'        => 'CompanyCode cannot exceed 255 characters.',
            self::$prefix . '.Order.WarehouseCode.required' => 'WarehouseCode is required.',
            self::$prefix . '.Order.WarehouseCode.string'   => 'WarehouseCode must be a string.',
            self::$prefix . '.Order.WarehouseCode.max'      => 'WarehouseCode cannot exceed 255 characters.',
            self::$prefix . '.Order.OrderCode.required'     => 'OrderCode is required.',
            self::$prefix . '.Order.OrderCode.string'       => 'OrderCode must be a string.',
            self::$prefix . '.Order.OrderCode.max'          => 'OrderCode cannot exceed 255 characters.',
            self::$prefix . '.Order.ErpOrder.required'      => 'ErpOrder is required.',
            self::$prefix . '.Order.ErpOrder.string'        => 'ErpOrder must be a string.',
            self::$prefix . '.Order.ErpOrder.max'           => 'ErpOrder cannot exceed 255 characters.',
        ]);
    }
}