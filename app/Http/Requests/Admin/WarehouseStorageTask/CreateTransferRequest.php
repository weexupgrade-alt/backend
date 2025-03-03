<?php

namespace App\Http\Requests\Admin\WarehouseStorageTask;

use Illuminate\Foundation\Http\FormRequest;

class CreateTransferRequest extends FormRequest
{
    public function rules()
    {
        return [
            'ids' => [
                'required',
                function ($attribute, $value, $fail) {
                    $ids = explode(',', $value);
                    $idsFilter = array_filter($ids, function ($id) {
                        return is_numeric($id);
                    });
                    if (count($idsFilter) !== count($ids)) {
                        $fail('ids 格式错误');
                    }
                }
            ]
        ];
    }
}
