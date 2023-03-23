<?php
namespace App\Http\Requests\Admin\Users;

use App\Services\UserPanel\UserPanelService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TakeDiscountsTransferRequest extends FormRequest
{
    public function rules() :array
    {
        return [
            'name' => [
                'required',
                Rule::in(UserPanelService::GetUserPanelNameList()),
            ],
            'warehouse_id' => [
                'integer',
                'min:0',  // 检验最小为0
            ],
            'mode' => [
                'string',
                Rule::in(UserPanelService::GetUserPanelModeList()),
            ],
            'product_type' => [
                'string',
                Rule::in(UserPanelService::GetUserPanelProductTypeList()),
            ],
        ];
    }
}
