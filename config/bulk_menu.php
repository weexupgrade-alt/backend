<?php

return [
    [
        'title' => 'menu.dashboard',
        'icon' => 'fa fa-dashboard',
        'route' => 'user.dashboard',
        'children' => [
            [
                'title' => 'menu.dashboard',
                'route' => 'bulk.index',
            ],
            [
                'title' => 'menu.general_service',
                'route' => 'user.dashboard'
            ],
            [
                'title' => 'menu.return_plan',
                'route' => 'return-plan.index',
                'show' => function() {
                    return app('permission_guard')->can('return-plan.entry');
                }
            ]
        ]
    ],
    [
        'title' => 'menu.bulk_commodity_manager',
        'icon' => 'fa fa-shopping-cart',
        'children' => [
            [
                'title' => 'menu.bulk_commodity_create',
                'route' => 'bulk.commodities.create',
                'show' => function() {
                    return app('permission_guard')->can(\App\BulkCommodity::permissionNameOfAction('create'));
                }
            ],
            [
                'title' => 'menu.bulk_commodity_index',
                'route' => 'bulk.commodities.index',
                'actives' => 'bulk.commodities.index|bulk.commodities.edit|bulk.commodities.show',
                'show' => function() {
                    return app('permission_guard')->can(\App\BulkCommodity::permissionNameOfAction('index'));
                }
            ],
            [
                'title' => 'menu.bulk_commodity_storage_records',
                'route' => 'bulk.commodities.storage-records',
                'actives' => 'bulk.commodities.storage-records',
                'show' => function() {
                    return app('permission_guard')->can(\App\BulkCommodity::permissionNameOfAction('index'));
                }
            ],
        ]
    ],
    [
        'title' => 'menu.warehouse_entries_manager',
        'icon' => 'fa fa-ship',
        'children' => [
            [
                'title' => 'menu.warehouse_entries_create',
                'route' => 'bulk.warehouse-entries.create',
                'show' => function() {
                    return app('permission_guard')->can(\App\BulkWarehouseEntry::permissionNameOfAction('create'));
                }
            ],
            [
                'title' => 'menu.warehouse_entries_index',
                'route' => 'bulk.warehouse-entries.index',
                'show' => function() {
                    return app('permission_guard')->can(\App\BulkWarehouseEntry::permissionNameOfAction('index'));
                }
            ],
        ]
    ],
    [
        'title' => 'menu.bulk_outbound_order_manager',
        'icon' => 'fa fa-truck',
        'children' => [
            [
                'title' => 'menu.bulk_outbound_order_create',
                'route' => 'bulk.outbound-orders.create',
                'show' => function() {
                    return app('permission_guard')->can(\App\BulkOutboundOrder::permissionNameOfAction('create'));
                }
            ],
            [
                'title' => 'menu.bulk_outbound_order_index',
                'route' => 'bulk.outbound-orders.index',
                'show' => function() {
                    return app('permission_guard')->can(\App\BulkOutboundOrder::permissionNameOfAction('index'));
                }
            ],
        ]
    ]
];