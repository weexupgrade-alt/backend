<?php

namespace App\Http\Requests\SfExpress\UsersController;

use Illuminate\Foundation\Http\FormRequest;

class UsersControllerRequest extends FormRequest
{
    public function rules(): array
    {
        $maxLength = 'max:255';

        return [
            // companyCode 货主编码
            'companyCode' => ['required', 'string', $maxLength],
            // warehouseCode 仓库编码
            'warehouseCode' => ['required', 'string', $maxLength],
            // operatorType 操作类型 create 新增 delete 删除
            'operatorType' => ['required', 'string', $maxLength, 'in:create,delete'],
        ];
    }

    /**
     * 自定义错误消息
     */
    public function messages(): array
    {
        return [
            'companyCode.required'   => 'Please enter the company code',
            'companyCode.string'     => 'Company code must be a string',
            'companyCode.max'        => 'Company code must be less than 255 characters',
            'warehouseCode.required' => 'Please enter the warehouse code',
            'warehouseCode.string'   => 'Warehouse code must be a string',
            'warehouseCode.max'      => 'Warehouse code must be less than 255 characters',
            'operatorType.required'  => 'Please enter the operation type',
            'operatorType.in'        => 'Operation type must be either create or delete',
            'operatorType.string'    => 'Operation type must be a string',
            'operatorType.max'       => 'Operation type must be less than 255 characters',
        ];
    }
}
