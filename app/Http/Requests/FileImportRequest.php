<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class FileImportRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'file' => [
                'required',
                'file',
//                'max:10240', // 限制文件大小 10MB
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'file.required' => __('async.The-uploaded-file-is-empty'),
            'file.file'     => __('async.The-file-must-be-of-file-type'),
        ];
    }
}
