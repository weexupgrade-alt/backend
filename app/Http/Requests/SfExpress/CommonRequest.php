<?php

namespace App\Http\Requests\SfExpress;

trait CommonRequest
{
    public static array $commonRules = [
        'sys_code'            => 'required|string',
        'data_digest'         => 'nullable|string',
        'logistics_interface' => 'required|string',
        'request'             => 'required|array',
        'request.Body'        => 'required|array',
    ];

    public static array $commonMessage = [
        'sys_code.required'            => 'The :attribute is required.',
        'sys_code.string'              => 'The :attribute must be a string.',
        'data_digest.string'           => 'The :attribute must be a string.',
        'logistics_interface.required' => 'The :attribute is required.',
        'logistics_interface.string'   => 'The :attribute must be a string.',
        'request.required'             => 'The :attribute is required.',
        'request.array'                => 'The :attribute must be an array.',
        'request.Body.required'        => 'The :attribute is required.',
        'request.Body.array'           => 'The :attribute must be an array.',
    ];
}
