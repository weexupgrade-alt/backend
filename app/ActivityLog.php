<?php

namespace App;

/**
 * App\ActivityLog
 * 虚拟 model 方便设置操作日志log_name查询属性
 * @package App
 */
class ActivityLog extends AppModel
{
    public static function getFilters()
    {
        return [
            [
                'type' => 'text',
                'name' => 'log_name',
                'label' => '操作日志类型',
                'required' => true,
            ],
        ];
    }
}
