<?php

// @codingStandardsIgnoreStart
return [
    [
        'key' => 'accounts',
        'name' => '账号',
        'name_en' => 'Accounts',
        'children' => [
            [
                'key' => 'admin-users-index',
                'name' => '管理员列表',
                'name_en' => 'Admin List',
                'values' => [
                    'admin.admin-users.index',
                    'admin.admin-users.user-manager',
                ],
                'related_menus' => [
                    'system-setting' => [
                        'admin-users-setting',
                    ],
                ],
            ],
            [
                'key' => 'admin-users-create',
                'name' => '新建管理员',
                'name_en' => 'Create Admin',
                'values' => [
                    'admin.admin-users.create',
                    'admin.admin-users.store'
                ],
                'depend_permissions' => [
                    'admin-roles-index',
                ],
            ],
            [
                'key' => 'admin-users-edit',
                'name' => '修改管理员',
                'name_en' => 'Edit Admin',
                'values' => [
                    'admin.admin-users.edit',
                    'admin.admin-users.update',
                    'admin.admin-users.assign-user',
                    'admin.admin-users.assigned-users'
                ],
                'depend_permissions' => [
                    'admin-roles-index',
                    'users-index',
                ],
                'related_menus' => [
                    'system-setting' => [
                        'customer-ownership-management',
                    ],
                ],
            ],
            [
                'key' => 'admin-users-sync-permissions',
                'name' => '自定义管理员权限',
                'name_en' => 'Custom Admin Permissions',
                'values' => [
                    'admin.admin-users.sync-permissions',
                ],
            ],
            [
                'key' => 'admin-users-destroy',
                'name' => '删除管理员',
                'name_en' => 'Delete Admin',
                'values' => [
                    'admin.admin-users.destroy'
                ],
            ],
            [
                'key' => 'admin-roles-index',
                'name' => '管理员角色列表',
                'name_en' => 'Admin Roles List',
                'values' => [
                    'admin.admin-roles.index',
                ],
                'related_menus' => [
                    'system-setting' => [
                        'admin-roles-setting',
                    ],
                ],
            ],
            [
                'key' => 'admin-roles-create',
                'name' => '新建管理员角色',
                'name_en' => 'Create Admin Role',
                'values' => [
                    'admin.admin-roles.create',
                    'admin.admin-roles.store'
                ],
            ],
            [
                'key' => 'admin-roles-edit',
                'name' => '修改管理员角色',
                'name_en' => 'Edit Admin Role',
                'values' => [
                    'admin.admin-roles.edit',
                    'admin.admin-roles.update',
                ],
            ],
            [
                'key' => 'admin-roles-destroy',
                'name' => '删除管理员角色',
                'name_en' => 'Delete Admin Role',
                'values' => [
                    'admin.admin-roles.destroy'
                ],
            ],
        ]
    ],
    [
        'key' => 'users',
        'name' => '客户',
        'name_en' => 'Customers',
        'children' => [
            [
                'key' => 'users-full-access',
                'name' => '完整数据访问',
                'name_en' => 'Full Data Access',
                'values' => [
                    'admin.users.full-access'
                ],
            ],
            [
                'key' => 'users-index',
                'name' => '客户列表',
                'name_en' => 'Customer List',
                'values' => [
                    'admin.users.index',
                    'admin.users.show',
                ],
                'depend_permissions' => [
                    'v3-erp-list',
                ],
                'related_menus' => [
                    'customer-management' => [
                        'customer-info-list',
                    ],
                ],
            ],
            [
                'key' => 'v3-erp-list',
                'name' => 'v3 Erp 列表',
                'name_en' => 'v3 Erp List',
                'values' => [
                    'admin.v3.erp-list',
                ],
            ],
            [
                'key' => 'users-edit',
                'name' => '修改客户',
                'name_en' => 'Edit Customer',
                'values' => [
                    'admin.users.edit',
                    'admin.users.update'
                ],
            ],
            [
                'key' => 'users-change-state',
                'name' => '修改客户状态',
                'name_en' => 'Change Customer Status',
                'values' => [
                    'admin.users.change-state',
                    'admin.users.show-change-state'
                ],
            ],
            [
                'key' => 'users-showDiscounts',
                'name' => '查看客户折扣',
                'name_en' => 'View Customer Discounts',
                'values' => [
                    'admin.users.showDiscounts',
                    'admin.users.saveDiscounts'
                ],
            ],
            [
                'key' => 'users-reviewDiscounts',
                'name' => '审核用户折扣',
                'name_en' => 'Review User Discounts',
                'values' => [
                    'admin.users.reviewDiscounts'
                ],
            ],
            [
                'key' => 'users-login',
                'name' => '使用该客户登录',
                'name_en' => 'Login as Customer',
                'values' => [
                    'admin.users.login'
                ],
            ],
        ]
    ],
    [
        'key' => 'commodities',
        'name' => '产品',
        'name_en' => 'Products',
        'children' => [
            [
                'key' => 'commodities-full-access',
                'name' => '完整数据访问',
                'name_en' => 'Full Data Access',
                'values' => [
                    'admin.commodities.full-access'
                ],
            ],
            [
                'key' => 'commodities-index',
                'name' => '产品列表',
                'name_en' => 'Product List',
                'values' => [
                    'admin.commodities.index'
                ],
                'related_menus' => [
                    'commodity-management' => [
                        'commodity-list',
                    ],
                ],
            ],
            [
                'key' => 'commodities-index-export-excel',
                'name' => '产品导出',
                'name_en' => 'Export Products',
                'values' => [
                    'admin.commodities.index.export-excel'
                ],
            ],
            [
                'key' => 'commodities-show',
                'name' => '产品详情',
                'name_en' => 'Product Details',
                'values' => [
                    'admin.commodities.show'
                ],
            ],
            [
                'key' => 'commodities-edit',
                'name' => '修改产品',
                'name_en' => 'Edit Product',
                'values' => [
                    'admin.commodities.update'
                ],
            ],
        ]
    ],
    [
        'key' => 'commodity-discard',
        'name' => '弃置管理',
        'name_en' => 'Discard Management',
        'children' => [
            [
                'key' => 'commodity-discard-index',
                'name' => '弃置订单管理',
                'name_en' => 'Discard Order Management',
                'values' => [
                    'admin.commodity-discard.index',
                    'admin.commodity-discard.finish',
                    'admin.commodity-discard.batch-finish',
                    'admin.commodity-discard.cancel',
                    'admin.commodity-discard.batch-cancel',
                ],
                'related_menus' => [
                    'storage-management' => [
                        'commodity-disposal',
                    ],
                ],
            ],
            [
                'key' => 'commodities-discard-records',
                'name' => '产品弃置记录',
                'name_en' => 'Product Discard Records',
                'values' => [
                    'admin.commodities.discard-records'
                ],
                'related_menus' => [
                    'storage-management' => [
                        'commodity-disposal-records',
                    ],
                ],
            ]
        ],
    ],
    [
        'key' => 'inventory-logs',
        'name' => '出入库记录',
        'name_en' => 'Inventory Logs',
        'children' => [
            [
                'key' => 'inventory-logs-index',
                'name' => '产品出入库记录',
                'name_en' => 'Product Inventory Logs',
                'values' => [
                    'admin.inventory-logs.index',
                ],
                'related_menus' => [
                    'storage-management' => [
                        'inventory-logs',
                    ],
                ],
            ],
        ],
    ],
    [
        'key' => 'warehouse-storages',
        'name' => '储位',
        'name_en' => 'Storage Locations',
        'children' => [
            [
                'key' => 'set-warehouse-storage-allow-type',
                'name' => '设置储位允许类型',
                'name_en' => 'Set Storage Location Allow Type',
                'values' => [
                    'admin.warehouse-storage.storage-allow-type-list',
                    'admin.warehouse-storage.set-storage-allow-type'
                ],
                'related_menus' => [
                    'storage-management' => [
                        'container-set-status',
                    ],
                ],
            ],
            [
                'key' => 'warehouse-entries-recommend',
                'name' => '获取推荐储位',
                'name_en' => 'Get Recommended Storage',
                'values' => [
                    'admin.warehouse-entries.recommend'
                ],
            ],
            [
                'key' => 'warehouse-storage-container',
                'name' => '获取储位信息',
                'name_en' => 'Get Storage Information',
                'values' => [
                    'admin.warehouse-storage.container'
                ],
            ],
            [
                'key' => 'warehouse-commodities-containers',
                'name' => '获得商品占据储位',
                'name_en' => 'Get Commodity Occupied Storage',
                'values' => [
                    'admin.warehouse-commodities.containers'
                ],
            ],
            [
                'key' => 'warehouse-commodities-inventory-lock-details',
                'name' => '获得库存锁定详情',
                'name_en' => 'Get Inventory Lock Details',
                'values' => [
                    'admin.warehouse-commodities.inventory-lock-details'
                ],
            ],
            [
                'key' => 'warehouse-commodities-update-container',
                'name' => '修改储位最大容量',
                'name_en' => 'Update Storage Max Capacity',
                'values' => [
                    'admin.warehouse-commodities.update-container'
                ],
            ],
            [
                'key' => 'return-plan-entry-storage',
                'name' => '储位查询',
                'name_en' => 'Storage Location Query',
                'values' => [
                    'admin.return-plan-entry-storage',
                ],
                'related_menus' => [
                    'storage-management' => [
                        'container-management',
                    ],
                ],
            ],
            [
                'key' => 'warehouse-commodities-index',
                'name' => '库存查询',
                'name_en' => 'Inventory Query',
                'values' => [
                    'admin.warehouse-commodities.index'
                ],
                'related_menus' => [
                    'storage-management' => [
                        'inventory-query',
                    ],
                ],
            ],
            [
                'key' => 'warehouse-commodities-index-export-excel',
                'name' => '库存导出',
                'name_en' => 'Export Inventory',
                'values' => [
                    'admin.warehouse-commodities.index.export-excel'
                ],
            ],
            [
                'key' => 'scattered-put-away-shelves',
                'name' => '零星上架',
                'name_en' => 'Scattered Shelving',
                'values' => [
                    'admin.scattered-put-away.shelves'
                ],
                'depend_permissions' => [
                    'warehouse-entries-recommend',
                    'scattered-put-away-index',
                ],
            ],
            [
                'key' => 'storage-task-create-scatterd-deduce',
                'name' => '创建零星下架任务',
                'name_en' => 'Create Scattered Removal Task',
                'values' => [
                    'admin.storage-task.create-scatterd-deduce'
                ],
                'depend_permissions' => [
                    'scattered-put-away-index',
                    'storage-task-finish',
                ],
            ],
            [
                'key' => 'scattered-put-away-index',
                'name' => '零星上下架查询产品',
                'name_en' => 'Scattered Shelving/Removal Query Commodity',
                'values' => [
                    'admin.scattered-put-away.index',
                    'admin.scattered-put-away.update'
                ],
                'related_menus' => [
                    'storage-management' => [
                        'scattered-put-on-away',
                    ],
                ],
            ],
            [
                'key' => 'storage-task-create-appoint-batch-scattered-deduce',
                'name' => '创建指定批次零星下架任务',
                'name_en' => 'Create sporadic removal tasks for specified batches',
                'values' => [
                    'admin.warehouse-storage.get-commodity-batch',
                    'admin.task.create-appoint-batch-scattered-deduce'
                ],
                'depend_permissions' => [
                    'scattered-put-away-index',
                    'storage-task-finish',
                ],
            ],
            [
                'key' => 'warehouse-storage-stock-take',
                'name' => '提交清点商品数据',
                'name_en' => 'Submit Inventory Data',
                'values' => [
                    'admin.warehouse-storage.stock-take'
                ],
            ],
            [
                'key' => 'warehouse-storage-get-stock-take',
                'name' => '获取对应订单商品清点数据',
                'name_en' => 'Get Order Inventory Data',
                'values' => [
                    'admin.warehouse-storage.get-stock-take'
                ],
            ],
            [
                'key' => 'warehouse-storage-stock-take-print',
                'name' => '修改清点单打印',
                'name_en' => 'Modify Inventory Print',
                'values' => [
                    'admin.warehouse-storage.stock-take-print'
                ],
            ],
            [
                'key' => 'warehouse-storage-delete',
                'name' => '删除清点单',
                'name_en' => 'Delete Inventory',
                'values' => [
                    'admin.warehouse-storage.delete'
                ],
            ],
            [
                'key' => 'storage-task-list',
                'name' => '储位任务列表',
                'name_en' => 'Storage Task List',
                'values' => [
                    'admin.storage-task.list'
                ],
                'related_menus' => [
                    'todo-tasks' => [
                        'warehouse-commodity-tasks',
                    ],
                ],
            ],
            [
                'key' => 'storage-task-finish',
                'name' => '储位任务完成',
                'name_en' => 'Complete Storage Task',
                'values' => [
                    'admin.storage-task.finish'
                ],
            ],
            [
                'key' => 'storage-task-show',
                'name' => '储位任务详情',
                'name_en' => 'Storage Task Details',
                'values' => [
                    'admin.storage-task.show'
                ],
            ],
            [
                'key' => 'storage-task-cancel',
                'name' => '储位任务取消',
                'name_en' => 'Cancel Storage Task',
                'values' => [
                    'admin.storage-task.cancel'
                ],
            ],
            [
                'key' => 'storage-task-start',
                'name' => '储位任务开始',
                'name_en' => 'Start Storage Task',
                'values' => [
                    'admin.storage-task.start'
                ],
            ],
            [
                'key' => 'storage-task-can-transfer-list',
                'name' => '储位可补货列表',
                'name_en' => 'Replenishable Storage List',
                'values' => [
                    'admin.storage-task.can-transfer-list'
                ],
            ],
            [
                'key' => 'storage-task-create-outbound-transfer',
                'name' => '订单补货',
                'name_en' => 'Order Replenishment',
                'values' => [
                    'admin.storage-task.create-outbound-transfer'
                ],
            ],
            [
                'key' => 'storage-task-create-transfer',
                'name' => '创建手动补货任务',
                'name_en' => 'Create Manual Replenishment Task',
                'values' => [
                    'admin.storage-task.create-transfer'
                ],
                'depend_permissions' => [
                    'storage-task-can-transfer-list'
                ],
            ],
            [
                'key' => 'storage-task-commodity-transfer-search',
                'name' => '商品转移搜索',
                'name_en' => 'Commodity Transfer Search',
                'values' => [
                    'admin.storage-task.commodity-transfer-search'
                ],
                'related_menus' => [
                    'commodity-transfer' => [
                        'intra-warehouse-transfer',
                    ],
                ],
            ],
            [
                'key' => 'storage-task-commodity-transfer-create',
                'name' => '商品转移创建',
                'name_en' => 'Create Commodity Transfer',
                'values' => [
                    'admin.storage-task.commodity-transfer-create'
                ],
            ],
            [
                'key' => 'storage-task-commodity-transfer-finish',
                'name' => '商品转移完成',
                'name_en' => 'Complete Commodity Transfer',
                'values' => [
                    'admin.storage-task.commodity-transfer-finish'
                ],
                'depend_permissions' => [
                    'storage-task-commodity-transfer-search',
                    'storage-task-commodity-transfer-create',
                ],
            ],
            [
                'key' => 'warehouse-storage-transfer-logs-index',
                'name' => '查看商品转移日志',
                'name_en' => 'View Commodity Transfer Log',
                'values' => [
                    'admin.warehouse-storage-transfer-logs.index',
                ],
                'related_menus' => [
                    'commodity-transfer' => [
                        'warehouse-storage-transfer-logs',
                    ],
                ],
            ],

            // [
            //     'key' => 'inventory-checks-index',
            //     'name' => '盘点列表',
            //     'values' => [
            //         'admin.inventory-checks.index'
            //     ],
            // ],
            // [
            //     'key' => 'inventory-checks-show',
            //     'name' => '盘点详情',
            //     'values' => [
            //         'admin.inventory-checks.show'
            //     ],
            // ],
            // [
            //     'key' => 'inventory-checks-create',
            //     'name' => '新建盘点',
            //     'values' => [
            //         'admin.inventory-checks.create',
            //         'admin.inventory-checks.store'
            //     ],
            // ],
            [
                'key' => 'robot-robot-create-transfer',
                'name' => '机器人补货',
                'name_en' => 'Robot Replenishment',
                'values' => [
                    'admin.robot.robot-create-transfer',
                    'admin.robot.robot-create-order-transfer',
                    'admin.robot.robot-transfer-stocktake',
                    'admin.robot.robot-transfer-do-put-away-job',
                    'admin.robot.robot-transfer-cancel-put-away-job',
                ],
                'depend_permissions' => [
                    'storage-task-can-transfer-list'
                ],
                'related_menus' => [
                    'robot-management' => [
                        'robot-restock',
                    ],
                ],
            ],
            [
                'key' => 'admin-warehouse-entries-shelves-storage-large-volume',
                'name' => '超大产品上架超大储位',
                'name_en' => 'Large-sized products are placed in large storage areas.',
                'values' => [
                    'admin.warehouse-entries.shelves-storage-large-volume',
                    'admin.warehouse-entries.upload-file-complete-stock-take',
                ],
            ],
        ],
    ],
    [
        'key' => 'warehouse-entries',
        'name' => '头程单',
        'name_en' => 'Inbound Orders',
        'children' => [
            [
                'key' => 'warehouse-entries-index',
                'name' => '头程单列表',
                'name_en' => 'Inbound Order List',
                'values' => [
                    'admin.warehouse-entries.index'
                ],
                'related_menus' => [
                    'storage-management' => [
                        'inbound-orders-list',
                    ],
                ],
            ],
            [
                'key' => 'warehouse-entries-index-export-excel',
                'name' => '头程单导出',
                'name_en' => 'Export Inbound Orders',
                'values' => [
                    'admin.warehouse-entries.index.export-excel'
                ],
            ],
            [
                'key' => 'warehouse-entries-show',
                'name' => '头程单详情',
                'name_en' => 'Inbound Order Details',
                'values' => [
                    'admin.warehouse-entries.show',
                    'admin.warehouse-entry-box-items.show'
                ],
            ],
            [
                'key' => 'warehouse-entries-update',
                'name' => '修改头程单',
                'name_en' => 'Edit Inbound Order',
                'values' => [
                    'admin.warehouse-entries.update',
                ],
            ],
            [
                'key' => 'warehouse-entries-detail',
                'name' => '查看头程产品',
                'name_en' => 'View Inbound Products',
                'values' => [
                    'admin.warehouse-entries.detail',
                ],
            ],
            [
                'key' => 'reservations-ndex',
                'name' => '预约入库',
                'name_en' => 'Reservation Inbound',
                'values' => [
                    'admin.reservations.index',
                    'admin.reservations.create',
                    'admin.reservations.store',
                    'admin.reservations.destroy',
                    'admin.reservations.update',
                    'admin.warehouse-entries.change-state',
                ],
                'depend_permissions' => [
                    'warehouse-entries-index',
                ],
                'related_menus' => [
                    'storage-management' => [
                        'scheduled-stock-in',
                    ],
                ],
            ],
            [
                'key' => 'warehouse-entries.put-away',
                'name' => '头程单上架',
                'name_en' => 'Inbound Order Shelving',
                'values' => [
                    'admin.warehouse-entries.put-away',
                    'admin.warehouse-entries.do-put-away',
                    'admin.warehouse-entries.change-state',
                    'admin.warehouse-entries.search'
                ],
                'depend_permissions' => [
                    'warehouse-storage-get-stock-take',
                    'warehouse-entries-recommend',
                    'warehouse-storage-stock-take-print',
                    'warehouse-storage-stock-take',
                ],
                'related_menus' => [
                    'storage-management' => [
                        'commodity-on-shelf',
                    ],
                ],
            ],
            [
                'key' => 'warehouse-entries.pda-put-away',
                'name' => 'pda头程单上架',
                'name_en' => 'PDA Inbound Order Shelving',
                'values' => [
                    'admin.warehouse-storage.get-stock-barcode-recommend',
                    'admin.warehouse-entries.pda-put-away'
                ],
                'depend_permissions' => [
                    'warehouse-storage-get-stock-take',
                    'warehouse-entries-recommend',
                    'warehouse-storage-stock-take-print',
                    'warehouse-storage-stock-take',
                    'admin.warehouse-entries.search',
                ],
            ],
            [
                'key' => 'warehouse-entries-items-check',
                'name' => '清点头程单货物',
                'name_en' => 'Check Inbound Goods',
                'values' => [
                    'admin.warehouse-entries.items-check'
                ],
            ],
            [
                'key' => 'warehouse-entries-print',
                'name' => '打印头程单',
                'name_en' => 'Print Inbound Order',
                'values' => [
                    'admin.warehouse-entries.print'
                ],
            ],
            [
                'key' => 'warehouse-entries-destroy',
                'name' => '删除头程单',
                'name_en' => 'Delete Inbound Order',
                'values' => [
                    'admin.warehouse-entries.destroy'
                ],
            ],
            [
                'key' => 'robot-robot-warehouse-entry-search',
                'name' => '机器人上架搜索头程单',
                'name_en' => 'Robot Search Inbound Orders',
                'values' => [
                    'admin.robot.robot-warehouse-entry-search',
                ],
                'related_menus' => [
                    'robot-management' => [
                        'robot-commodity-on-shelf',
                    ],
                ],
            ],
            [
                'key' => 'robot-robot-warehouse-entry-stocktake',
                'name' => '机器人头程清点',
                'name_en' => 'Robot Inventory Check',
                'values' => [
                    'admin.robot.robot-warehouse-entry-stocktake',
                    'admin.robot.robot-warehouse-entry-get-stock-take',
                ],
                'depend_permissions' => [
                    'robot-robot-totes-index',
                ],
            ],
            [
                'key' => 'robot-robot-warehouse-entry-do-put-away-job',
                'name' => '机器人提交上架作业',
                'name_en' => 'Robot Submit Shelving Job',
                'values' => [
                    'admin.robot.robot-warehouse-entry-do-put-away-job',
                ],
            ],
            [
                'key' => 'robot-robot-warehouse-entry-cancel-put-away-job',
                'name' => '机器人取消上架作业',
                'name_en' => 'Robot Cancel Putaway Job',
                'values' => [
                    'admin.robot.robot-warehouse-entry-cancel-put-away-job',
                ],
            ],
            [
                'key' => 'robot-robot-warehouse-entry-retry-put-away-job',
                'name' => '机器人重试上架作业',
                'name_en' => 'Robot Retry Putaway Job',
                'values' => [
                    'admin.robot.robot-warehouse-entry-retry-put-away-job',
                ],
            ],
            [
                'key' => 'admin-warehouse-entries-preprocess-inbound-box',
                'name' => '入库单箱子签收-扫描/操作',
                'name_en' => 'Warehouse entry form box receipt operation',
                'values' => [
                    'admin.warehouse-entries.preprocess-inbound-box',
                    'admin.warehouse-entries.bind-box-tracking',
                ],
                'related_menus' => [
                    'storage-management' => [
                        'preprocess-inbound-orders',
                    ],
                ],
            ],
            [
                'key' => 'admin-warehouse-entries-preprocess-inbound-box-list',
                'name' => '入库单箱子签收-列表',
                'name_en' => 'Warehouse entry received boxes',
                'values' => [
                    'admin.warehouse-entries.received-boxes',
                ],
                'related_menus' => [
                    'storage-management' => [
                        'received-boxes',
                    ],
                ],
            ],
        ],
    ],
    [
        'key' => 'outbound-orders',
        'name' => '出库单',
        'name_en' => 'Outbound Orders',
        'children' => [
            [
                'key' => 'outbound-orders-index',
                'name' => '出库订单列表',
                'name_en' => 'Outbound Order List',
                'values' => [
                    'admin.outbound-orders.index',
                ],
                'related_menus' => [
                    'outbound-order-management' => [
                        'outbound-order-list',
                    ],
                ],
            ],
            [
                'key' => 'outbound-orders-index.export-excel',
                'name' => '出库订单导出',
                'name_en' => 'Export Outbound Orders',
                'values' => [
                    'admin.outbound-orders.index.export-excel',
                ],
            ],
            [
                'key' => 'outbound-orders-show',
                'name' => '出库订单详情',
                'name_en' => 'Outbound Order Details',
                'values' => [
                    'admin.outbound-orders.show',
                    'admin.outbound-orders.get-box-page-data',
                    'admin.outbound-order-delivery-boxes.get-store-box-data',
                ],
            ],
            [
                'key' => 'outbound-orders-update',
                'name' => '出库订单修改',
                'name_en' => 'Edit Outbound Order',
                'values' => [
                    'admin.outbound-orders.update',
                    'admin.outbound-orders.change-state',
                    'admin.shipping-orders.edit-order-manually',
                    'admin.shipping-orders.update-order-manually',
                ],
            ],
            [
                'key' => 'outbound-orders-destroy',
                'name' => '删除出库订单',
                'name_en' => 'Delete Outbound Order',
                'values' => [
                    'admin.outbound-orders.destroy',
                    'admin.outbound-orders.spread-batch-delete',
                ],
            ],
            [
                'key' => 'scan-order-uncharged',
                'name' => '未扣费订单',
                'name_en' => 'Uncharged Orders',
                'values' => [
                    'admin.scan-order.uncharged',
                    'admin.outbound-orders.show',
                    'admin.outbound-orders.get-box-page-data',
                    'admin.outbound-order-delivery-boxes.get-store-box-data',
                    'admin.scan-order.batch-charge',
                    'admin.scan-order.charge',
                    'admin.scan-order.revert',
                ],
                'related_menus' => [
                    'logistics-management' => [
                        'uncharged-orders',
                    ],
                ],
            ],
            [
                'key' => 'outbound-orders-change-shipping-channel',
                'name' => '变更运输方式',
                'name_en' => 'Change Shipping Channel',
                'values' => [
                    'admin.outbound-orders.change-shipping-channel',
                    'admin.outbound-orders.change-order-shipping-channel'
                ],
                'depend_permissions' => [
                    'outbound-orders-show',
                ],
                'related_menus' => [
                    'logistics-management' => [
                        'change-shipping-channel',
                    ],
                ],
            ],
            [
                'key' => 'outbound-orders-print-labels',
                'name' => '出库订单批量打印',
                'name_en' => 'Batch Print Outbound Labels',
                'values' => [
                    'admin.outbound-orders.check-inventories'
                ],
            ],
            [
                'key' => 'outbound-orders-create-addtion-price',
                'name' => '出库订单附加费调整',
                'name_en' => 'Adjust Outbound Additional Fees',
                'values' => [
                    'admin.outbound-orders.create-addtion-price',
                    'admin.outbound-orders.store-addtion-price',
                    'admin.outbound-orders.destroy-addtion-price'
                ],
            ],
            [
                'key' => 'outbound-orders-edit-tracking',
                'name' => '自动获取跟踪号',
                'name_en' => 'Get Outbound Tracking',
                'values' => [
                    'admin.outbound-orders.get-label',
                    'admin.outbound-order-delivery-boxes.get-label',
                ],
            ],
            [
                'key' => 'outbound-orders-print-outbound-label',
                'name' => '打印运单',
                'name_en' => 'Print Outbound Label',
                'values' => [
                    'admin.outbound-orders.get-labels',
                ],
            ],
            [
                'key' => 'outbound-order-deliveries-batch-edit-tracking',
                'name' => '修改出库订单Tracking',
                'name_en' => 'Edit Outbound Tracking',
                'values' => [
                    'admin.outbound-order-deliveries.batch-edit-tracking',
                    'admin.outbound-order-deliveries.batch-upload-tracking',
                    'admin.outbound-order-delivery-boxes.edit-tracking',
                    'admin.outbound-order-delivery-boxes.upload-tracking'
                ],
            ],
            [
                'key' => 'outbound-orders-print-pick-list',
                'name' => '打印拣货单',
                'name_en' => 'Print Picking List',
                'values' => [
                    'admin.outbound-orders.print-pick-list'
                ],
            ],
            [
                'key' => 'outbound-orders-print-subbox-list',
                'name' => '打印分箱单',
                'name_en' => 'Print Sub-box List',
                'values' => [
                    'admin.outbound-orders.print-subbox-list'
                ],
            ],
            [
                'key' => 'outbound-orders-subBox',
                'name' => '出库订单新建分箱',
                'name_en' => 'Create Outbound Sub-box',
                'values' => [
                    'admin.outbound-orders.subBox',
                    'admin.delivery-boxes.store',
                    'admin.outbound-order-delivery-boxes.batch-store',
                ],
            ],
            [
                'key' => 'delivery-boxes-edit',
                'name' => '出库订单修改分箱',
                'name_en' => 'Edit Outbound Sub-box',
                'values' => [
                    'admin.delivery-boxes.update',
                    'admin.outbound-order-delivery-boxes.batch-store',
                ],
            ],
            [
                'key' => 'delivery-boxes-destroy',
                'name' => '出库订单删除分箱',
                'name_en' => 'Delete Outbound Sub-box',
                'values' => [
                    'admin.delivery-boxes.destroy',
                    'admin.outbound-order-delivery-boxes.delete-all',
                    'admin.outbound-order-delivery-boxes.batch-store',
                ],
            ],
        ],
    ],
    [
        'key' => 'outbound-orders-scan',
        'name' => '产品拣货出库',
        'name_en' => 'Product Picking & Outbound',
        'children' => [
            [
                'key' => 'batch-outbound-orders-index',
                'name' => '拣货出库列表',
                'name_en' => 'Picking & Outbound List',
                'values' => [
                    'admin.batch-outbound-orders.index'
                ],
            ],
            [
                'key' => 'batch-outbound-orders-wait-sort',
                'name' => '待分拣列表',
                'name_en' => 'Pending Sorting List',
                'values' => [
                    'admin.batch-outbound-orders.wait-sort'
                ],
                'related_menus' => [
                    'storage-management' => [
                        'commodity-picking',
                    ],
                ],
            ],
            [
                'key' => 'batch-outbound-orders-create',
                'name' => '新建拣货批次',
                'name_en' => 'Create Picking Batch',
                'values' => [
                    'admin.batch-outbound-orders.store'
                ],
            ],
            [
                'key' => 'batch-outbound-orders-print-state',
                'name' => '打印状态',
                'name_en' => 'Print Status',
                'values' => [
                    'admin.batch-outbound-orders.print-state'
                ],
            ],
            [
                'key' => 'batch-outbound-orders-print-pick-list',
                'name' => '查看拣货单',
                'name_en' => 'View Picking List',
                'values' => [
                    'admin.batch-outbound-orders.print-pick-list',
                ],
            ],
            [
                'key' => 'batch-outbound-orders-print-labels',
                'name' => '批量打印标签',
                'name_en' => 'Batch Print Labels',
                'values' => [
                    'admin.batch-outbound-orders.print-labels',
                ],
            ],
            [
                'key' => 'batch-outbound-orders-show',
                'name' => '拣货批次详情',
                'name_en' => 'Picking Batch Details',
                'values' => [
                    'admin.batch-outbound-orders.show'
                ],
            ],
            [
                'key' => 'batch-outbound-orders-cancel',
                'name' => '取消拣货批次',
                'name_en' => 'Cancel Picking Batch',
                'values' => [
                    'admin.batch-outbound-orders.cancel'
                ],
            ],
            [
                'key' => 'batch-outbound-orders-finish',
                'name' => '完成拣货批次',
                'name_en' => 'Complete Picking Batch',
                'values' => [
                    'admin.batch-outbound-orders.finish'
                ],
            ],
            [
                'key' => 'batch-outbound-orders-refresh-item-count',
                'name' => '刷新订单商品数量',
                'name_en' => 'Refresh Order Item Count',
                'values' => [
                    'admin.batch-outbound-orders.refresh-item-count'
                ],
            ],
            [
                'key' => 'outbound-orders-finishSort',
                'name' => '出库单完成分拣',
                'name_en' => 'Complete Outbound Sorting',
                'values' => [
                    'admin.outbound-orders.finishSort'
                ],
            ],
            [
                'key' => 'outbound-orders-search',
                'name' => '扫描出库',
                'name_en' => 'Scan Outbound',
                'values' => [
                    'admin.outbound-orders.search',
                    'admin.scan-order.index',
                    'admin.scan-order.batch-charge',
                    'admin.scan-order.charge',
                    'admin.scan-order.revert',
                    'admin.scan-order.apply-packing-material',
                    'admin.scan-order.update',
                    'admin.scan-order.shipping-channel-transform',
                    'admin.scan-order.updateGeometryScan',
                ],
                'depend_permissions' => [
                    'packing-materials-index',
                ],
                'related_menus' => [
                    'logistics-management' => [
                        'scan-order',
                        'geometry-scan-order',
                    ],
                ],
            ],
            [
                'key' => 'batch-outbound-orders-batch-sort-with-robot',
                'name' => '批量提交机器人分拣',
                'name_en' => 'Batch Submit Robot Sorting',
                'values' => [
                    'admin.batch-outbound-orders.batch-sort-with-robot'
                ],
            ],
            [
                'key' => 'batch-outbound-orders-sort-with-robot',
                'name' => '提交机器人分拣',
                'name_en' => 'Submit Robot Sorting',
                'values' => [
                    'admin.batch-outbound-orders.sort-with-robot'
                ],
            ],
            [
                'key' => 'batch-outbound-orders-resend-robot-sort',
                'name' => '重新推送拣货作业到机器人',
                'name_en' => 'Resend Picking Job to Robot',
                'values' => [
                    'admin.batch-outbound-orders.resend-robot-sort'
                ],
            ],
            [
                'key' => 'batch-outbound-orders-cancel-robot-sort',
                'name' => '取消机器人分拣（终止拣货）',
                'name_en' => 'Cancel Robot Sorting (Terminate Picking)',
                'values' => [
                    'admin.batch-outbound-orders.cancel-robot-sort'
                ],
            ],
            [
                'key' => 'batch-outbound-orders-remove-order-from-robot-sort',
                'name' => '从机器人分拣移除订单',
                'name_en' => 'Remove Order from Robot Sorting',
                'values' => [
                    'admin.batch-outbound-orders.remove-order-from-robot-sort'
                ],
            ],
            [
                'key' => 'batch-outbound-orders-get-robot-sort-status',
                'name' => '查询机器人分拣状态',
                'name_en' => 'Query Robot Sorting Status',
                'values' => [
                    'admin.batch-outbound-orders.get-robot-sort-status'
                ],
            ],
            [
                'key' => 'robot-robot-scan-order',
                'name' => '扫描机器人出库单',
                'name_en' => 'Scan Robot Outbound Order',
                'values' => [
                    'admin.robot.robot-scan-order'
                ],
                'depend_permissions' => [
                    'packing-materials-index',
                    'outbound-orders-search',
                ],
                'related_menus' => [
                    'robot-management' => [
                        'robot-scan-order',
                    ],
                ],
            ],
            [
                'key' => 'batch-outbound-orders-cancel-hybrid-picking',
                'name' => '取消混合拣货作业（终止拣货） ',
                'name_en' => 'Cancel Hybrid Picking Job (Terminate Picking)',
                'values' => [
                    'admin.batch-outbound-orders.cancel-hybrid-picking'
                ],
            ],
            [
                'key' => 'hybrid-picking-order-job-status',
                'name' => '混合拣货-拣货作业统计',
                'name_en' => 'Hybrid Picking - Job Status',
                'values' => [
                    'admin.hybrid-picking.order-job-status'
                ],
                'related_menus' => [
                    'new-sorting-outbound' => [
                        'hybrid-pickup-create',
                    ],
                ],
            ],
            [
                'key' => 'hybrid-picking-get-order-job',
                'name' => '混合拣货-查询料箱拣货作业',
                'name_en' => 'Hybrid Picking - Query Tote Picking Job',
                'values' => [
                    'admin.hybrid-picking.get-order-job'
                ],
                'related_menus' => [
                    'new-sorting-outbound' => [
                        'complete-hybrid-pickup',
                    ],
                ],
            ],
            [
                'key' => 'hybrid-picking-scan-order',
                'name' => '扫描混合拣货出库单',
                'name_en' => 'Scan Hybrid Picking Outbound Order',
                'values' => [
                    'admin.hybrid-picking.scan-order'
                ],
                'depend_permissions' => [
                    'packing-materials-index',
                    'outbound-orders-search',
                ],
                'related_menus' => [
                    'new-sorting-outbound' => [
                        'hybrid-picking-scan',
                    ],
                ],
            ],
            [
                'key' => 'hybrid-picking-order-job-result',
                'name' => '混合拣货-作业拣货结果提交',
                'name_en' => 'Hybrid Picking - Job Picking Result Submission',
                'values' => [
                    'admin.hybrid-picking.order-job-result',
                    'admin.hybrid-picking.complete-task',
                ],
            ],
        ]
    ],
    [
        'key' => 'return-orders',
        'name' => '退件订单',
        'name_en' => 'Return Orders',
        'children' => [
            [
                'key' => 'return-orders-index',
                'name' => '退件订单列表',
                'name_en' => 'Return Order List',
                'values' => [
                    'admin.return-orders.index'
                ],
                'related_menus' => [
                    'return-order-management' => [
                        'return-order-list',
                    ],
                ],
            ],
            [
                'key' => 'return-orders-show',
                'name' => '退件订单详情',
                'name_en' => 'Return Order Details',
                'values' => [
                    'admin.return-orders.show',
                    'admin.order-items.show'
                ],
            ],
            [
                'key' => 'order-items-put-away-shelves',
                'name' => '退件订单上架',
                'name_en' => 'Return Order Shelving',
                'values' => [
                    'admin.order-items.put-away-shelves',
                    'admin.return-orders.put-away',
                ],
                'depend_permissions' => [
                    'warehouse-storage-stock-take',
                    'warehouse-storage-stock-take-print',
                    'warehouse-entries-recommend',
                ],
                'related_menus' => [
                    'return-order-management' => [
                        'return-order-put-away',
                    ],
                ],
            ],
            [
                'key' => 'return-orders-claim',
                'name' => '退件订单认领',
                'name_en' => 'Claim Return Order',
                'values' => [
                    'admin.return-orders.claim',
                    'admin.return-orders.update'
                ],
            ],
            [
                'key' => 'return-orders-destroy',
                'name' => '退件订单删除',
                'name_en' => 'Delete Return Order',
                'values' => [
                    'admin.return-orders.destroy'
                ],
            ],
        ],
    ],
    [
        'key' => 'return-plan-entries',
        'name' => '退仓订单',
        'name_en' => 'Return Warehouse Orders',
        'children' => [
            [
                'key' => 'return-plan-entries-list',
                'name' => '退仓订单列表',
                'name_en' => 'Return Warehouse Order List',
                'values' => [
                    'admin.return-plan-entries.list',
                    'admin.return-plan-entries.show-box',
                    'admin.return-plan-entries.show'
                ],
                'related_menus' => [
                    'return-plan-management' => [
                        'return-plan-entry-list',
                    ],
                ],
            ],
            [
                'key' => 'return-plan-entries-put-away-shelves',
                'name' => '退仓订单上架',
                'name_en' => 'Return Warehouse Order Shelving',
                'values' => [
                    'admin.return-plan-entries.put-away-shelves',
                    'admin.return-plan-entries.put-away-batch-shelves',
                    'admin.return-plan-entries.search',
                ],
                'related_menus' => [
                    'return-plan-management' => [
                        'return-plan-delete',
                    ],
                ],
            ],
            [
                'key' => 'return-plan-entries-list-export-excel',
                'name' => '退仓订单导出',
                'name_en' => 'Export Return Warehouse Orders',
                'values' => [
                    'admin.return-plan-entries.list.export-excel',
                ],
            ],
            [
                'key' => 'return-plan-entry-errors-index',
                'name' => '异常货物列表',
                'name_en' => 'Abnormal Goods List',
                'values' => [
                    'admin.return-plan-entry-errors.index'
                ],
                'related_menus' => [
                    'return-plan-management' => [
                        'return-plan-entry-errors',
                    ],
                ],
            ],
            [
                'key' => 'return-plan-entry-errors-show',
                'name' => '异常货物详情',
                'name_en' => 'Abnormal Goods Details',
                'values' => [
                    'admin.return-plan-entry-errors.show'
                ]
            ],
            [
                'key' => 'return-plan-entry-errors-edit',
                'name' => '处理异常货物',
                'name_en' => 'Handle Abnormal Goods',
                'values' => [
                    'admin.return-plan-entry-errors.edit',
                    'admin.return-plan-entry-errors.update',
                ]
            ],
            [
                'key' => 'return-plan-entry-errors-charge',
                'name' => '异常货物换标上架',
                'name_en' => 'Relabel Abnormal Goods',
                'values' => [
                    'admin.return-plan-entry-errors.charge-barcode-put-away',
                ]
            ],
            [
                'key' => 'return-plan-entry-errors-claim',
                'name' => '异常货物认领上架',
                'name_en' => 'Claim Abnormal Goods',
                'values' => [
                    'admin.return-plan-entry-errors.claim-barcode-put-away',
                ]
            ],
            [
                'key' => 'return-plan-entry-errors-destroy',
                'name' => '删除异常货物',
                'name_en' => 'Delete Abnormal Goods',
                'values' => [
                    'admin.return-plan-entry-errors.destroy'
                ]
            ],
        ],
    ],
    [
        'key' => 'return-plan-scan',
        'name' => '退仓扫描入库',
        'name_en' => 'Return Warehouse Scanning',
        'children' => [
            [
                'key' => 'return-plan-entries-index',
                'name' => '退仓入库扫描',
                'name_en' => 'Return Warehouse Scanning',
                'values' => [
                    'admin.return-plan-entries.index',
                    'admin.return-plan-entries.search',
                    'admin.return-plan-entries.warehouse',
                ],
                'depend_permissions' => [
                    'warehouse-storage-get-stock-take',
                    'commodities-index',
                    'warehouse-storage-stock-take',
                    'warehouse-entries-recommend',
                    'warehouse-storage-stock-take-print',
                ],
                'related_menus' => [
                    'return-plan-management' => [
                        'return-plan-entry-scan',
                    ],
                ],
            ],
            [
                'key' => 'return-plan-entries-print-label',
                'name' => '打印Label',
                'name_en' => 'Print Label',
                'values' => [
                    'admin.return-plan-entries.print-label'
                ]
            ],
        ]
    ],
    [
        'key' => 'truck',
        'name' => '卡车服务',
        'name_en' => 'Truck Services',
        'children' => [
            [
                'key' => 'truck.queries-index',
                'name' => '询价单查询',
                'name_en' => 'Inquiry Query',
                'values' => [
                    'admin.truck.queries.index',
                    'admin.truck.queries.view',
                    'admin.truck.queries.show',
                    'admin.truck.queries.search',
                ],
                'related_menus' => [
                    'truck-service' => [
                        'truck-service-inquiry-list',
                    ],
                ],
            ],
            [
                'key' => 'truck.queries-update',
                'name' => '询价单报价',
                'name_en' => 'Inquiry Quotation',
                'values' => [
                    'admin.truck.queries.update'
                ],
            ],
            [
                'key' => 'truck-deliveries-index',
                'name' => '送货单查询',
                'name_en' => 'Delivery Order Query',
                'values' => [
                    'admin.truck.deliveries.index',
                    'admin.truck.deliveries.view',
                    'admin.truck.deliveries.show',
                ],
                'related_menus' => [
                    'truck-service' => [
                        'truck-service-delivery-list',
                    ],
                ],
            ],
            [
                'key' => 'truck-deliveries-update',
                'name' => '送货单更新',
                'name_en' => 'Delivery Order Update',
                'values' => [
                    'admin.truck.deliveries.update'
                ],
                'depend_permissions' => [
                    'truck.queries-index',
                ],
            ],
            [
                'key' => 'truck-inbound-orders-index',
                'name' => '库内操作单查询',
                'name_en' => 'Warehouse Operation Order Query',
                'values' => [
                    'admin.truck.inbound-orders.index',
                    'admin.truck.inbound-orders.view',
                    'admin.truck.inbound-orders.show'
                ],
                'related_menus' => [
                    'truck-service' => [
                        'truck-service-inbound-outbound-orders',
                    ],
                ],
            ],
            [
                'key' => 'truck-inbound-orders-update',
                'name' => '库内操作单操作',
                'name_en' => 'Warehouse Operation Order Action',
                'values' => [
                    'admin.truck.inbound-orders.update',
                    'admin.truck.inbound-orders.destroy',
                ],
            ],
            [
                'key' => 'truck-outbound-orders-index',
                'name' => '操作条目查询',
                'name_en' => 'Operation Item Query',
                'values' => [
                    'admin.truck.outbound-orders.index',
                    'admin.truck.outbound-orders.view',
                    'admin.truck.outbound-orders.show',
                ],
            ],
            [
                'key' => 'truck-outbound-orders-update',
                'name' => '操作条目操作',
                'name_en' => 'Operation Item Action',
                'values' => [
                    'admin.truck.outbound-orders.update',
                ],
            ],
        ],
    ],
    [
        'key' => 'robot',
        'name' => '机器人服务',
        'name_en' => 'Robot Services',
        'children' => [
            [
                'key' => 'robot-robot-putaway-jobs-index',
                'name' => '查看上架作业',
                'name_en' => 'View Putaway Jobs',
                'values' => [
                    'admin.robot.robot-putaway-jobs.index',
                    'admin.robot.robot-putaway-job.detail',
                    'admin.robot.robot-putaway-job.task',
                ],
                'related_menus' => [
                    'robot-management' => [
                        'robot-putaway-jobs',
                    ],
                ],
            ],
            [
                'key' => 'robot-robot-order-jobs-index',
                'name' => '查看拣货作业',
                'name_en' => 'View Picking Jobs',
                'values' => [
                    'admin.robot.robot-order-jobs.index',
                    'admin.robot.robot-order-jobs.task',
                ],
                'related_menus' => [
                    'robot-management' => [
                        'robot-pickup-jobs',
                        'robot-pickup-failed-orders',
                    ],
                ],
            ],
            [
                'key' => 'robot-robot-totes-index',
                'name' => '查看机器人料箱',
                'name_en' => 'View Robot Bins',
                'values' => [
                    'admin.robot.robot-totes.index',
                    'admin.robot.robot-tote-bins.index',
                    'admin.robot.robot-tote.detail',
                ],
                'related_menus' => [
                    'robot-management' => [
                        'robot-tote-list',
                    ],
                ],
            ],
            [
                'key' => 'robot-event-logs-index',
                'name' => '查询机器人作业日志',
                'name_en' => 'Query Robot Job Logs',
                'values' => [
                    'admin.robot.event-logs.index'
                ],
                'related_menus' => [
                    'robot-management' => [
                        'robot-event-logs',
                    ],
                ],
            ],
        ]
    ],
    [
        'key' => 'hybrid-picking',
        'name' => '混合拣货服务',
        'name_en' => 'Hybrid Picking Services',
        'children' => [
            [
                'key' => 'hybrid-picking-order-jobs-index',
                'name' => '查看拣货作业',
                'name_en' => 'View Picking Jobs',
                'values' => [
                    'admin.hybrid-picking.order-jobs.index',
                    'admin.hybrid-picking.order-job-tasks',
                ],
                'related_menus' => [
                    'new-sorting-outbound' => [
                        'hybrid-picking-job-list',
                        'hybrid-picking-failed-list',
                        'hybrid-picking-wait-scan',
                    ],
                ],
            ],
            [
                'key' => 'hybrid-picking-event-logs-index',
                'name' => '查询混合拣货作业日志',
                'name_en' => 'Query Hybrid Picking Job Logs',
                'values' => [
                    'admin.hybrid-picking.event-logs.index'
                ],
                'related_menus' => [
                    'new-sorting-outbound' => [
                        'hybrid-picking-event-logs',
                    ],
                ],
            ],
            [
                'key' => 'hybrid-picking-resort-status',
                'name' => '混合拣货-二次分拣统计',
                'name_en' => 'Hybrid Picking - Resort Status',
                'values' => [
                    'admin.hybrid-picking.resort-status'
                ],
            ],
            [
                'key' => 'hybrid-picking-resort-get',
                'name' => '混合拣货-二次分拣领取',
                'name_en' => 'Hybrid Picking - Resort Get',
                'values' => [
                    'admin.hybrid-picking.resort-get'
                ],
            ],
            [
                'key' => 'hybrid-picking-resort-query',
                'name' => '混合拣货-二次分拣查询',
                'name_en' => 'Hybrid Picking - Resort Query',
                'values' => [
                    'admin.hybrid-picking.resort-query'
                ],
            ],
            [
                'key' => 'hybrid-picking-resort-finish',
                'name' => '混合拣货-二次分拣完成',
                'name_en' => 'Hybrid Picking - Resort Finish',
                'values' => [
                    'admin.hybrid-picking.resort-finish'
                ],
                'related_menus' => [
                    'new-sorting-outbound' => [
                        'hybrid-picking-job-resort-finish',
                    ],
                ],
            ],
            [
                'key' => 'hybrid-picking-resort-scan-tote',
                'name' => '混合拣货-二次分拣-扫描料箱',
                'name_en' => 'Hybrid Picking - Resort Scan Tote',
                'values' => [
                    'admin.hybrid-picking.resort-scan-tote'
                ],
                'related_menus' => [
                    'new-sorting-outbound' => [
                        'hybrid-picking-job-resort',
                    ],
                ],
            ],
            [
                'key' => 'hybrid-picking-resort-scan-wall',
                'name' => '混合拣货-二次分拣-扫描分拣墙',
                'name_en' => 'Hybrid Picking - Resort Scan Wall',
                'values' => [
                    'admin.hybrid-picking.resort-scan-wall'
                ],
            ],
            [
                'key' => 'hybrid-picking-resort-scan-barcode',
                'name' => '混合拣货-二次分拣-扫描产品',
                'name_en' => 'Hybrid Picking - Resort Scan Barcode',
                'values' => [
                    'admin.hybrid-picking.resort-scan-barcode'
                ],
            ],
            [
                'key' => 'hybrid-picking-status',
                'name' => '混合拣货-统计（状态与分拣墙）',
                'name_en' => 'Hybrid Picking - Status',
                'values' => [
                    'admin.hybrid-picking.status',
                ],
                'related_menus' => [
                    'new-sorting-outbound' => [
                        'hybrid-picking-status',
                    ],
                ],
            ],
        ]
    ],
    [
        'key' => 'messages',
        'name' => '站内消息',
        'name_en' => 'Internal Messages',
        'children' => [
            [
                'key' => 'messages-index',
                'name' => '站内消息列表',
                'name_en' => 'Internal Message List',
                'values' => [
                    'admin.messages.index',
                    'admin.messages.show',
                    'admin.messages.update',
                    'admin.messages.destroy',
                    'admin.messages.destroy-storage'
                ],
                'related_menus' => [
                    'message-management' => [
                        'messages',
                    ],
                ],
            ],
            [
                'key' => 'reminder-sorting-index',
                'name' => '提醒管理员进行分拣',
                'name_en' => 'Remind Admin for Sorting',
                'values' => [
                    'admin.reminder-sorting.index',
                ],
            ]
        ],
    ],
    [
        'key' => 'support-tickets',
        'name' => '工单',
        'name_en' => 'Support Tickets',
        'children' => [
            [
                'key' => 'support-tickets-index',
                'name' => '工单列表',
                'name_en' => 'Ticket List',
                'values' => [
                    'admin.support-tickets.index'
                ],
                'related_menus' => [
                    'message-management' => [
                        'support-tickets-list',
                    ],
                ],
            ],
            [
                'key' => 'support-tickets-show',
                'name' => '工单详情',
                'name_en' => 'Ticket Details',
                'values' => [
                    'admin.support-tickets.show'
                ],
            ],
            [
                'key' => 'support-tickets-compensate',
                'name' => '工单赔付',
                'name_en' => 'Ticket Compensation',
                'values' => [
                    'admin.support-tickets.compensate'
                ],
            ],
            [
                'key' => 'support-tickets-change-status',
                'name' => '处理工单',
                'name_en' => 'Handle Ticket',
                'values' => [
                    'admin.support-tickets.change-status',
                    'admin.support-tickets.close',
                    'admin.support-tickets.reply',
                    'admin.support-tickets.edit',
                    'admin.support-tickets.update',
                ],
            ],
        ],
    ],
    [
        'key' => 'user-panel-transfer',
        'name' => '转发前端对应用户面板的请求',
        'name_en' => 'Forward User Panel Requests',
        'children' => [
            [
                'key' => 'user-panel-reset-discounts-transfer',
                'name' => '删除/重置用户折扣数据',
                'name_en' => 'Delete/Reset User Discounts',
                'values' => [
                    'admin.user-panel.reset-discounts-transfer',
                ],
            ],
            [
                'key' => 'user-panel-take-discounts-transfer',
                'name' => '获取用户折扣数据',
                'name_en' => 'Get User Discounts',
                'values' => [
                    'admin.user-panel.take-discounts-transfer',
                ],
            ],
            [
                'key' => 'user-panel-save-discounts-transfer',
                'name' => '保存用户折扣数据',
                'name_en' => 'Save User Discounts',
                'values' => [
                    'admin.user-panel.save-discounts-transfer',
                ],
            ],
            [
                'key' => 'user-panel-confirm-discounts-transfer',
                'name' => '审核用户折扣数据',
                'name_en' => 'Review User Discounts',
                'values' => [
                    'admin.user-panel.confirm-discounts-transfer',
                ],
            ],
            [
                'key' => 'user-panel-take-vendors-transfer',
                'name' => '获取用户渠道配置',
                'name_en' => 'Get User Channel Config',
                'values' => [
                    'admin.user-panel.take-vendors-transfer',
                ],
            ],
            [
                'key' => 'user-panel-save-vendors-transfer',
                'name' => '保存用户渠道配置',
                'name_en' => 'Save User Channel Config',
                'values' => [
                    'admin.user-panel.save-vendors-transfer',
                ],
            ],
            [
                'key' => 'user-panel-confirm-vendors-transfer',
                'name' => '审核用户渠道配置',
                'name_en' => 'Review User Channel Config',
                'values' => [
                    'admin.user-panel.confirm-vendors-transfer',
                ],
            ],
            [
                'key' => 'user-panel-reset-vendors-transfer',
                'name' => '重置用户渠道配置',
                'name_en' => 'Reset User Channel Config',
                'values' => [
                    'admin.user-panel.reset-vendors-transfer',
                ],
            ],
            [
                'key' => 'user-panel-take-discount-tests-transfer',
                'name' => '获取用户考核参数',
                'name_en' => 'Get User Assessment Params',
                'values' => [
                    'admin.user-panel.take-discount-tests-transfer',
                ],
            ],
            [
                'key' => 'user-panel-save-discount-tests-transfer',
                'name' => '保存用户考核参数',
                'name_en' => 'Save User Assessment Params',
                'values' => [
                    'admin.user-panel.save-discount-tests-transfer',
                ],
            ],
            [
                'key' => 'user-panel-confirm-discount-tests-transfer',
                'name' => '确认用户考核参数',
                'name_en' => 'Confirm User Assessment Params',
                'values' => [
                    'admin.user-panel.confirm-discount-tests-transfer',
                ],
            ],
            [
                'key' => 'user-panel-get-users-transfer',
                'name' => '获取用户账期',
                'name_en' => 'Get User Payment Terms',
                'values' => [
                    'admin.user-panel.get-users-transfer',
                ],
            ],
            [
                'key' => 'user-panel-save-users-transfer',
                'name' => '保存用户账期',
                'name_en' => 'Save User Payment Terms',
                'values' => [
                    'admin.user-panel.save-users-transfer',
                ],
            ],
            [
                'key' => 'user-panel-take-invoices-to-bills-transfer',
                'name' => '获取用户账单',
                'name_en' => 'Get User Bills',
                'values' => [
                    'admin.user-panel.take-invoices-to-bills-transfer',
                ],
                'related_menus' => [
                    'financial-management' => [
                        'user-statements-bill-list',
                    ],
                ],
            ],
            [
                'key' => 'user-panel-export-invoices-transfer',
                'name' => '导出用户账单',
                'name_en' => 'Export User Bills',
                'values' => [
                    'admin.user-panel.export-invoices-transfer',
                    'admin.user-panel.export-invoices-transfer.export-excel',
                ],
            ],
            [
                'key' => 'user-panel-take-statements-transfer',
                'name' => '查看用户流水',
                'name_en' => 'View User Transactions',
                'values' => [
                    'admin.user-panel.take-statements-transfer',
                ],
                'related_menus' => [
                    'financial-management' => [
                        'user-statements',
                    ],
                ],
            ],
            [
                'key' => 'user-panel-export-statements-transfer',
                'name' => '导出用户流水',
                'name_en' => 'Export User Transactions',
                'values' => [
                    'admin.user-panel.export-statements-transfer',
                    'admin.user-panel.export-statements-transfer.export-excel',
                ],
            ],
            [
                'key' => 'user-panel-take-vendors-template-transfer',
                'name' => '动态获取设置显示模板',
                'name_en' => 'Get Dynamic Display Template',
                'values' => [
                    'admin.user-panel.take-vendors-template-transfer',
                ],
            ],
            [
                'key' => 'user-panel-take-truck-charges-transfer',
                'name' => '获取卡车收费项',
                'name_en' => 'Get Truck Charges',
                'values' => [
                    'admin.user-panel.take-truck-charges-transfer'
                ],
            ],
            [
                'key' => 'user-panel-save-truck-charges-transfer',
                'name' => '保存卡车收费项',
                'name_en' => 'Save Truck Charges',
                'values' => [
                    'admin.user-panel.save-truck-charges-transfer'
                ],
            ],
            [
                'key' => 'user-panel-get-charge-packages-transfer',
                'name' => '获取计费套餐',
                'name_en' => 'Get Charge Packages',
                'values' => [
                    'admin.user-panel.get-charge-packages-transfer'
                ],
                'related_menus' => [
                    'system-setting' => [
                        'charge-packages',
                    ],
                ],
            ],
            [
                'key' => 'user-panel-get-charge-items-transfer',
                'name' => '获取计费项目',
                'name_en' => 'Get Charge Items',
                'values' => [
                    'admin.user-panel.get-charge-items-transfer'
                ],
            ],
            [
                'key' => 'user-panel-save-charge-packages-transfer',
                'name' => '保存计费套餐',
                'name_en' => 'Save Charge Packages',
                'values' => [
                    'admin.user-panel.save-charge-packages-transfer'
                ],
            ],
            [
                'key' => 'user-panel-save-charge-items-transfer',
                'name' => '保存计费项目',
                'name_en' => 'Save Charge Items',
                'values' => [
                    'admin.user-panel.save-charge-items-transfer'
                ],
            ],
            [
                'key' => 'user-panel-update-charge-items-transfer',
                'name' => '更新计费项目',
                'name_en' => 'Update Charge Items',
                'values' => [
                    'admin.user-panel.update-charge-items-transfer'
                ],
            ],
            [
                'key' => 'user-panel-delete-charge-items-transfer',
                'name' => '重置计费项目',
                'name_en' => 'Reset Charge Items',
                'values' => [
                    'admin.user-panel.delete-charge-items-transfer'
                ],
            ],
        ],
    ],
    [
        'key' => 'charge-orders',
        'name' => '充值管理',
        'name_en' => 'Charge Management',
        'children' => [
            [
                'key' => 'charge-orders-index',
                'name' => '充值记录列表',
                'name_en' => 'Charge Orders List',
                'values' => [
                    'admin.charge-orders.index'
                ],
                'related_menus' => [
                    'financial-management' => [
                        'order-rebilling-customer-charge-records',
                    ],
                ],
            ],
            [
                'key' => 'charge-orders-index-export-excel',
                'name' => '充值记录列表导出',
                'name_en' => 'Charge Orders List Export',
                'values' => [
                    'admin.charge-orders.index.export-excel'
                ],
            ],
            [
                'key' => 'charge-orders-show',
                'name' => '充值记录详情',
                'name_en' => 'Charge Order Details',
                'values' => [
                    'admin.charge-orders.show'
                ],
            ],
            [
                'key' => 'charge-orders-approve',
                'name' => '线下充值审核通过',
                'name_en' => 'Approve Offline Charge',
                'values' => [
                    'admin.charge-orders.approve'
                ],
            ],
            [
                'key' => 'charge-orders-reject',
                'name' => '线下充值审核拒绝',
                'name_en' => 'Reject Offline Charge',
                'values' => [
                    'admin.charge-orders.reject'
                ],
            ],
            [
                'key' => 'charge-orders-invoice-approve',
                'name' => '开票申请审核通过',
                'name_en' => 'Approve Invoice Application',
                'values' => [
                    'admin.charge-orders.invoice-approve'
                ],
            ],
            [
                'key' => 'charge-orders-invoice-reject',
                'name' => '开票申请审核拒绝',
                'name_en' => 'Reject Invoice Application',
                'values' => [
                    'admin.charge-orders.invoice-reject'
                ],
            ],
            [
                'key' => 'offline-charge-create',
                'name' => '线下充值申请',
                'name_en' => 'Offline Charge Create',
                'values' => [
                    'admin.offline-charge.store'
                ],
                'related_menus' => [
                    'financial-management' => [
                        'offline-charge',
                    ],
                ],
            ],
            [
                'key' => 'offline-charge-update',
                'name' => '线下充值修改',
                'name_en' => 'Offline Charge Update',
                'values' => [
                    'admin.offline-charge.update'
                ],
            ],
            [
                'key' => 'offline-charge-bank-accounts',
                'name' => '线下充值账户信息',
                'name_en' => 'Offline Charge Bank Accounts',
                'values' => [
                    'admin.offline-charge.bank-accounts'
                ],
            ],
            [
                'key' => 'offline-charge-confirm',
                'name' => '线下充值确认提交',
                'name_en' => 'Offline Charge Confirm',
                'values' => [
                    'admin.offline-charge.confirm'
                ],
            ],
            [
                'key' => 'offline-charge-revert',
                'name' => '线下充值撤回草稿',
                'name_en' => 'Offline Charge Revert',
                'values' => [
                    'admin.offline-charge.revert'
                ],
            ],
            [
                'key' => 'offline-charge-resubmit',
                'name' => '线下充值重新提交',
                'name_en' => 'Offline Charge Resubmit',
                'values' => [
                    'admin.offline-charge.resubmit'
                ],
            ],
            [
                'key' => 'offline-charge-destroy',
                'name' => '线下充值删除',
                'name_en' => 'Offline Charge Destroy',
                'values' => [
                    'admin.offline-charge.destroy'
                ],
            ],
        ]
    ],
    [
        'key' => 'user-statements',
        'name' => '账单与金额流水',
        'name_en' => 'Billing & Transactions',
        'children' => [
            [
                'key' => 'user-statements-index',
                'name' => '金额流水列表',
                'name_en' => 'Transaction List',
                'values' => [
                    'admin.user-statements.index'
                ],
            ],
            [
                'key' => 'user-statements-index-export-excel',
                'name' => '金额流水导出',
                'name_en' => 'Export Transactions',
                'values' => [
                    'admin.user-statements.index.export-excel'
                ],
            ],
            [
                'key' => 'user-statements-bill',
                'name' => '欠费账单列表',
                'name_en' => 'Overdue Bills List',
                'values' => [
                    'admin.user-statements.bill'
                ],
            ],
            [
                'key' => 'user-statements-create',
                'name' => '订单补扣/客户充值',
                'name_en' => 'Order Adjustment/Customer Recharge',
                'values' => [
                    'admin.user-statements.create',
                    'admin.user-statements.store',
                ],
            ],
        ],
    ],
    [
        'key' => 'statistics',
        'name' => '数据统计',
        'name_en' => 'Statistics',
        'children' => [
            [
                'key' => 'statistical-data-outbound-orders',
                'name' => '出库订单统计',
                'name_en' => 'Outbound Order Statistics',
                'values' => [
                    'admin.statistical-data.outbound-orders'
                ],
            ],
            [
                'key' => 'statistical-data-profit-cashed-out',
                'name' => '销售提成提现统计',
                'name_en' => 'Sales Commission Withdrawal Stats',
                'values' => [
                    'admin.statistical-data.profit-cashed-out'
                ],
            ],
            [
                'key' => 'statistical-data-profit-details',
                'name' => '销售提成详情统计',
                'name_en' => 'Sales Commission Details Stats',
                'values' => [
                    'admin.statistical-data.profit-details'
                ],
            ],
            [
                'key' => 'statistical-data-profit-statements',
                'name' => '销售提成统计',
                'name_en' => 'Sales Commission Statistics',
                'values' => [
                    'admin.statistical-data.profit-statements'
                ],
            ],
            [
                'key' => 'statistical-data-return-plan-entries',
                'name' => '退仓计划统计',
                'name_en' => 'Return Warehouse Plan Statistics',
                'values' => [
                    'admin.statistical-data.return-plan-entries'
                ],
            ],
            [
                'key' => 'statistical-data-sales-performances',
                'name' => '销售业绩统计',
                'name_en' => 'Sales Performance Statistics',
                'values' => [
                    'admin.statistical-data.sales-performances'
                ],
            ],
            [
                'key' => 'statistical-data-user-bills',
                'name' => '欠费账单统计',
                'name_en' => 'Overdue Bills Statistics',
                'values' => [
                    'admin.statistical-data.user-bills'
                ],
            ],
        ],
    ],
    [
        'key' => 'tools',
        'name' => '系统工具',
        'name_en' => 'System Tools',
        'children' => [
            [
                'key' => 'daily-orders-index',
                'name' => '每日检视',
                'name_en' => 'Daily Review',
                'values' => [
                    'admin.daily-orders.index'
                ],
                'related_menus' => [
                    'logistics-management' => [
                        'daily-review',
                    ],
                ],
            ],
            [
                'key' => 'manifests-create',
                'name' => '生成当前Manifests',
                'name_en' => 'Generate Manifests',
                'values' => [
                    'admin.manifests.index',
                    'admin.manifests.create',
                    'admin.manifests.store',
                    'admin.manifests.edit',
                    'admin.manifests.update',
                ],
            ],
            [
                'key' => 'shipping-channels-index',
                'name' => '渠道列表',
                'name_en' => 'Channel List',
                'values' => [
                    'admin.shipping-channels.index'
                ],
                'related_menus' => [
                    'system-setting' => [
                        'shipping-channels-setting',
                    ],
                ],
            ],
            [
                'key' => 'shipping-channels-batch-query-warehouse-channels',
                'name' => '批量查询仓库渠道列表',
                'name_en' => 'Batch Query Warehouse Channels',
                'values' => [
                    'admin.shipping-channels.batch-query-warehouse-channels'
                ],
            ],
            [
                'key' => 'packing-materials-index',
                'name' => '包材列表',
                'name_en' => 'Packing Materials List',
                'values' => [
                    'admin.packing-materials.index'
                ],
                'related_menus' => [
                    'system-setting' => [
                        'packing-materials-setting',
                    ],
                ],
            ],
            [
                'key' => 'packing-materials-show',
                'name' => '包材详情',
                'name_en' => 'Packing Material Details',
                'values' => [
                    'admin.packing-materials.show'
                ],
            ],
            [
                'key' => 'packing-materials-create',
                'name' => '新建包材',
                'name_en' => 'Create Packing Material',
                'values' => [
                    'admin.packing-materials.create',
                    'admin.packing-materials.store',
                ],
            ],
            [
                'key' => 'packing-materials-edit',
                'name' => '修改包材',
                'name_en' => 'Edit Packing Material',
                'values' => [
                    'admin.packing-materials.edit',
                    'admin.packing-materials.update',
                ],
            ],
            [
                'key' => 'packing-materials-destroy',
                'name' => '删除包材',
                'name_en' => 'Delete Packing Material',
                'values' => [
                    'admin.packing-materials.destroy',
                ],
            ],
            [
                'key' => 'packing-material-stocks-index',
                'name' => '包材库存列表',
                'name_en' => 'Packing Material Stocks List',
                'values' => [
                    'admin.packing-material-stocks.index'
                ],
                'depend_permissions' => [
                    'packing-materials-index',
                ],
            ],
            [
                'key' => 'packing-material-stocks-change',
                'name' => '调整包材库存',
                'name_en' => 'Change Packing Material Stock',
                'values' => [
                    'admin.packing-material-stocks.change',
                ],
                'depend_permissions' => [
                    'packing-material-stocks-index',
                ],
            ],
            [
                'key' => 'warehouse-address-index',
                'name' => '仓库地址列表',
                'name_en' => 'Warehouse Address List',
                'values' => [
                    'admin.warehouse-address.index',
                ],
                'related_menus' => [
                    'system-setting' => [
                        'warehouse-address-setting',
                    ],
                ],
            ],
            [
                'key' => 'warehouse-address-set-default',
                'name' => '切换仓库',
                'name_en' => 'Switch Warehouse',
                'values' => [
                    'admin.warehouse-address.set-default',
                ],
            ],
            [
                'key' => 'warehouse-address-show',
                'name' => '仓库详情',
                'name_en' => 'Warehouse Details',
                'values' => [
                    'admin.warehouse-address.show',
                ],
            ],
            [
                'key' => 'warehouse-address-edit',
                'name' => '修改仓库',
                'name_en' => 'Edit Warehouse',
                'values' => [
                    'admin.warehouse-address.edit',
                    'admin.warehouse-address.update',
                ],
            ],
            [
                'key' => 'Ffedex-oauth2-start',
                'name' => 'FedEx鉴权',
                'name_en' => 'FedEx Authentication',
                'values' => [
                    'admin.fedex.oauth2.start'
                ],
            ],
            [
                'key' => 'Ffedex-oauth2-token',
                'name' => 'FedEx获取Token',
                'name_en' => 'Get FedEx Token',
                'values' => [
                    'admin.fedex.oauth2.token'
                ],
            ],
            [
                'key' => 'Uusps-oauth2-start',
                'name' => 'USPS鉴权',
                'name_en' => 'USPS Authentication',
                'values' => [
                    'admin.usps.oauth2.start'
                ],
            ],
            [
                'key' => 'Uusps-oauth2-token',
                'name' => 'USPS获取token',
                'name_en' => 'Get USPS Token',
                'values' => [
                    'admin.usps.oauth2.token'
                ],
            ],
            [
                'key' => 'warehouse-bind-channels-index',
                'name' => '查看仓库绑定渠道',
                'name_en' => 'View Warehouse Bound Channels',
                'values' => [
                    'admin.warehouse-bind-channels.index'
                ],
            ],
            [
                'key' => 'warehouse-bind-channels-save',
                'name' => '设置仓库绑定渠道',
                'name_en' => 'Set Warehouse Bound Channels',
                'values' => [
                    'admin.warehouse-bind-channels.save'
                ],
            ]
        ],
    ],
    [
        'key' => 'data-scope',
        'name' => '数据范围',
        'name_en' => 'Data Scope',
        'children' => [
            [
                'key' => 'filter-by-user',
                'name' => '启用客户归属',
                'name_en' => 'Filter By User',
                'values' => [
                    'admin.data-scope.filter-by-user'
                ],
            ]
        ],
    ],
    [
        'key' => 'financial-transactions',
        'name' => '财务操作',
        'name_en' => 'Financial Transactions',
        'children' => [
            [
                'key' => 'financial-transactions-index',
                'name' => '操作记录列表',
                'name_en' => 'Financial Transactions List',
                'values' => [
                    'admin.financial-transactions.index',
                    'admin.financial-transactions.show'
                ],
                'related_menus' => [
                    'financial-management' => [
                        'order-rebilling-customer-operation-logs',
                    ],
                ],
            ],
            [
                'key' => 'financial-transactions-export-excel',
                'name' => '操作记录导出',
                'name_en' => 'Financial Transactions Export',
                'values' => [
                    'admin.financial-transactions.index.export-excel',
                ],
            ],
            [
                'key' => 'financial-transactions-virtual-recharges',
                'name' => '虚拟充值',
                'name_en' => 'Financial Transactions Virtual Recharge',
                'values' => [
                    'admin.financial-transactions.virtual-recharges',
                    'admin.financial-transactions.submit',
                    'admin.financial-transactions.reviewer',
                    'admin.financial-transactions.duplicate',
                    'admin.financial-transactions.revert',
                    'admin.financial-transactions.edit',
                    'admin.financial-transactions.update',
                    'admin.financial-transactions.destroy',
                ],
                'related_menus' => [
                    'financial-management' => [
                        'order-rebilling-customer-recharge',
                    ],
                ],
            ],
            [
                'key' => 'financial-transactions-refunds',
                'name' => '返款',
                'name_en' => 'Financial Transactions Refund',
                'values' => [
                    'admin.financial-transactions.refunds',
                    'admin.financial-transactions.refunds.batch',
                    'admin.financial-transactions.submit',
                    'admin.financial-transactions.reviewer',
                    'admin.financial-transactions.duplicate',
                    'admin.financial-transactions.revert',
                    'admin.financial-transactions.edit',
                    'admin.financial-transactions.update',
                    'admin.financial-transactions.destroy'
                ],
            ],
            [
                'key' => 'financial-transactions-surcharges',
                'name' => '额外扣款',
                'name_en' => 'Financial Transactions Surcharge',
                'values' => [
                    'admin.financial-transactions.surcharges',
                    'admin.financial-transactions.surcharges.batch',
                    'admin.financial-transactions.charge-items',
                    'admin.financial-transactions.confirm',
                    'admin.financial-transactions.revert',
                    'admin.financial-transactions.edit',
                    'admin.financial-transactions.update',
                    'admin.financial-transactions.destroy',
                ],
            ],
            [
                'key' => 'financial-transactions-review',
                'name' => '操作记录审核',
                'name_en' => 'Financial Transactions Review',
                'values' => [
                    'admin.financial-transactions.approve',
                    'admin.financial-transactions.reject'
                ],
            ],
        ],
    ],
    [
        'key' => 'daily-tasks',
        'name' => '每日任务',
        'name_en' => 'Daily Tasks',
        'children' => [
            [
                'key' => 'daily-tasks-index',
                'name' => '每日任务列表',
                'name_en' => 'Daily Tasks List',
                'values' => [
                    'admin.daily-tasks.index',
                ],
                'related_menus' => [
                    'daily-tasks' => [
                        'daily-task-list',
                    ],
                ],
            ],
            [
                'key' => 'daily-task-auto-outbound',
                'name' => '每日自动出库',
                'name_en' => 'Daily Task Auto Outbound',
                'values' => [
                    'admin.daily-tasks.auto-outbound',
                ],
            ],
            [
                'key' => 'daily-task-auto-outbound-on1',
                'name' => '每日自动出库 ON1',
                'name_en' => 'Daily Task Auto Outbound ON1',
                'values' => [
                    'admin.daily-tasks.auto-outbound-on1',
                ],
            ],
        ],
    ],
];
// @codingStandardsIgnoreEnd
