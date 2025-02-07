<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class FileImportRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            // 检查 file 字段 打印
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
            'file.required' => '上传文件为空',
            'file.file'     => '文件必须是文件类型',
        ];
    }
}
