<?php

return [
    [
        'title' => 'menu.dashboard',
        'icon' => 'fa fa-dashboard',
        'route' => 'admin.dashboard',
        'children' => [
            [
                'title' => 'menu.homepage',
                'route' => 'admin.dashboard'
            ]
        ]
    ],
    [
        'title' => 'menu.statistics',
        'icon' => 'fa fa-bar-chart',
        'route' => 'admin.statistical-data.outbound-orders',
        'children' => [
            [
                'title' => 'menu.outbound_orders_statistics',
                'route' => 'admin.statistical-data.outbound-orders',
                'actives' => 'admin.statistical-data.outbound-orders',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.statistical-data.outbound-orders');
                }
            ],
            [
                'title' => 'menu.bulk_outbound_orders_statistics',
                'route' => 'admin.statistical-data.bulk-outbound-orders',
                'actives' => 'admin.statistical-data.bulk-outbound-orders',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.statistical-data.bulk-outbound-orders');
                }
            ],
            [
                'title' => 'menu.return_plan_entries_statistics',
                'route' => 'admin.statistical-data.return-plan-entries',
                'actives' => 'admin.statistical-data.return-plan-entries',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.statistical-data.return-plan-entries');
                }
            ],
            [
                'title' => 'menu.user_bills_statistics',
                'route' => 'admin.statistical-data.user-bills',
                'actives' => 'admin.statistical-data.user-bills',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.statistical-data.user-bills');
                }
            ],
            [
                'title' => 'menu.sales_performances_statistics',
                'route' => 'admin.statistical-data.sales-performances',
                'actives' => 'admin.statistical-data.sales-performances',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.statistical-data.sales-performances');
                }
            ],
            [
                'title' => 'menu.profit_statements',
                'route' => 'admin.statistical-data.profit-statements',
                'actives' => 'admin.statistical-data.profit-statements',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.statistical-data.profit-statements');
                }
            ],
        ]
    ],
    [
        'title' => 'menu.custom_manager',
        'icon' => 'fa fa-users',
        'children' => [
            [
                'title' => 'menu.custom_index',
                'route' => 'admin.users.index',
                'actives' => 'admin.users.index|admin.users.edit|admin.users.showDiscounts',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.users.index');
                }
            ]
        ],

    ],
    [
        'title' => 'menu.commodity_manager',
        'icon' => 'fa fa-shopping-cart',
        'children' => [
            [
                'title' => 'menu.commodity_manager',
                'route' => 'admin.commodities.index',
                'actives' => 'admin.commodities.index|admin.commodities.edit|admin.commodities.show',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.commodities.index');
                }
            ]
        ],
    ],
    [
        'title' => 'menu.outbound_orders_manager',
        'icon' => 'fa fa-truck',
        'children' => [
            [
                'title' => 'menu.outbound_orders_index',
                'route' => 'admin.outbound-orders.index',
                'actives' => 'admin.outbound-orders.index|admin.outbound-orders.edit',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.outbound-orders.index');
                }
            ]
        ],
    ],
    [
        'title' => 'menu.warehouse_management',
        'icon' => 'fa fa-database',
        'children' => [
            [
                'title' => 'menu.warehouse_entries',
                'route' => 'admin.warehouse-entries.index',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.warehouse-entries.index');
                }
            ],
            [
                'title' => 'menu.warehouse_entries_put_away',
                'route' => 'admin.warehouse-entries.put-away',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.warehouse-entries.put-away');
                }
            ],
            [
                'title' => 'menu.sort',
                'route' => 'admin.batch-outbound-orders.create',
                'actives' => 'admin.batch-outbound-orders.create|admin.batch-outbound-orders.index',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.batch-outbound-orders.create');
                }
            ],
            [
                'title' => 'menu.scattered-put-away',
                'route' => 'admin.scattered-put-away.index',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.scattered-put-away.index');
                }
            ],
            [
                'title' => 'warehouse-commodities.inventory-list',
                'route' => 'admin.warehouse-commodities.index',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.warehouse-commodities.index');
                }
            ],
            // [
            //     'title' => 'menu.inventory-checking',
            //     'route' => 'admin.inventory-checks.index',
            //     'actives' => 'admin.inventory-checks.index|admin.inventory-checks.create|admin.inventory-checks.show',
            //     'show' => function () {
            //         return app('admin_permission_guard')->can('admin.inventory-checks.index');
            //     }
            // ],
            [
                'title' => 'menu.inventory_logs_index',
                'route' => 'admin.inventory-logs.index',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.inventory-logs.index');
                }
            ]
        ],
    ],

    [
        'title' => 'menu.return-warehouse',
        'icon' => 'fa fa-mail-reply',
        'children' => [
            [
                'title' => '退仓入库清单',
                'route' => 'admin.return-plan-entries.list',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.return-plan-entries.list');
                }
            ],
            [
                'title' => '退仓入库扫描',
                'route' => 'admin.return-plan-entries.index',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.return-plan-entries.index');
                }
            ],
            [
                'title' => '退仓库存管理',
                'route' => 'admin.return-plan-entry-storage',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.return-plan-entry-storage');
                }
            ],
            [
                'title' => '退仓入库删除',
                'route' => 'admin.return-plan-entry.tracking',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.return-plan-entry.tracking');
                }
            ],
            [
                'title' => '异常货物处理',
                'route' => 'admin.return-plan-entry-errors.index',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.return-plan-entry-errors.index');
                }
            ]
        ]
    ],
    [
        'title' => 'menu.logistics',
        'icon' => 'fa fa-exchange',
        'children' => [
            [
                'title' => 'menu.scan-order',
                'route' => 'admin.scan-order.index',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.scan-order.index');
                }
            ],
            [
                'title' => 'menu.uncharged order',
                'route' => 'admin.scan-order.uncharged',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.scan-order.uncharged');
                }
            ],
            [
                'title' => 'menu.change shipping method',
                'route' => 'admin.outbound-orders.change-shipping-channel',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.outbound-orders.change-shipping-channel');
                }
            ],
            [
                'title' => 'menu.end of the day',
                'route' => 'admin.daily-orders.index',
                'actives' => 'admin.daily-orders.index|admin.manifests.index',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.daily-orders.index');
                }
            ]
        ],
    ],
    [
        'title' => 'menu.bulk_service',
        'icon' => 'fa fa-handshake-o',
        'children' => [
            [
                'title' => 'menu.bulk_commodity_manager',
                'route' => 'admin.bulk-commodities.index',
                'actives' => 'admin.bulk-commodities.index|admin.bulk-commodities.edit|admin.bulk-commodities.show',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.bulk-commodities.index');
                }
            ],
            [
                'title' => 'menu.bulk_warehouse_entries_manager',
                'route' => 'admin.bulk-warehouse-entries.index',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.bulk-warehouse-entries.index');
                }
            ],
            [
                'title' => 'menu.bulk_outbound_order_index',
                'route' => 'admin.bulk-outbound-orders.index',
                'actives' => 'admin.bulk-outbound-orders.index|admin.outbound-orders-delivery-boxes.create|admin.bulk-outbound-orders.edit-tracking|admin.bulk-delivery-boxes.create|admin.bulk-outbound-orders.show',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.bulk-outbound-orders.index');
                }
            ],
            [
                'title' => 'menu.bulk_commodity_storage_records',
                'route' => 'admin.bulk-commodities.storage-records',
                'actives' => 'admin.bulk-commodities.storage-records',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.bulk-commodities.storage-records');
                }
            ],
            [
                'title' => '大宗商品弃置记录',
                'route' => 'admin.bulk-commodities.discard-records',
                'actives' => 'admin.bulk-commodities.discard-records',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.bulk-commodities.discard-records');
                }
            ]
        ]
    ],
    [
        'title' => 'menu.return orders',
        'icon' => 'fa fa-share-square',
        'children' => [
            [
                'title' => 'menu.return orders index',
                'route' => 'admin.return-orders.index',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.return-orders.index');
                }
            ],
            [
                'title' => 'menu.return orders put away',
                'route' => 'admin.return-orders.put-away',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.return-orders.put-away');
                }
            ],
            [
                'title' => '退件认领',
                'route' => 'admin.return-orders.claim',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.return-orders.claim');
                }
            ]
        ]
    ],
    [
        'title' => 'menu.financial management',
        'icon' => 'fa fa-money',
        'children' => [
            [
                'title' => 'menu.user_statements_index',
                'route' => 'admin.user-statements.index',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.user-statements.index');
                }
            ],
            [
                'title' => 'menu.user-charge',
                'route' => 'admin.user-statements.create',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.user-statements.create');
                }
            ],
            [
                'title' => '用户欠费账单',
                'route' => 'admin.user-statements.bill',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.user-statements.bill');
                }
            ],

        ]
    ],
    [
        'title' => 'menu.messages',
        'icon' => 'fa fa-envelope-open',
        'children' => [
            [
                'title' => 'menu.message',
                'route' => 'admin.messages.index',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.messages.index');
                }
            ],
            [
                'title' => 'menu.support-tickets',
                'route' => 'admin.support-tickets.index',
                'actives' => 'admin.support-tickets.index|admin.support-tickets.show',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.support-tickets.index');
                }
            ],

        ]
    ],
    [
        'title' => 'menu.system-setting',
        'icon' => 'fa fa-cog',
        'children' => [
            [
                'title' => 'menu.account_change_password',
                'route' => 'admin.account.change-password'
            ],
            [
                'title' => 'menu.channel-setting',
                'route' => 'admin.shipping-channels.index',
                'actives' => 'admin.shipping-channels.index|admin.shipping-channels.edit',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.shipping-channels.index');
                }
            ],
            [
                'title' => 'menu.packing-material-setting',
                'route' => 'admin.packing-materials.index',
                'actives' => 'admin.packing-materials.index|admin.packing-materials.edit|admin.packing-materials.create',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.packing-materials.index');
                }
            ],
            [
                'title' => 'menu.admin-management',
                'route' => 'admin.admin-users.index',
                'actives' => 'admin.admin-users.index|admin.admin-users.edit|admin.admin-users.create',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.admin-users.index');
                }
            ],
            [
                'title' => 'menu.admin-role-management',
                'route' => 'admin.admin-roles.index',
                'actives' => 'admin.admin-roles.index|admin.admin-roles.edit|admin.admin-roles.create',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.admin-roles.index');
                }
            ],
            [
                'title' => '客户归属管理',
                'route' => 'admin.admin-users.user-manager',
                'actives' => 'admin.admin-users.user-manager|admin.admin-users.assign-user',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.admin-users.user-manager');
                }
            ],
            [
                'title' => 'menu.warehouse-address-setting',
                'route' => 'admin.warehouse-address.index',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.warehouse-address.index');
                }
            ],
            [
                'title' => '出口易授权',
                'route' => 'admin.chukouyi.oauth2',
                'show' => function () {
                    return app('admin_permission_guard')->can('admin.chukouyi.oauth2');
                }
            ]
        ]
    ]
];
