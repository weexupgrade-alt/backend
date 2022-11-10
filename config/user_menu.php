<?php

return [
    [
        'title' => 'menu.dashboard',
        'icon' => 'fa fa-dashboard',
        'route' => 'user.dashboard',
        'children' => [
            [
                'title' => 'menu.homepage',
                'route' => 'user.dashboard'
            ],
            [
                'title' => 'menu.bulk_service',
                'route' => 'bulk.index',
                'show' => function () {
                    return app('permission_guard')->can('bulk-service.entry');
                }
            ],
            [
                'title' => 'menu.return_plan',
                'route' => 'return-plan.index',
                'show' => function () {
                    return app('permission_guard')->can('return-plan.entry');
                }
            ],
            [
                'title' => 'menu.shipping charge calculator',
                'route' => 'user.shipping-charge-calculator.index',
            ],
        ]
    ],
    [
        'title' => 'menu.commodity_manager',
        'icon' => 'fa fa-shopping-cart',
        'children' => [
            [
                'title' => 'menu.commodity_create',
                'route' => 'home.commodities.create',
                'show' => function () {
                    return app('permission_guard')->can(\App\Commodity::permissionNameOfAction('create'));
                }
            ],
            [
                'title' => 'menu.commodity_index',
                'route' => 'home.commodities.index',
                'show' => function () {
                    return app('permission_guard')->can(\App\Commodity::permissionNameOfAction('index'));
                },
                'actives' => 'home.commodities.index|home.commodities.edit|home.commodities.show'
            ]
        ]
    ],
    [
        'title' => 'menu.warehouse_entries_manager',
        'icon' => 'fa fa-ship',
        'children' => [
            [
                'title' => 'menu.warehouse_entries_create',
                'route' => 'home.warehouse-entries.create',
                'show' => function () {
                    return app('permission_guard')->can(\App\WarehouseEntry::permissionNameOfAction('create'));
                },
            ],
            [
                'title' => 'menu.warehouse_entries_index',
                'route' => 'home.warehouse-entries.index',
                'show' => function () {
                    return app('permission_guard')->can(\App\WarehouseEntry::permissionNameOfAction('index'));
                }
            ],
            [
                'title' => 'menu.warehouse_commodities_index',
                'route' => 'home.warehouse-commodities.index',
                'show' => function () {
                    return app('permission_guard')->can(\App\Commodity::permissionNameOfAction('index'));
                }
            ],
            [
                'title' => 'menu.inventory_logs_index',
                'route' => 'home.inventory-logs.index',
                'show' => function () {
                    return app('permission_guard')->can(\App\InventoryLog::permissionNameOfAction('index'));
                }
            ]
        ]
    ],
    [
        'title' => 'menu.direct_orders_manager',
        'icon' => 'fa fa-truck',
        'children' => [
            [
                'title' => 'menu.direct_orders_create',
                'route' => 'home.direct-orders.create',
                'show' => function () {
                    return \Auth::user()->can_use_direct_order && app('permission_guard')->can('direct-order.create-order');
                }
            ],
            [
                'title' => 'menu.direct_warehouse_entries_create',
                'route' => 'home.direct-warehouse-entries.create',
                'show' => function () {
                    return \Auth::user()->can_use_direct_order && app('permission_guard')->can('direct-order.create-entry');
                }
            ],
            [
                'title' => 'menu.direct_warehouse_entries_index',
                'route' => 'home.direct-warehouse-entries.index',
                'show' => function () {
                    return \Auth::user()->can_use_direct_order && app('permission_guard')->can('direct-order.create-entry');
                }
            ],
        ]
    ],
    [
        'title' => 'menu.return_orders_manager',
        'icon' => 'fa fa-truck',
        'children' => [
            [
                'title' => 'menu.return_orders_create',
                'route' => 'home.return-orders.create',
                'show' => function () {
                    return app('permission_guard')->can(\App\ReturnOrder::permissionNameOfAction('create'));
                }
            ],
            [
                'title' => 'menu.return_orders_index',
                'route' => 'home.return-orders.index',
                'show' => function () {
                    return app('permission_guard')->can(\App\ReturnOrder::permissionNameOfAction('index'));
                }
            ],
        ]
    ],
    [
        'title' => 'menu.outbound_orders_manager',
        'icon' => 'fa fa-truck',
        'children' => [
            [
                'title' => 'menu.outbound_orders_create',
                'route' => 'home.outbound-orders.create',
                'show' => function () {
                    return app('permission_guard')->can(\App\OutboundOrder::permissionNameOfAction('create'));
                }
            ],
            [
                'title' => 'menu.outbound_orders_index',
                'route' => 'home.outbound-orders.index',
                'actives' => 'home.outbound-orders.index|home.outbound-orders.edit',
                'show' => function () {
                    return app('permission_guard')->can(\App\OutboundOrder::permissionNameOfAction('index'));
                }
            ],
            [
                'title' => 'menu.outbound_orders_stock_out',
                'route' => 'home.outbound-orders.stock-out-index',
                'actives' => 'home.outbound-orders.stock-out-index',
                'show' => function () {
                    return app('permission_guard')->can(\App\OutboundOrder::permissionNameOfAction('index'));
                }
            ]
        ]
    ],
    [
        'title' => 'menu.user_statements_manager',
        'icon' => 'fa fa-money',
        'children' => [
            [
                'title' => 'menu.user_statements_index',
                'route' => 'home.user-statements.index',
                'show' => function () {
                    return app('permission_guard')->can(\App\UserStatement::permissionNameOfAction('index'));
                }
            ],
            [
                'title' => 'menu.user_statements_recharge',
                'route' => 'home.online-charge.index',
            ],
            [
                'title' => 'menu.user_bill',
                'route' => 'home.user-statements.bill',
            ],
        ]
    ],
    [
        'title' => 'menu.messages',
        'icon' => 'fa fa-envelope-open',
        'children' => [
            [
                'title' => 'menu.message',
                'route' => 'home.messages.index',
            ],
            [
                'title' => 'menu.support_ticket_create',
                'route' => 'home.support-tickets.create',
            ],
            [
                'title' => 'menu.support_ticket_index',
                'route' => 'home.support-tickets.index',
                'actives' => 'home.support-tickets.index|home.support-tickets.show',
            ],

        ]
    ],
    [
        'title' => 'menu.users_manager',
        'icon' => 'fa fa-user',
        'children' => [
            [
                'title' => 'menu.certificate_index',
                'route' => 'home.certificate.index',
                'show' => function () {
                    return app('permission_guard')->can('account.edit-certificate');
                }
            ],

            [
                'title' => 'menu.account_change_password',
                'route' => 'home.account.change-password',
                'show' => function () {
                    return app('permission_guard')->can('account.edit-password');
                }
            ],
            // TODO 2020-03-30 关闭客户账号权限与子账号功能
            // [
            //     'title' => 'menu.role_permission_index',
            //     'route' => 'home.user-employee-roles.index',
            //     'actives' => 'home.user-employee-roles.index|home.user-employee-roles.create|home.user-employee-roles.edit',
            //     'show' => function () {
            //         return app('permission_guard')->can('account.employee-role-management');
            //     }
            // ],
            // [
            //     'title' => 'menu.user_employees',
            //     'route' => 'home.user-employees.index',
            //     'actives' => 'home.user-employees.index|home.user-employees.create|home.user-employees.edit',
            //     'show' => function () {
            //         return app('permission_guard')->can('account.employee-management');
            //     }
            // ],
            [
                'title' => 'API TOKENS',
                'route' => 'home.account.personal-tokens',
                'show' => function () {
                    return app('permission_guard')->can('account.show-tokens');
                }
            ],
            [
                'title' => 'menu.settings',
                'route' => 'home.settings.index',
            ],
            // [
            //     'title' => 'menu.amazon_account_settings',
            //     'route' => 'home.settings.mws—accounts',
            // ],
            [
                'title' => 'menu.wechat_authorized_account_settings',
                'route' => 'weixin.accounts',
            ],
            [
                'title' => 'menu.warehouse_city_management',
                'route' => 'home.warehouse-address.index',
            ]
        ]
    ],
];
