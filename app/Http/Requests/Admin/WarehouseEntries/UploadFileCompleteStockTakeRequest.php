<?php

namespace App\Http\Requests\Admin\WarehouseEntries;

use App\Http\Requests\Request;

class UploadFileCompleteStockTakeRequest extends Request
{
    public function rules(): array
    {
        return [
            'file' => [
                'required',
                'file',
                'mimes:xlsx, xls'
            ],
        ];
    }
}
