<?php

return [
    [
        'title' => 'menu.dashboard',
        'icon' => 'fa fa-dashboard',
        'route' => 'user.dashboard',
        'children' => [
            [
                'title' => 'menu.dashboard',
                'route' => 'return-plan.index',
            ],
            [
                'title' => 'menu.general_service',
                'route' => 'user.dashboard'
            ],
            [
                'title' => 'menu.bulk_service',
                'route' => 'bulk.index',
                'show' => function () {
                    return app('permission_guard')->can('bulk-service.entry');
                }
            ],
        ]
    ],
    [
        'title' => 'menu.return_commodity_manager',
        'icon' => 'fa fa-shopping-cart',
        'children' => [
            [
                'title' => 'menu.return_commodity_create',
                'route' => 'return-plan.commodities.create',
                'show' => function () {
                    return app('permission_guard')->can(\App\BulkCommodity::permissionNameOfAction('create'));
                }
            ],
            [
                'title' => 'menu.return_commodity_index',
                'route' => 'return-plan.commodities.index',
                'actives' => 'return-plan.commodities.index|return-plan.commodities.edit|return-plan.commodities.show',
                'show' => function () {
                    return app('permission_guard')->can(\App\BulkCommodity::permissionNameOfAction('index'));
                }
            ],
        ]
    ],
    [
        'title' => 'menu.return_entries_manager',
        'icon' => 'fa fa-ship',
        'children' => [
            [
                'title' => 'menu.return_plan_entries_create',
                'route' => 'return-plan.return-plan-entries.create',
                'show' => function () {
                    return app('permission_guard')->can(\App\ReturnOrder::permissionNameOfAction('create'));
                }
            ],
            [
                'title' => 'menu.return_plan_entries_index',
                'route' => 'return-plan.return-plan-entries.index',
                'show' => function () {
                    return app('permission_guard')->can(\App\ReturnOrder::permissionNameOfAction('index'));
                }
            ],
            [
                'title' => 'menu.return_plan_entries_errors',
                'route' => 'return-plan.errors.index',
            ]
        ]
    ]
];
