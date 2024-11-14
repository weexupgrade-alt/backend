<?php

namespace App;

class Permission
{
    public static function admin_permissions()
    {
        return config('admin_permissions');
    }

    public static function home_permissions()
    {
        return [
            [
                'key' => 'bulk-service',
                'name' => '大宗业务',
                'children' =>  [
                    [
                        'key' => 'entry',
                        'name' => '大宗业务入口'
                    ]
                ]
            ],
            [
                'key' => 'return-plan',
                'name' => '退仓业务',
                'children' =>  [
                    [
                        'key' => 'return',
                        'name' => '退仓业务入口'
                    ]
                ]
            ],
            [
                'key' => 'direct-order',
                'name' => '虚拟仓业务',
                'children' => [
                    [
                        'key' => 'create-entry',
                        'name' => '创建虚拟仓头程'
                    ],
                    [
                        'key' => 'create-order',
                        'name' => '创建虚拟仓订单'
                    ]
                ]
            ],
            static::resource_permission(BulkCommodity::class),
            static::resource_permission(BulkWarehouseEntry::class),
            static::resource_permission(BulkOutboundOrder::class, ['index', 'create']),
            static::resource_permission(Commodity::class),
            static::resource_permission(WarehouseEntry::class),
            static::resource_permission(ReturnOrder::class),
            static::resource_permission(InventoryLog::class, ['index']),
            static::resource_permission(OutboundOrder::class),
            static::resource_permission(DeprecatedUserStatement::class, ['index']),
            [
                'key' => 'account',
                'name' => '账号管理',
                'children' => [
                    [
                        'key' => 'edit-certificate',
                        'name' => '修改认证信息'
                    ],
                    [
                        'key' => 'edit-password',
                        'name' => '修改主账号密码'
                    ],
                    [
                        'key' => 'show-tokens',
                        'name' => '查看主账号Api Token'
                    ],
                    [
                        'key' => 'employee-management',
                        'name' => '企业子账号管理'
                    ],
                    [
                        'key' => 'employee-role-management',
                        'name' => '企业子账号分组管理'
                    ]
                ]
            ],
        ];
    }

    public static function model_permission($model, $action)
    {
        return [
            'key' => $action . '-' . $model->getTable(),
            'name' => __('actions.' . $action) . __($model->modelName()),
        ];
    }

    public static function resource_permission($model, $actions = [])
    {
        $model = new $model();
        $group = [
            'key' => $model->getTable() . '-management',
            'name' => __($model->modelName()) . __('actions.management'),
            'children' => []
        ];

        if (empty($actions)) {
            $actions = [
                'index', 'show', 'create', 'edit', 'destroy'
            ];
        }

        foreach ($actions as $action) {
            $group['children'][] = static::model_permission($model, $action);
        }

        return $group;
    }
}
