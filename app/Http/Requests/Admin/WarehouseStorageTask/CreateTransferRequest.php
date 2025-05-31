<?php

namespace App\Http\Requests\Admin\WarehouseStorageTask;

use App\Helper;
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
                        $fail(Helper::trans('warehouse-storage-task.create-transfer.ids-format-error'));
                    }
                }
            ]
        ];
    }
}
