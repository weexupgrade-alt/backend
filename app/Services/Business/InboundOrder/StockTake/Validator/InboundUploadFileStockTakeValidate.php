<?php

namespace App\Services\Business\InboundOrder\StockTake\Validator;

class InboundUploadFileStockTakeValidate
{
    public static function rules(): array
    {
        return [
            'file' => [
                'required',
                'file',
                'mimes:xlsx, xls'
            ],
        ];
    }

    public static function messages(): array
    {
        return [
            'file.required' => 'File is required',
            'file.file' => 'File is not a file',
            'file.mimes' => 'File is not a excel file',
        ];
    }
}
