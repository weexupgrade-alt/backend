<?php

namespace App\Http\Requests\Admin\WarehouseEntries;

use Illuminate\Foundation\Http\FormRequest;

class UploadFileCompleteStockTakeRequest extends FormRequest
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
