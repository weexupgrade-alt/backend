<?php

namespace App\Http\Requests\Admin\HybridPicking\HybridPickingOrderJobsController;

use Illuminate\Foundation\Http\FormRequest;

class HybridPickingScanOrderReqeust extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'query' => 'required|alpha_dash',
        ];
    }

    public function messages()
    {
        return [
            'query.required' => '请输入查询条码或料箱格编号',
            'query.alpha_dash' => '输入的查询字符格式不正确',
        ];
    }
}
