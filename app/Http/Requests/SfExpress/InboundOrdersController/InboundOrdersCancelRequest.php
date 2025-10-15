<?php

namespace App\Http\Requests\SfExpress\InboundOrdersController;

use App\Http\Requests\SfExpress\CommonRequest;
use Illuminate\Foundation\Http\FormRequest;

// phpcs:ignoreFile
class InboundOrdersCancelRequest extends FormRequest
{
    use CommonRequest;

    // 默认前缀
    public static string $prefix = "request.Body.DownloadCancelReceiptRequest";

    public function rules(): array
    {
        return array_merge(self::$commonRules, [
            // DownloadCancelReceiptRequest 基础验证
            self::$prefix                            => ["required", "array"],
            self::$prefix . ".Receipt"               => ["required", "array"],
            // Receipt 字段验证
            self::$prefix . ".Receipt.CompanyCode"   => ["required", "string", "max:255"],
            self::$prefix . ".Receipt.WarehouseCode" => ["required", "string", "max:255"],
            self::$prefix . ".Receipt.OrderCode"     => ["required", "string", "max:255"],
            self::$prefix . ".Receipt.ErpOrder"      => ["required", "string", "max:255"],
        ]);
    }

    /**
     * 自定义错误消息
     */
    public function messages(): array
    {
        return array_merge(self::$commonMessage, [
            // 基础字段错误消息
            self::$prefix . '.required'                       => 'DownloadCancelReceiptRequest is required.',
            self::$prefix . '.array'                          => 'DownloadCancelReceiptRequest must be an array.',
            // Receipt 相关错误消息
            self::$prefix . '.Receipt.required'               => 'Receipt is required.',
            self::$prefix . '.Receipt.array'                  => 'Receipt must be an array.',
            // Receipt 必选字段错误消息
            self::$prefix . '.Receipt.CompanyCode.required'   => 'CompanyCode is required.',
            self::$prefix . '.Receipt.CompanyCode.string'     => 'CompanyCode must be a string.',
            self::$prefix . '.Receipt.CompanyCode.max'        => 'CompanyCode cannot exceed 255 characters.',
            self::$prefix . '.Receipt.WarehouseCode.required' => 'WarehouseCode is required.',
            self::$prefix . '.Receipt.WarehouseCode.string'   => 'WarehouseCode must be a string.',
            self::$prefix . '.Receipt.WarehouseCode.max'      => 'WarehouseCode cannot exceed 255 characters.',
            self::$prefix . '.Receipt.OrderCode.required'     => 'OrderCode is required.',
            self::$prefix . '.Receipt.OrderCode.string'       => 'OrderCode must be a string.',
            self::$prefix . '.Receipt.OrderCode.max'          => 'OrderCode cannot exceed 255 characters.',
            self::$prefix . '.Receipt.ErpOrder.required'      => 'ErpOrder is required.',
            self::$prefix . '.Receipt.ErpOrder.string'        => 'ErpOrder must be a string.',
            self::$prefix . '.Receipt.ErpOrder.max'           => 'ErpOrder cannot exceed 255 characters.',
        ]);
    }
}
