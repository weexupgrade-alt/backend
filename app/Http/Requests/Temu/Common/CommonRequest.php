<?php

namespace App\Http\Requests\Temu\Common;

trait CommonRequest
{
    public static array $commonRules = [
        'interface_type' => 'required|string',
        'source_app_key' => 'required|string',
        'target_app_key' => 'required|string',
        'scene_id' => 'required|string',
        'sign' => 'required|string',
    ];

    public static array $commonMessage = [
        'interface_type.required' => 'interface_type is required',
        'interface_type.string' => 'interface_type must be a string',
        'source_app_key.required' => 'source_app_key is required',
        'source_app_key.string' => 'source_app_key must be a string',
        'target_app_key.required' => 'target_app_key is required',
        'target_app_key.string' => 'target_app_key must be a string',
        'scene_id.required' => 'scene_id is required',
        'scene_id.string' => 'scene_id must be a string',
        'sign.required' => 'sign is required',
        'sign.string' => 'sign must be a string',
    ];

     public static array $commonAttributes = [
        'interface_type' => 'Interface Type',
        'source_app_key' => 'Source App Key',
        'target_app_key' => 'Target App Key',
        'scene_id' => 'Scene ID',
        'sign' => 'Signature',
    ];
}
