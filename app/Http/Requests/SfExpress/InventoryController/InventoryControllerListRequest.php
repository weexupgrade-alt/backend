<?php

namespace App\Http\Requests\SfExpress\InventoryController;

use App\Http\Requests\SfExpress\CommonRequest;
use Illuminate\Foundation\Http\FormRequest;

// phpcs:ignoreFile
class InventoryControllerListRequest extends FormRequest
{
    use CommonRequest;

    public const SEARCH_TYPE_SKU = '1';// SKU聚合查询

    public const SEARCH_TYPE_BATCH = '2';// 批次聚合查询

    public function rules(): array
    {
        return [
            'currentPage'         => ['required', 'integer', 'min:1'],// 当前页码
            'pageSize'            => ['required', 'integer', 'max:50'],// 每页数量
            'param'               => ['required', 'array'],// 参数
            'param.companyCode'   => ['required', 'string', 'max:255'],// 货主编码
            'param.warehouseCode' => ['required', 'string', 'max:255'],// 仓库编码
            'param.invRecDate'    => ['nullable', 'string'],// todo 入库日期(上架日期) 暂定批次查询可用
            'param.searchType'    => ['required', 'in:' . self::SEARCH_TYPE_SKU . ',' . self::SEARCH_TYPE_BATCH],// 查询类型
            'param.itemCode'      => ['nullable', 'string', 'max:255'],// 商品SKU
        ];
    }

    /**
     * 自定义错误消息
     */
    public function messages(): array
    {
        return [
            'currentPage.required'         => 'Current page is required',
            'currentPage.integer'          => 'Current page must be an integer',
            'currentPage.min'              => 'Current page must be at least 1',
            'pageSize.required'            => 'Page size is required',
            'pageSize.integer'             => 'Page size must be an integer',
            'pageSize.max'                 => 'Page size must not exceed 50',
            'param.required'               => 'Parameter is required',
            'param.array'                  => 'Parameter format is incorrect',
            'param.companyCode.required'   => 'Company code is required',
            'param.companyCode.string'     => 'Company code format is incorrect',
            'param.companyCode.max'        => 'Company code must not exceed 255 characters',
            'param.warehouseCode.required' => 'Warehouse code is required',
            'param.warehouseCode.string'   => 'Warehouse code format is incorrect',
            'param.warehouseCode.max'      => 'Warehouse code must not exceed 255 characters',
            'param.invRecDate.date'        => 'Inventory receipt date format is incorrect',
            'param.searchType.required'    => 'Search type is required',
            'param.searchType.in'          => 'Search type is invalid',
            'param.itemCode.string'        => 'Item SKU format is incorrect',
            'param.itemCode.max'           => 'Item SKU must not exceed 255 characters',
        ];
    }
}
