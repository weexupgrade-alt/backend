<?php

return [
    [
        'key' => 'accounts',
        'name' => '账号',
        'children' => [
            [
                'key' => 'admin-users-index',
                'name' => '管理员列表',
                'values' => [
                    'admin.admin-users.index',
                    'admin.admin-users.user-manager',
                ],
            ],
            // [
            //     'key' => 'admin-users-show',
            //     'name' => '管理员详情',
            //     'values' => [
            //         'admin.admin-users.show',
            //     ],
            // ],
            [
                'key' => 'admin-users-create',
                'name' => '新建管理员',
                'values' => [
                    'admin.admin-users.create',
                    'admin.admin-users.store'
                ],
            ],
            [
                'key' => 'admin-users-edit',
                'name' => '修改管理员',
                'values' => [
                    'admin.admin-users.edit',
                    'admin.admin-users.update',
                    'admin.admin-users.assign-user',
                    'admin.admin-users.assigned-users'
                ],
            ],
            [
                'key' => 'admin-users-sync-permissions',
                'name' => '自定义管理员权限',
                'values' => [
                    'admin.admin-users.sync-permissions',
                ],
            ],
            [
                'key' => 'admin-users-destroy',
                'name' => '删除管理员',
                'values' => [
                    'admin.admin-users.destroy'
                ],
            ],
            [
                'key' => 'admin-roles-index',
                'name' => '管理员角色列表',
                'values' => [
                    'admin.admin-roles.index',
                ],
            ],
            // [
            //     'key' => 'admin-roles-show',
            //     'name' => '管理员角色详情',
            //     'values' => [
            //         'admin.admin-roles.show'
            //     ],
            // ],
            [
                'key' => 'admin-roles-create',
                'name' => '新建管理员角色',
                'values' => [
                    'admin.admin-roles.create',
                    'admin.admin-roles.store'
                ],
            ],
            [
                'key' => 'admin-roles-edit',
                'name' => '修改管理员角色',
                'values' => [
                    'admin.admin-roles.edit',
                    'admin.admin-roles.update',
                ],
            ],
            [
                'key' => 'admin-roles-destroy',
                'name' => '删除管理员角色',
                'values' => [
                    'admin.admin-roles.destroy'
                ],
            ],
        ]
    ],
    [
        'key' => 'users',
        'name' => '客户',
        'children' => [
            [
                'key' => 'users-full-access',
                'name' => '完整数据访问',
                'values' => [
                    'admin.users.full-access'
                ],
            ],
            [
                'key' => 'users-index',
                'name' => '客户列表',
                'values' => [
                    'admin.users.index',
                    'admin.users.show'
                ],
            ],
            [
                'key' => 'users-edit',
                'name' => '修改客户',
                'values' => [
                    'admin.users.edit',
                    'admin.users.update'
                ],
            ],
            [
                'key' => 'users-change-state',
                'name' => '修改客户状态',
                'values' => [
                    'admin.users.change-state',
                    'admin.users.show-change-state'
                ],
            ],
            [
                'key' => 'users-showDiscounts',
                'name' => '查看客户折扣',
                'values' => [
                    'admin.users.showDiscounts',
                    'admin.users.saveDiscounts'
                ],
            ],
            [
                'key' => 'users-reviewDiscounts',
                'name' => '审核用户折扣',
                'values' => [
                    'admin.users.reviewDiscounts'
                ],
            ],
            [
                'key' => 'users-login',
                'name' => '使用该客户登录',
                'values' => [
                    'admin.users.login'
                ],
            ],
        ]
    ],
    [
        'key' => 'commodities',
        'name' => '小包产品',
        'children' => [
            [
                'key' => 'commodities-full-access',
                'name' => '完整数据访问',
                'values' => [
                    'admin.commodities.full-access'
                ],
            ],
            [
                'key' => 'commodities-index',
                'name' => '小包产品列表',
                'values' => [
                    'admin.commodities.index'
                ],
            ],
            [
                'key' => 'commodities-index-export-excel',
                'name' => '小包产品导出',
                'values' => [
                    'admin.commodities.index.export-excel'
                ],
            ],
            [
                'key' => 'commodities-show',
                'name' => '小包产品详情',
                'values' => [
                    'admin.commodities.show'
                ],
            ],
            [
                'key' => 'commodities-edit',
                'name' => '修改小包产品',
                'values' => [
                    'admin.commodities.edit',
                    'admin.commodities.update'
                ],
            ],
        ]
    ],
    [
        'key' => 'warehouse-storages',
        'name' => '小包储位',
        'children' => [
            [
                'key' => 'warehouse-storages-full-access',
                'name' => '完整数据访问',
                'values' => [
                    'admin.warehouse-storages.full-access'
                ],
            ],
            [
                'key' => 'inventory-logs-index',
                'name' => '小包出入库记录',
                'values' => [
                    'admin.inventory-logs.index'
                ],
            ],
            [
                'key' => 'warehouse-entries-recommend',
                'name' => '获取推荐储位',
                'values' => [
                    'admin.warehouse-entries.recommend'
                ],
            ],
            [
                'key' => 'scattered-put-away-shelves',
                'name' => '零星上架',
                'values' => [
                    'admin.scattered-put-away.shelves'
                ],
            ],
            [
                'key' => 'arehouse-storage-container',
                'name' => '获取储位信息',
                'values' => [
                    'admin.warehouse-storage.container'
                ],
            ],
            [
                'key' => 'warehouse-storage-stock-take',
                'name' => '提交清点商品数据',
                'values' => [
                    'admin.warehouse-storage.stock-take'
                ],
            ],
            [
                'key' => 'warehouse-storage-get-stock-take',
                'name' => '获取对应订单商品清点数据',
                'values' => [
                    'admin.warehouse-storage.get-stock-take'
                ],
            ],
            [
                'key' => 'warehouse-storage-stock-take-print',
                'name' => '修改清点单打印',
                'values' => [
                    'admin.warehouse-storage.stock-take-print'
                ],
            ],
            [
                'key' => 'warehouse-storage-delete',
                'name' => '删除清点单',
                'values' => [
                    'admin.warehouse-storage.delete'
                ],
            ],
            [
                'key' => 'storage-task-list',
                'name' => '下架任务列表',
                'values' => [
                    'admin.storage-task.list'
                ],
            ],[
                'key' => 'storage-task-create-outbound-transfer',
                'name' => '订单补货',
                'values' => [
                    'admin.storage-task.create-outbound-transfer'
                ],
            ],[
                'key' => 'storage-task-finish',
                'name' => '下架任务完成',
                'values' => [
                    'admin.storage-task.finish'
                ],
            ],[
                'key' => 'storage-task-finish-bulk-commodity',
                'name' => '大转小/大转小完成',
                'values' => [
                    'admin.storage-task.finish-bulk-commodity'
                ],
            ],[
                'key' => 'storage-task-finish-commodity',
                'name' => '小转大/小转大完成',
                'values' => [
                    'admin.storage-task.finish-commodity'
                ],
            ],[
                'key' => 'storage-task-show',
                'name' => '下架任务详情',
                'values' => [
                    'admin.storage-task.show'
                ],
            ],[
                'key' => 'storage-task-cancel',
                'name' => '下架任务取消',
                'values' => [
                    'admin.storage-task.cancel'
                ],
            ],[
                'key' => 'storage-task-start',
                'name' => '下架任务开始',
                'values' => [
                    'admin.storage-task.start'
                ],
            ],[
                'key' => 'storage-task-reject',
                'name' => '下架任务拒绝',
                'values' => [
                    'admin.storage-task.reject'
                ],
            ],[
                'key' => 'storage-task-can-transfer-list',
                'name' => '储位可补货列表',
                'values' => [
                    'admin.storage-task.can-transfer-list'
                ],
            ],[
                'key' => 'storage-task-create-transfer',
                'name' => '创建手动补货任务',
                'values' => [
                    'admin.storage-task.create-transfer'
                ],
            ],[
                'key' => 'storage-task-create-scatterd-deduce',
                'name' => '创建零星下架任务',
                'values' => [
                    'admin.storage-task.create-scatterd-deduce'
                ],
            ],[
                'key' => 'storage-task-commodity-transfer-search',
                'name' => '商品转移搜索',
                'values' => [
                    'admin.storage-task.commodity-transfer-search'
                ],
            ],[
                'key' => 'storage-task-commodity-transfer-create',
                'name' => '商品转移创建',
                'values' => [
                    'admin.storage-task.commodity-transfer-create'
                ],
            ],[
                'key' => 'storage-task-commodity-transfer-finish',
                'name' => '商品转移完成',
                'values' => [
                    'admin.storage-task.commodity-transfer-finish'
                ],
            ],[
                'key' => 'warehouse-commodities-containers',
                'name' => '获得商品占据储位',
                'values' => [
                    'admin.warehouse-commodities.containers'
                ],
            ],[
                'key' => 'warehouse-commodities-update-container',
                'name' => '修改储位最大容量',
                'values' => [
                    'admin.warehouse-commodities.update-container'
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
                'key' => 'warehouse-commodities-index',
                'name' => '小包储位查询',
                'values' => [
                    'admin.warehouse-commodities.index'
                ],
            ],
            [
                'key' => 'warehouse-commodities-transfer',
                'name' => '小包库存转移',
                'values' => [
                    'admin.warehouse-commodities.transfer'
                ],
            ],
            [
                'key' => 'scattered-put-away-index',
                'name' => '零星上下架',
                'values' => [
                    'admin.scattered-put-away.index',
                    'admin.scattered-put-away.update'
                ],
            ],
            [
                'key' => 'robot-robot-create-transfer',
                'name' => '机器人补货',
                'values' => [
                    'admin.robot.robot-create-transfer',
                    'admin.robot.robot-create-order-transfer',
                    'admin.robot.robot-transfer-stocktake',
                    'admin.robot.robot-transfer-do-put-away-job',
                    'admin.robot.robot-transfer-cancel-put-away-job',
                ],
            ],
            [
                'key' => 'warehouse-commodities-index-export-excel',
                'name' => '小包储位导出',
                'values' => [
                    'admin.warehouse-commodities.index.export-excel'
                ],
            ],
        ],
    ],
    [
        'key' => 'warehouse-entries',
        'name' => '小包头程单',
        'children' => [
            [
                'key' => 'warehouse-entries-full-access',
                'name' => '完整数据访问',
                'values' => [
                    'admin.warehouse-entries.full-access'
                ],
            ],
            [
                'key' => 'warehouse-entries-users-access',
                'name' => '仓库客户数据访问', //
                'values' => [
                    'admin.warehouse-entries.users-access'
                ],
            ],
            [
                'key' => 'warehouse-entries-commodities-access',
                'name' => '仓库小包产品数据访问',
                'values' => [
                    'admin.warehouse-entries.commodities-access'
                ],
            ],
            [
                'key' => 'warehouse-entries-index',
                'name' => '小包头程单列表',
                'values' => [
                    'admin.warehouse-entries.index'
                ],
            ],
            [
                'key' => 'warehouse-entries-index-export-excel',
                'name' => '小包头程单导出',
                'values' => [
                    'admin.warehouse-entries.index.export-excel'
                ],
            ],
            [
                'key' => 'warehouse-entries-show',
                'name' => '小包头程单详情',
                'values' => [
                    'admin.warehouse-entries.show',
                    'admin.warehouse-entry-box-items.show'
                ],
            ],
            [
                'key' => 'warehouse-entries-detail',
                'name' => '查看头程产品',
                'values' => [
                    'admin.warehouse-entries.detail',
                ],
            ],
            [
                'key' => 'warehouse-entries.put-away',
                'name' => '小包头程单上架',
                'values' => [
                    'admin.warehouse-entries.put-away',
                    'admin.warehouse-entries.do-put-away',
                    'admin.warehouse-entries.change-state',
                    'admin.warehouse-entries.search'
                ],
            ],
            [
                'key' => 'warehouse-entries-print',
                'name' => '打印小包头程单',
                'values' => [
                    'admin.warehouse-entries.print'
                ],
            ],
            [
                'key' => 'warehouse-entries-destroy',
                'name' => '删除小包头程单',
                'values' => [
                    'admin.warehouse-entries.destroy'
                ],
            ],
            [
                'key' => 'robot-robot-warehouse-entry-search',
                'name' => '机器人上架搜索头程单',
                'values' => [
                    'admin.robot.robot-warehouse-entry-search',
                ],
            ],
            [
                'key' => 'robot-robot-warehouse-entry-stocktake',
                'name' => '机器人头程清点',
                'values' => [
                    'admin.robot.robot-warehouse-entry-stocktake',
                    'admin.robot.robot-warehouse-entry-get-stock-take',
                ],
            ],
            [
                'key' => 'robot-robot-warehouse-entry-do-put-away-job',
                'name' => '机器人提交上架作业',
                'values' => [
                    'admin.robot.robot-warehouse-entry-do-put-away-job',
                ],
            ],
            [
                'key' => 'robot-robot-warehouse-entry-cancel-put-away-job',
                'name' => '机器人取消上架作业',
                'values' => [
                    'admin.robot.robot-warehouse-entry-cancel-put-away-job',
                ],
            ],
            [
                'key' => 'robot-robot-warehouse-entry-retry-put-away-job',
                'name' => '机器人重试上架作业',
                'values' => [
                    'admin.robot.robot-warehouse-entry-retry-put-away-job',
                ],
            ],
        ],
    ],
    [
        'key' => 'outbound-orders',
        'name' => '一件代发',
        'children' => [
            [
                'key' => 'outbound-orders.full-access',
                'name' => '完整数据访问',
                'values' => [
                    'admin.outbound-orders.full-access'
                ],
            ],
            [
                'key' => 'outbound-orders-users-access',
                'name' => '仓库客户数据访问', //
                'values' => [
                    'admin.outbound-orders.users-access'
                ],
            ],
            [
                'key' => 'outbound-orders-commodities-access',
                'name' => '仓库小包产品数据访问',
                'values' => [
                    'admin.outbound-orders.commodities-access'
                ],
            ],
            [
                'key' => 'outbound-orders-index',
                'name' => '一件代发订单列表',
                'values' => [
                    'admin.outbound-orders.index',
                    'admin.direct-orders.index'
                ],
            ],
            [
                'key' => 'outbound-orders-index.export-excel',
                'name' => '一件代发订单导出',
                'values' => [
                    'admin.outbound-orders.index.export-excel',
                    'admin.direct-orders.index.export-excel'
                ],
            ],
            [
                'key' => 'outbound-orders-show',
                'name' => '一件代发订单详情',
                'values' => [
                    'admin.outbound-orders.show',
                    'admin.direct-orders.show',
                ],
            ],
            [
                'key' => 'outbound-orders-destroy',
                'name' => '删除一件代发订单',
                'values' => [
                    'admin.outbound-orders.destroy',
                    'admin.outbound-orders.spread-batch-delete',
                    'admin.direct-orders.destroy',
                    'admin.shipping-orders.edit-order-manually',
                    'admin.shipping-orders.update-order-manually'
                ],
            ],
            [
                'key' => 'scan-order-uncharged',
                'name' => '未扣费订单',
                'values' => [
                    'admin.scan-order.uncharged',
                    'admin.outbound-orders.show',
                    'admin.scan-order.batch-charge',
                    'admin.scan-order.charge',
                    'admin.scan-order.revert',
                ],
            ],
            [
                'key' => 'outbound-orders-parcel-img-archive',
                'name' => '小包订单包裹照片存档',
                'values' => [
                    'admin.outbound-orders.parcel-img-archive'
                ],
            ]
        ],
    ],
    [
        'key' => 'commodity-discard',
        'name' => '一件代发弃置订单管理',
        'children' => [
            [
                'key' => 'commodity-discard-index',
                'name' => '列表',
                'values' => [
                    'admin.commodity-discard.index'
                ],
            ],
            [
                'key' => 'commodity-discard-finish',
                'name' => '完成',
                'values' => [
                    'admin.commodity-discard.finish'
                ],
            ],
            [
                'key' => 'commodity-discard-batch-finish',
                'name' => '批量完成',
                'values' => [
                    'admin.commodity-discard.batch-finish'
                ],
            ],
            [
                'key' => 'commodity-discard-cancel',
                'name' => '作废',
                'values' => [
                    'admin.commodity-discard.cancel'
                ],
            ],
            [
                'key' => 'commodity-discard-batch-cancel',
                'name' => '批量作废',
                'values' => [
                    'admin.commodity-discard.batch-cancel'
                ],
            ],
            [
                'key' => 'commodities-discard-records',
                'name' => '弃置记录',
                'values' => [
                    'admin.commodities.discard-records'
                ],
            ]
        ],
    ],
    [
        'key' => 'outbound-orders-scan',
        'name' => '小包拣货出库',
        'children' => [
            [
                'key' => 'batch-outbound-orders-index',
                'name' => '拣货出库列表',
                'values' => [
                    'admin.batch-outbound-orders.index'
                ],
            ],
            [
                'key' => 'batch-outbound-orders-create',
                'name' => '新建拣货批次',
                'values' => [
                    'admin.batch-outbound-orders.create',
                    'admin.batch-outbound-orders.store'
                ],
            ],
            [
                'key' => 'batch-outbound-orders-print-labels',
                'name' => '打印拣货批次Label',
                'values' => [
                    'admin.batch-outbound-orders.print-labels',
                    'admin.batch-outbound-orders.print-pick-list'
                ],
            ],
            [
                'key' => 'batch-outbound-orders-show',
                'name' => '拣货批次详情',
                'values' => [
                    'admin.batch-outbound-orders.show'
                ],
            ],
            [
                'key' => 'batch-outbound-orders-cancel',
                'name' => '取消拣货批次',
                'values' => [
                    'admin.batch-outbound-orders.cancel'
                ],
            ],
            [
                'key' => 'batch-outbound-orders-finish',
                'name' => '完成拣货批次',
                'values' => [
                    'admin.batch-outbound-orders.finish'
                ],
            ],
            [
                'key' => 'outbound-orders-finishSort',
                'name' => '出库单完成分拣',
                'values' => [
                    'admin.outbound-orders.finishSort'
                ],
            ],
            [
                'key' => 'outbound-orders-change-shipping-channel',
                'name' => '变更运输方式',
                'values' => [
                    'admin.outbound-orders.change-shipping-channel',
                    'admin.outbound-orders.change-order-shipping-channel'
                ],
            ],
            [
                'key' => 'outbound-orders-search',
                'name' => '扫描出库',
                'values' => [
                    'admin.outbound-orders.search',
                    'admin.scan-order.index',
                    'admin.scan-order.batch-charge',
                    'admin.scan-order.charge',
                    'admin.scan-order.revert',
                    'admin.scan-order.apply-packing-material',
                    'admin.scan-order.update'
                ],
            ],
            [
                'key' => 'batch-outbound-orders-batch-sort-with-robot',
                'name' => '批量提交机器人分拣',
                'values' => [
                    'admin.batch-outbound-orders.batch-sort-with-robot'
                ],
            ],
            [
                'key' => 'batch-outbound-orders-sort-with-robot',
                'name' => '提交机器人分拣',
                'values' => [
                    'admin.batch-outbound-orders.sort-with-robot'
                ],
            ],
            [
                'key' => 'batch-outbound-orders-resend-robot-sort',
                'name' => '重新推送拣货作业到机器人',
                'values' => [
                    'admin.batch-outbound-orders.resend-robot-sort'
                ],
            ],
            [
                'key' => 'batch-outbound-orders-cancel-robot-sort',
                'name' => '取消机器人分拣（终止拣货）',
                'values' => [
                    'admin.batch-outbound-orders.cancel-robot-sort'
                ],
            ],
            // [
            //     'key' => 'batch-outbound-orders-hold-robot-sort',
            //     'name' => '暂停机器人分拣',
            //     'values' => [
            //          'admin.batch-outbound-orders.hold-robot-sort'
            //      ],
            // ],
            // [
            //     'key' => 'batch-outbound-orders-held-robot-sort-release',
            //     'name' => '释放已暂停机器人分拣',
            //     'values' => [
            //          'admin.batch-outbound-orders.held-robot-sort-release'
            //      ],
            // ],
            // [
            //     'name' => '更新机器人分拣',
            //     'values' => ['admin.batch-outbound-orders.update-robot-sort'],
            // ],
            [
                'key' => 'batch-outbound-orders-remove-order-from-robot-sort',
                'name' => '从机器人分拣移除订单',
                'values' => [
                    'admin.batch-outbound-orders.remove-order-from-robot-sort'
                ],
            ],
            [
                'key' => 'batch-outbound-orders-get-robot-sort-status',
                'name' => '查询机器人分拣状态',
                'values' => [
                    'admin.batch-outbound-orders.get-robot-sort-status'
                ],
            ],
            [
                'key' => 'robot-robot-scan-order',
                'name' => '扫描机器人出库单',
                'values' => [
                    'admin.robot.robot-scan-order'
                ],
            ],
        ]
    ],
    [
        'key' => 'bulk-order-batch',
        'name' => '大宗分拣出库',
        'children' => [
            [
                'key' => 'batch-outbound-orders-index',
                'name' => '大宗分拣中/已分拣列表',
                'values' => [
                    'admin.batch-outbound-orders.index'
                ],
            ],
            [
                'key' => 'batch-outbound-orders-wait-sort',
                'name' => '大宗待分拣列表',
                'values' => [
                    'admin.batch-outbound-orders.wait-sort'
                ],
            ],
            [
                'key' => 'batch-outbound-orders-bulk-store',
                'name' => '大宗创建分拣批次',
                'values' => [
                    'admin.batch-outbound-orders.bulk-store'
                ],
            ],
            [
                'key' => 'batch-outbound-orders-bulk-print-state',
                'name' => '打印状态',
                'values' => [
                    'admin.batch-outbound-orders.bulk-print-state'
                ],
            ],
            [
                'key' => 'batch-outbound-orders-bulk-print-labels',
                'name' => '批量打印标签',
                'values' => [
                    'admin.batch-outbound-orders.bulk-print-labels'
                ],
            ],
            [
                'key' => 'batch-outbound-orders-show',
                'name' => '拣货批次详情',
                'values' => [
                    'admin.batch-outbound-orders.show'
                ],
            ],
            [
                'key' => 'batch-outbound-orders-cancel',
                'name' => '取消拣货批次',
                'values' => [
                    'admin.batch-outbound-orders.cancel'
                ],
            ],
            [
                'key' => 'batch-outbound-orders-finish',
                'name' => '完成拣货批次',
                'values' => [
                    'admin.batch-outbound-orders.finish'
                ],
            ],
            [
                'key' => 'batch-bulk-outbound-orders-batch-sort-with-robot',
                'name' => '批量提交机器人分拣',
                'values' => ['admin.batch-outbound-orders.batch-sort-with-robot'],
            ],
            [
                'key' => 'batch-bulk-outbound-orders-sort-with-robot',
                'name' => '提交机器人分拣',
                'values' => ['admin.batch-outbound-orders.sort-with-robot'],
            ],
            [
                'key' => 'batch-bulk-outbound-orders-resend-robot-sort',
                'name' => '重新推送拣货作业到机器人',
                'values' => ['admin.batch-outbound-orders.resend-robot-sort'],
            ],
            [
                'key' => 'batch-bulk-outbound-orders-cancel-robot-sort',
                'name' => '取消机器人分拣（终止拣货）',
                'values' => ['admin.batch-outbound-orders.cancel-robot-sort'],
            ],
            [
                'key' => 'batch-bulk-outbound-orders-remove-order-from-robot-sort',
                'name' => '从机器人分拣移除订单',
                'values' => ['admin.batch-outbound-orders.remove-order-from-robot-sort'],
            ],
            [
                'key' => 'batch-bulk-outbound-orders-get-robot-sort-status',
                'name' => '查询机器人分拣状态',
                'values' => ['admin.batch-outbound-orders.get-robot-sort-status'],
            ],
            [
                'key' => 'robot-robot-bulk-scan-order',
                'name' => '扫描机器人出库单',
                'values' => ['admin.robot.robot-bulk-scan-order'],
            ],
        ]
    ],
    [
        'key' => 'return-orders',
        'name' => '退件订单',
        'children' => [
            [
                'key' => 'return-orders.full-access',
                'name' => '完整数据访问',
                'values' => [
                    'admin.return-orders.full-access'
                ],
            ],
            [
                'key' => 'return-orders-users-access',
                'name' => '仓库客户数据访问', //
                'values' => [
                    'admin.return-orders.users-access'
                ],
            ],
            [
                'key' => 'return-orders-commodities-access',
                'name' => '仓库小包产品数据访问',
                'values' => [
                    'admin.return-orders.commodities-access'
                ],
            ],
            [
                'key' => 'return-orders-index',
                'name' => '退件订单列表',
                'values' => [
                    'admin.return-orders.index'
                ],
            ],
            [
                'key' => 'return-orders-show',
                'name' => '退件订单详情',
                'values' => [
                    'admin.return-orders.show',
                    'admin.order-items.show'
                ],
            ],
            [
                'key' => 'order-items-put-away-shelves',
                'name' => '退件订单上架',
                'values' => [
                    'admin.order-items.put-away-shelves',
                    'admin.return-orders.put-away',
                ],
            ],
            [
                'key' => 'return-orders-claim',
                'name' => '退件订单认领',
                'values' => [
                    'admin.return-orders.claim',
                    'admin.return-orders.update'
                ],
            ]
        ],
    ],
    [
        'key' => 'bulk-commodities',
        'name' => '大宗产品',
        'children' => [
            [
                'key' => 'bulk-commodities-full-access',
                'name' => '完整数据访问',
                'values' => [
                    'admin.bulk-commodities.full-access'
                ],
            ],
            [
                'key' => 'bulk-commodities-index',
                'name' => '大宗产品列表',
                'values' => [
                    'admin.bulk-commodities.index'
                ],
            ],
            [
                'key' => 'bulk-commodities-index.export-excel',
                'name' => '大宗产品导出',
                'values' => [
                    'admin.bulk-commodities.index.export-excel'
                ],
            ],
            [
                'key' => 'bulk-commodities-show',
                'name' => '大宗产品详情',
                'values' => [
                    'admin.bulk-commodities.show'
                ],
            ],
            [
                'key' => 'bulk-commodities-edit',
                'name' => '修改大宗产品',
                'values' => [
                    'admin.bulk-commodities.edit',
                    'admin.bulk-commodities.update',
                ],
            ],
            [
                'key' => 'bulk-commodities-discard-records',
                'name' => '大宗产品弃置记录',
                'values' => [
                    'admin.bulk-commodities.discard-records'
                ],
            ],[
                'key' => 'bulk-commodity-discard.index',
                'name' => '大宗弃置订单',
                'values' => [
                    'admin.bulk-commodity-discard.index',
                    'admin.bulk-commodity-discard.finish',
                    'admin.bulk-commodity-discard.cancel',
                    'admin.bulk-commodity-discard.batch-cancel',
                    'admin.bulk-commodity-discard.batch-finish',
                ],
            ],
            [
                'key' => 'bulk-commodities-storage-records',
                'name' => '大宗产品出入库记录',
                'values' => [
                    'admin.bulk-commodities.storage-records'
                ],
            ],
        ],
    ],
    [
        'key' => 'bulk-warehouse-storages',
        'name' => '大宗储位',
        'children' => [
            [
                'key' => 'bulk-warehouse-storages-full-access',
                'name' => '完整数据访问',
                'values' => [
                    'admin.bulk-warehouse-storages.full-access'
                ],
            ],
            [
                'key' => 'bulk-warehouse-entries-recommend',
                'name' => '获取推荐储位',
                'values' => [
                    'admin.bulk-warehouse-entries.recommend'
                ],
            ],
            [
                'key' => 'bulk-warehouse-storage-stock-take',
                'name' => '提交清点商品数据',
                'values' => [
                    'admin.warehouse-storage.stock-take'
                ],
            ],
            [
                'key' => 'bulk-warehouse-storage-get-stock-take',
                'name' => '获取对应订单商品清点数据',
                'values' => [
                    'admin.warehouse-storage.get-stock-take'
                ],
            ],
            [
                'key' => 'bulk-warehouse-storage-stock-take-print',
                'name' => '修改清点单打印',
                'values' => [
                    'admin.warehouse-storage.stock-take-print'
                ],
            ],
            [
                'key' => 'bulk-warehouse-storage-delete',
                'name' => '删除清点单',
                'values' => [
                    'admin.warehouse-storage.delete'
                ],
            ],
            [
                'key' => 'return-plan-entry-storage',
                'name' => '大宗储位查询',
                'values' => [
                    'admin.return-plan-entry-storage',
                    'admin.bulk-warehouse-commodities'
                ],
            ],
            [
                'key' => 'bulk-scattered-query',
                'name' => '大宗零星上下架',
                'values' => [
                    'admin.bulk-scattered.query',
                    'admin.bulk-scattered.change',
                    'admin.bulk-scattered-put-away.shelves',
                ],
            ],
            [
                'key' => 'bulk-warehouse-commodities',
                'name' => '大宗库存列表',
                'values' => [
                    'admin.bulk-warehouse-commodities',
                ],
            ],
            [
                'key' => 'bulk-warehouse-commodities-export-excel',
                'name' => '大宗库存导出',
                'values' => [
                    'admin.bulk-warehouse-commodities.export-excel',
                ],
            ],
            [
                'key' => 'bulk-storage-task-commodity-transfer',
                'name' => '大宗库内转移',
                'values' => [
                    'admin.bulk-storage-task.commodity-transfer-search',
                    'admin.bulk-storage-task.commodity-transfer-create',
                    'admin.bulk-storage-task.commodity-transfer-finish',
                ],
            ],
            [
                'key' => 'bulk-storage-task-create-commodity-transfer',
                'name' => '大宗库存补货',
                'values' => [
                    'admin.bulk-storage-task.can-transfer-list',
                    'admin.bulk-storage-task.create-transfer',
                    'admin.bulk-storage-task.create-outbound-transfer',
                ],
            ],
        ],
    ],
    [
        'key' => 'bulk-warehouse-entries',
        'name' => '大宗头程单',
        'children' => [
            [
                'key' => 'bulk-warehouse-entries-full-access',
                'name' => '完整数据访问',
                'values' => [
                    'admin.bulk-warehouse-entries.full-access'
                ],
            ],
            [
                'key' => 'bulk-warehouse-entries-users-access',
                'name' => '仓库客户数据访问', //
                'values' => [
                    'admin.bulk-warehouse-entries.users-access'
                ],
            ],
            [
                'key' => 'bulk-warehouse-entries-bulk-commodities-access',
                'name' => '仓库大宗产品数据访问',
                'values' => [
                    'admin.bulk-warehouse-entries.bulk-commodities-access'
                ],
            ],
            [
                'key' => 'bulk-warehouse-entries-index',
                'name' => '大宗头程单列表',
                'values' => [
                    'admin.bulk-warehouse-entries.index'
                ],
            ],
            [
                'key' => 'bulk-warehouse-entries-index.export-excel',
                'name' => '大宗头程单导出',
                'values' => [
                    'admin.bulk-warehouse-entries.index.export-excel'
                ],
            ],
            [
                'key' => 'bulk-warehouse-entries-show',
                'name' => '大宗头程单详情',
                'values' => [
                    'admin.bulk-warehouse-entries.show',
                    'admin.bulk-warehouse-entry-box-items.show'
                ],
            ],
            [
                'key' => 'bulk-warehouse-entries-update',
                'name' => '修改大宗头程单',
                'values' => [
                    'admin.bulk-warehouse-entries.update',
                ],
            ],
            [
                'key' => 'bulk-warehouse-entries.count-tail',
                'name' => '查看头程产品',
                'values' => [
                    'admin.bulk-warehouse-entries.count-tail'
                ],
            ],
            [
                'key' => 'bulk-warehouse-entries-search',
                'name' => '大宗头程单上架',
                'values' => [
                    'admin.bulk-warehouse-entries.search',
                    'admin.bulk-warehouse-entries.do-put-away',
                    'admin.bulk-warehouse-entries.change-state',
                ],
            ],
            [
                'key' => 'bulk-warehouse-entries-items-check',
                'name' => '清点大宗头程单货物',
                'values' => [
                    'admin.bulk-warehouse-entries.items-check'
                ],
            ],
            [
                'key' => 'bulk-warehouse-entries-print',
                'name' => '打印大宗头程单',
                'values' => [
                    'admin.bulk-warehouse-entries.print'
                ],
            ],
            [
                'key' => 'bulk-warehouse-entries-destroy',
                'name' => '删除大宗头程单',
                'values' => [
                    'admin.bulk-warehouse-entries.destroy'
                ],
            ],
            [
                'key' => 'robot-robot-bulk-warehouse-entries-search',
                'name' => '机器人上架搜索头程单',
                'values' => [
                    'admin.robot.robot-bulk-warehouse-entry-search',
                ],
            ],
            [
                'key' => 'robot-robot-bulk-warehouse-entries-stocktake',
                'name' => '机器人头程清点',
                'values' => [
                    'admin.robot.robot-warehouse-entry-stocktake',
                    'admin.robot.robot-warehouse-entry-get-stock-take',
                ],
            ],
            [
                'key' => 'robot-robot-bulk-warehouse-entries-do-put-away-job',
                'name' => '机器人提交上架作业',
                'values' => [
                    'admin.robot.robot-warehouse-entry-do-put-away-job',
                ],
            ],
            [
                'key' => 'robot-robot-bulk-warehouse-entries-cancel-put-away-job',
                'name' => '机器人取消上架作业',
                'values' => [
                    'admin.robot.robot-warehouse-entry-cancel-put-away-job',
                ],
            ],
            [
                'key' => 'robot-robot-bulk-warehouse-entries-retry-put-away-job',
                'name' => '机器人重试上架作业',
                'values' => [
                    'admin.robot.robot-warehouse-entry-retry-put-away-job',
                ],
            ],
        ],
    ],
    [
        'key' => 'bulk-outbound-orders',
        'name' => '大宗出库单',
        'children' => [
            [
                'key' => 'bulk-outbound-orders-full-access',
                'name' => '完整数据访问',
                'values' => [
                    'admin.bulk-outbound-orders.full-access'
                ],
            ],
            [
                'key' => 'bulk-outbound-orders-users-access',
                'name' => '仓库客户数据访问', //
                'values' => [
                    'admin.bulk-outbound-orders.users-access'
                ],
            ],
            [
                'key' => 'bulk-outbound-orders-bulk-commodities-access',
                'name' => '仓库大宗产品数据访问',
                'values' => [
                    'admin.bulk-outbound-orders.bulk-commodities-access'
                ],
            ],
            [
                'key' => 'bulk-outbound-orders-index',
                'name' => '大宗订单列表',
                'values' => [
                    'admin.bulk-outbound-orders.index'
                ],
            ],
            [
                'key' => 'bulk-outbound-orders-index.export-excel',
                'name' => '大宗订单列表导出',
                'values' => [
                    'admin.bulk-outbound-orders.index.export-excel'
                ],
            ],
            [
                'key' => 'bulk-outbound-orders-show',
                'name' => '大宗订单详情',
                'values' => [
                    'admin.bulk-outbound-orders.show',
                    'admin.bulk-outbound-orders.get-box-page-data'
                ],
            ],
            [
                'key' => 'bulk-outbound-orders-edit',
                'name' => '修改订单状态',
                'values' => [
                    'admin.bulk-outbound-orders.edit',
                    'admin.bulk-outbound-orders.update',
                    'admin.bulk-outbound-orders.change-state',
                ],
            ],
            [
                'key' => 'bulk-outbound-orders-destroy',
                'name' => '删除大宗订单',
                'values' => [
                    'admin.bulk-outbound-orders.destroy',
                    'admin.bulk-outbound-orders.spread-batch-delete'
                ],
            ],
            [
                'key' => 'bulk-outbound-orders-print-labels',
                'name' => '大宗订单批量打印',
                'values' => [
                    'admin.bulk-outbound-orders.print-labels',
                    'admin.bulk-outbound-orders.check-inventories',
                    'admin.bulk-outbound-orders.last-printed-at'
                ],
            ],
            [
                'key' => 'bulk-outbound-orders-charge',
                'name' => '大宗订单扣费',
                'values' => [
                    'admin.bulk-outbound-orders.charge'
                ],
            ],
            [
                'key' => 'bulk-scan-order-search',
                'name' => '大宗扫描出库',
                'values' => [
                    'admin.bulk-scan-order.search',
                    'admin.bulk-scan-order.charge',
                    'admin.bulk-outbound-orders.charge',
                    'admin.bulk-scan-order.batch-charge',
                    'admin.bulk-scan-order.update',
                    'admin.bulk-scan-order.revert'
                ],
            ],
            [
                'key' => 'bulk-outbound-orders-create-addtion-price',
                'name' => '大宗订单附加费调整',
                'values' => [
                    'admin.bulk-outbound-orders.create-addtion-price',
                    'admin.bulk-outbound-orders.store-addtion-price',
                    'admin.bulk-outbound-orders.destroy-addtion-price'
                ],
            ],
            [
                'key' => 'bulk-outbound-orders-edit-tracking',
                'name' => '获取订单Tracking',
                'values' => [
                    'admin.bulk-outbound-orders.edit-tracking',
                    'admin.bulk-outbound-orders.get-label',
                    'admin.bulk-outbound-orders.get-labels',
                    'admin.bulk-outbound-order-delivery-boxes.get-label',
                ],
            ],
            [
                'key' => 'bulk-outbound-orders-print-pick-list',
                'name' => '打印拣货单',
                'values' => [
                    'admin.bulk-outbound-orders.print-pick-list'
                ],
            ],
            [
                'key' => 'bulk-outbound-orders-print-subbox-list',
                'name' => '打印分箱单',
                'values' => [
                    'admin.bulk-outbound-orders.print-subbox-list'
                ],
            ],
            [
                'key' => 'bulk-outbound-orders-subBox',
                'name' => '大宗订单新建分箱',
                'values' => [
                    'admin.bulk-outbound-orders.subBox',
                    'admin.bulk-delivery-boxes.create',
                    'admin.bulk-delivery-boxes.store'
                ],
            ],
            [
                'key' => 'bulk-delivery-boxes-edit',
                'name' => '大宗订单修改分箱',
                'values' => [
                    'admin.bulk-delivery-boxes.edit',
                    'admin.bulk-delivery-boxes.update',
                ],
            ],
            [
                'key' => 'bulk-delivery-boxes-destroy',
                'name' => '大宗订单删除分箱',
                'values' => [
                    'admin.bulk-delivery-boxes.destroy',
                    'admin.bulk-outbound-order-delivery-boxes.delete-all',
                ],
            ],
            [
                'key' => 'bulk-outbound-order-deliveries-batch-edit-tracking',
                'name' => '大宗订单修改Tracking',
                'values' => [
                    'admin.bulk-outbound-order-deliveries.batch-edit-tracking',
                    'admin.bulk-outbound-order-deliveries.batch-upload-tracking',
                    'admin.bulk-outbound-order-delivery-boxes.edit-tracking',
                    'admin.bulk-outbound-order-delivery-boxes.upload-tracking'
                ],
            ],
            [
                'key' => 'bulk-outbound-orders-parcel-img-archive',
                'name' => '大宗订单包裹照片存档',
                'values' => [
                    'admin.bulk-outbound-orders.parcel-img-archive'
                ],
            ]
        ],
    ],
    [
        'key' => 'return-plan-entries',
        'name' => '退仓订单',
        'children' => [
            [
                'key' => 'return-plan-entries-full-access',
                'name' => '完整数据访问',
                'values' => [
                    'admin.return-plan-entries.full-access'
                ],
            ],
            [
                'key' => 'return-plan-entries-users-access',
                'name' => '仓库客户数据访问', //
                'values' => [
                    'admin.return-plan-entries.users-access'
                ],
            ],
            [
                'key' => 'return-plan-entries-bulk-commodities-access',
                'name' => '仓库大宗产品数据访问',
                'values' => [
                    'admin.return-plan-entries.bulk-commodities-access'
                ],
            ],
            [
                'key' => 'return-plan-entries-list',
                'name' => '退仓订单列表',
                'values' => [
                    'admin.return-plan-entries.list',
                    'admin.return-plan-entries.show-box',
                    'admin.return-plan-entries.show'
                ],
            ],
            [
                'key' => 'return-plan-entries-put-away-shelves',
                'name' => '退仓订单上架',
                'values' => [
                    'admin.return-plan-entries.put-away-shelves',
                    'admin.return-plan-entries.put-away-batch-shelves',
                    'admin.return-plan-entries.search',
                ],
            ],
            [
                'key' => 'return-plan-entries-list-export-excel',
                'name' => '退仓订单导出',
                'values' => [
                    'admin.return-plan-entries.list.export-excel',
                ],
            ],
            [
                'key' => 'return-plan-entry-errors-index',
                'name' => '异常货物列表',
                'values' => [
                    'admin.return-plan-entry-errors.index'
                ]
            ],
            [
                'key' => 'return-plan-entry-errors-show',
                'name' => '异常货物详情',
                'values' => [
                    'admin.return-plan-entry-errors.show'
                ]
            ],
            [
                'key' => 'return-plan-entry-errors-edit',
                'name' => '处理异常货物',
                'values' => [
                    'admin.return-plan-entry-errors.edit',
                    'admin.return-plan-entry-errors.update',
                ]
            ],
            [
                'key' => 'return-plan-entry-errors-charge',
                'name' => '异常货物换标上架',
                'values' => [
                    'admin.return-plan-entry-errors.charge-barcode-put-away',
                ]
            ],
            [
                'key' => 'return-plan-entry-errors-claim',
                'name' => '异常货物认领上架',
                'values' => [
                    'admin.return-plan-entry-errors.claim-barcode-put-away',
                ]
            ],
            [
                'key' => 'return-plan-entry-errors-destroy',
                'name' => '删除异常货物',
                'values' => [
                    'admin.return-plan-entry-errors.destroy'
                ]
            ],
        ],
    ],
    [
        'key' => 'return-plan-scan',
        'name' => '退仓扫描入库',
        'children' => [
            [
                'key' => 'return-plan-entries-index',
                'name' => '退仓入库扫描',
                'values' => [
                    'admin.return-plan-entries.index',
                    'admin.return-plan-entries.search',
                    'admin.return-plan-entries.warehouse',
                ],
            ],
            [
                'key' => 'return-plan-entries-print-label',
                'name' => '打印Label',
                'values' => [
                    'admin.return-plan-entries.print-label'
                ]
            ],
        ]
    ],
    [
        'key' => 'truck',
        'name' => '卡车服务',
        'children' => [
            [
                'key' => 'truck.queries-index',
                'name' => '询价单查询',
                'values' => [
                    'admin.truck.queries.index',
                    'admin.truck.queries.view',
                    'admin.truck.queries.show',
                    'admin.truck.queries.search',
                ],
            ],
            [
                'key' => 'truck.queries-update',
                'name' => '询价单报价',
                'values' => [
                    'admin.truck.queries.update'
                ],
            ],
            [
                'key' => 'truck-deliveries-index',
                'name' => '送货单查询',
                'values' => [
                    'admin.truck.deliveries.index',
                    'admin.truck.deliveries.view',
                    'admin.truck.deliveries.show',
                ],
            ],
            [
                'key' => 'truck-deliveries-update',
                'name' => '送货单更新',
                'values' => [
                    'admin.truck.deliveries.update'
                ],
            ],
            [
                'key' => 'truck-inbound-orders-index',
                'name' => '库内操作单查询',
                'values' => [
                    'admin.truck.inbound-orders.index',
                    'admin.truck.inbound-orders.view',
                    'admin.truck.inbound-orders.show'
                ],
            ],
            [
                'key' => 'truck-inbound-orders-update',
                'name' => '库内操作单操作',
                'values' => [
                    'admin.truck.inbound-orders.update',
                    'admin.truck.inbound-orders.destroy',
                ],
            ],
            [
                'key' => 'truck-outbound-orders-index',
                'name' => '操作条目查询',
                'values' => [
                    'admin.truck.outbound-orders.index',
                    'admin.truck.outbound-orders.view',
                    'admin.truck.outbound-orders.show',
                ],
            ],
            [
                'key' => 'truck-outbound-orders-update',
                'name' => '操作条目操作',
                'values' => [
                    'admin.truck.outbound-orders.update',
                ],
            ],
        ],
    ],
    [
        'key' => 'robot',
        'name' => '机器人服务',
        'children' => [
            [
                'key' => 'robot-robot-putaway-jobs-index',
                'name' => '查看上架作业',
                'values' => [
                    'admin.robot.robot-putaway-jobs.index',
                    'admin.robot.robot-putaway-job.detail',
                    'admin.robot.robot-putaway-job.task',
                ],
            ],
            [
                'key' => 'robot-robot-order-jobs-index',
                'name' => '查看拣货作业',
                'values' => [
                    'admin.robot.robot-order-jobs.index',
                    'admin.robot.robot-order-jobs.task',
                ],
            ],
            [
                'key' => 'robot-robot-totes-index',
                'name' => '查看机器人料箱',
                'values' => [
                    'admin.robot.robot-totes.index',
                    'admin.robot.robot-tote-bins.index',
                    'admin.robot.robot-tote.detail',
                ],
            ],
            [
                'key' => 'robot-event-logs-index',
                'name' => '查询机器人作业日志',
                'values' => [
                    'admin.robot.event-logs.index'
                ],
            ],
        ]
    ],
    [
        'key' => 'messages',
        'name' => '站内消息',
        'children' => [
            [
                'key' => 'messages-index',
                'name' => '站内消息列表',
                'values' => [
                    'admin.messages.index',
                    'admin.messages.show',
                    'admin.messages.update',
                    'admin.messages.destroy',
                    'admin.messages.destroy-storage'
                ],
            ],
            [
                'key' => 'reminder-sorting-index',
                'name' => '提醒管理员进行分拣',
                'values' => [
                    'admin.reminder-sorting.index',
                ],
            ]
        ],
    ],
    [
        'key' => 'support-tickets',
        'name' => '工单',
        'children' => [
            [
                'key' => 'support-tickets-full-access',
                'name' => '完整数据访问',
                'values' => [
                    'admin.support-tickets.full-access'
                ],
            ],
            [
                'key' => 'support-tickets-index',
                'name' => '工单列表',
                'values' => [
                    'admin.support-tickets.index'
                ],
            ],
            [
                'key' => 'support-tickets-show',
                'name' => '工单详情',
                'values' => [
                    'admin.support-tickets.show'
                ],
            ],
            [
                'key' => 'support-tickets-compensate',
                'name' => '工单赔付',
                'values' => [
                    'admin.support-tickets.compensate'
                ],
            ],
            [
                'key' => 'support-tickets-change-status',
                'name' => '处理工单',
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
        'children' => [
            [
                'key' => 'user-panel-full-access',
                'name' => '完整数据访问',
                'values' => [
                    'admin.user-panel.full-access',
                ],
            ],
            [
                'key' => 'user-panel-reset-discounts-transfer',
                'name' => '删除/重置用户折扣数据',
                'values' => [
                    'admin.user-panel.reset-discounts-transfer',
                ],
            ],
            [
                'key' => 'user-panel-take-discounts-transfer',
                'name' => '获取用户折扣数据',
                'values' => [
                    'admin.user-panel.take-discounts-transfer',
                ],
            ],
            [
                'key' => 'user-panel-save-discounts-transfer',
                'name' => '保存用户折扣数据',
                'values' => [
                    'admin.user-panel.save-discounts-transfer',
                ],
            ],
            [
                'key' => 'user-panel-confirm-discounts-transfer',
                'name' => '审核用户折扣数据',
                'values' => [
                    'admin.user-panel.confirm-discounts-transfer',
                ],
            ],
            [
                'key' => 'user-panel-take-vendors-transfer',
                'name' => '获取用户渠道配置',
                'values' => [
                    'admin.user-panel.take-vendors-transfer',
                ],
            ],
            [
                'key' => 'user-panel-save-vendors-transfer',
                'name' => '保存用户渠道配置',
                'values' => [
                    'admin.user-panel.save-vendors-transfer',
                ],
            ],
            [
                'key' => 'user-panel-take-discount-tests-transfer',
                'name' => '获取用户考核参数',
                'values' => [
                    'admin.user-panel.take-discount-tests-transfer',
                ],
            ],
            [
                'key' => 'user-panel-save-discount-tests-transfer',
                'name' => '保存用户考核参数',
                'values' => [
                    'admin.user-panel.save-discount-tests-transfer',
                ],
            ],
            [
                'key' => 'user-panel-confirm-discount-tests-transfer',
                'name' => '确认用户考核参数',
                'values' => [
                    'admin.user-panel.confirm-discount-tests-transfer',
                ],
            ],
            [
                'key' => 'user-panel-get-users-transfer',
                'name' => '获取用户账期',
                'values' => [
                    'admin.user-panel.get-users-transfer',
                ],
            ],
            [
                'key' => 'user-panel-save-users-transfer',
                'name' => '保存用户账期',
                'values' => [
                    'admin.user-panel.save-users-transfer',
                ],
            ],
            [
                'key' => 'user-panel-take-invoices-to-bills-transfer',
                'name' => '获取用户账单',
                'values' => [
                    'admin.user-panel.take-invoices-to-bills-transfer',
                ],
            ],
            [
                'key' => 'user-panel-export-invoices-transfer',
                'name' => '导出用户账单',
                'values' => [
                    'admin.user-panel.export-invoices-transfer',
                    'admin.user-panel.export-invoices-transfer.export-excel',
                ],
            ],
            [
                'key' => 'user-panel-take-statements-transfer',
                'name' => '查看用户流水',
                'values' => [
                    'admin.user-panel.take-statements-transfer',
                ],
            ],
            [
                'key' => 'user-panel-export-statements-transfer',
                'name' => '导出用户流水',
                'values' => [
                    'admin.user-panel.export-statements-transfer',
                    'admin.user-panel.export-statements-transfer.export-excel',
                ],
            ],
            [
                'key' => 'user-panel-take-vendors-template-transfer',
                'name' => '动态获取设置显示模板',
                'values' => [
                    'admin.user-panel.take-vendors-template-transfer',
                ],
            ],
            [
                'key' => 'user-panel-take-truck-charges-transfer',
                'name' => '获取卡车收费项',
                'values' => [
                    'admin.user-panel.take-truck-charges-transfer'
                ],
            ],
            [
                'key' => 'user-panel-save-truck-charges-transfer',
                'name' => '保存卡车收费项',
                'values' => [
                    'admin.user-panel.save-truck-charges-transfer'
                ],
            ]
        ],
    ],
    [
        'key' => 'user-statements',
        'name' => '账单与金额流水',
        'children' => [
            [
                'key' => 'user-statements-full-access',
                'name' => '完整数据访问',
                'values' => [
                    'admin.user-statements.full-access'
                ],
            ],
            [
                'key' => 'user-statements-index',
                'name' => '金额流水列表',
                'values' => [
                    'admin.user-statements.index'
                ],
            ],
            [
                'key' => 'user-statements-index-export-excel',
                'name' => '金额流水导出',
                'values' => [
                    'admin.user-statements.index.export-excel'
                ],
            ],
            [
                'key' => 'user-statements-bill',
                'name' => '欠费账单列表',
                'values' => [
                    'admin.user-statements.bill'
                ],
            ],
            [
                'key' => 'user-statements-create',
                'name' => '订单补扣/客户充值',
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
        'children' => [
            [
                'key' => 'statistical-data-full-access',
                'name' => '完整数据访问',
                'values' => [
                    'admin.statistical-data.full-access'
                ],
            ],
            [
                'key' => 'statistical-data-outbound-orders',
                'name' => '一件代发订单统计',
                'values' => [
                    'admin.statistical-data.outbound-orders'
                ],
            ],
            [
                'key' => 'statistical-data-bulk-outbound-orders',
                'name' => '大宗订单统计',
                'values' => [
                    'admin.statistical-data.bulk-outbound-orders'
                ],
            ],
            [
                'key' => 'statistical-data-profit-cashed-out',
                'name' => '销售提成提现统计',
                'values' => [
                    'admin.statistical-data.profit-cashed-out'
                ],
            ],
            [
                'key' => 'statistical-data-profit-details',
                'name' => '销售提成详情统计',
                'values' => [
                    'admin.statistical-data.profit-details'
                ],
            ],
            [
                'key' => 'statistical-data-profit-statements',
                'name' => '销售提成统计',
                'values' => [
                    'admin.statistical-data.profit-statements'
                ],
            ],
            [
                'key' => 'statistical-data-return-plan-entries',
                'name' => '退仓计划统计',
                'values' => [
                    'admin.statistical-data.return-plan-entries'
                ],
            ],
            [
                'key' => 'statistical-data-sales-performances',
                'name' => '销售业绩统计',
                'values' => [
                    'admin.statistical-data.sales-performances'
                ],
            ],
            [
                'key' => 'statistical-data-user-bills',
                'name' => '欠费账单统计',
                'values' => [
                    'admin.statistical-data.user-bills'
                ],
            ],
        ],
    ],
    [
        'key' => 'tools',
        'name' => '系统工具',
        'children' => [
            [
                'key' => 'daily-orders-index',
                'name' => '每日检视',
                'values' => [
                    'admin.daily-orders.index'
                ],
            ],
            [
                'key' => 'manifests-create',
                'name' => '生成当前Manifests',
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
                'values' => [
                    'admin.shipping-channels.index'
                ],
            ],
            [
                'key' => 'shipping-channels-batch-query-warehouse-channels',
                'name' => '批量查询仓库渠道列表',
                'values' => [
                    'admin.shipping-channels.batch-query-warehouse-channels'
                ],
            ],
            [
                'key' => 'packing-materials-index',
                'name' => '包材列表',
                'values' => [
                    'admin.packing-materials.index'
                ],
            ],
            [
                'key' => 'packing-materials-show',
                'name' => '包材详情',
                'values' => [
                    'admin.packing-materials.show'
                ],
            ],
            [
                'key' => 'packing-materials-create',
                'name' => '新建包材',
                'values' => [
                    'admin.packing-materials.create',
                    'admin.packing-materials.store',
                ],
            ],
            [
                'key' => 'packing-materials-edit',
                'name' => '修改包材',
                'values' => [
                    'admin.packing-materials.edit',
                    'admin.packing-materials.update',
                ],
            ],
            [
                'key' => 'packing-materials-destroy',
                'name' => '删除包材',
                'values' => [
                    'admin.packing-materials.destroy',
                ],
            ],
            [
                'key' => 'warehouse-address-index',
                'name' => '仓库地址列表',
                'values' => [
                    'admin.warehouse-address.index',
                ],
            ],
            [
                'key' => 'warehouse-address-set-default',
                'name' => '切换仓库',
                'values' => [
                    'admin.warehouse-address.set-default',
                ],
            ],
            [
                'key' => 'warehouse-address-show',
                'name' => '仓库详情',
                'values' => [
                    'admin.warehouse-address.show',
                ],
            ],
            [
                'key' => 'warehouse-address-edit',
                'name' => '修改仓库',
                'values' => [
                    'admin.warehouse-address.edit',
                    'admin.warehouse-address.update',
                ],
            ],
            [
                'key' => 'chukouyi-oauth2',
                'name' => '出口易OAuth鉴权',
                'values' => [
                    'admin.chukouyi.oauth2'
                ],
            ],
            [
                'key' => 'Ffedex-oauth2-start',
                'name' => 'FedEx鉴权',
                'values' => [
                    'admin.fedex.oauth2.start'
                ],
            ],
            [
                'key' => 'Ffedex-oauth2-token',
                'name' => 'FedEx获取Token',
                'values' => [
                    'admin.fedex.oauth2.token'
                ],
            ],
            [
                'key' => 'Uusps-oauth2-start',
                'name' => 'USPS鉴权',
                'values' => [
                    'admin.usps.oauth2.start'
                ],
            ],
            [
                'key' => 'Uusps-oauth2-token',
                'name' => 'USPS获取token',
                'values' => [
                    'admin.usps.oauth2.token'
                ],
            ],
            [
                'key' => 'reservations-ndex',
                'name' => '预约入库',
                'values' => [
                    'admin.reservations.index',
                    'admin.reservations.create',
                    'admin.reservations.store',
                    'admin.reservations.destroy',
                    'admin.reservations.update',
                    'admin.warehouse-entries.change-state',
                    'admin.bulk-warehouse-entries.change-state',
                ],
            ],
            [
                'key' => 'warehouse-bind-channels-index',
                'name' => '查看仓库绑定渠道',
                'values' => [
                    'admin.warehouse-bind-channels.index'
                ],
            ],
            [
                'key' => 'warehouse-bind-channels-save',
                'name' => '设置仓库绑定渠道',
                'values' => [
                    'admin.warehouse-bind-channels.save'
                ],
            ]
        ],
    ],
    [
        'key' => 'commodity-merge-preprocess',
        'name' => '产品合并预处理',
        'children' => [
            [
                'key' => 'commodities-merge-preprocess-pending-commodities',
                'name' => '待处理产品',
                'values' => [
                    'admin.commodities-merge-preprocess.pending-commodities',
                ],
            ],
            [
                'key' => 'commodities-merge-preprocess-commodity-plans',
                'name' => '产品处理计划列表',
                'values' => [
                    'admin.commodities-merge-preprocess.commodity-plans',
                ],
            ],
            [
                'key' => 'commodities-merge-preprocess-commodity-plans-store',
                'name' => '创建产品处理计划',
                'values' => [
                    'admin.commodities-merge-preprocess.commodity-plans.store',
                ],
            ],
            [
                'key' => 'commodities-merge-preprocess-commodity-plans-batch-confirm',
                'name' => '批量确认产品处理计划',
                'values' => [
                    'admin.commodities-merge-preprocess.commodity-plans.batch-confirm',
                ],
            ],
            [
                'key' => 'commodities-merge-preprocess-commodity-plans-confirm',
                'name' => '确认产品处理计划',
                'values' => [
                    'admin.commodities-merge-preprocess.commodity-plans.confirm',
                ],
            ],
            [
                'key' => 'commodities-merge-preprocess-commodity-plans-cancel',
                'name' => '作废产品处理计划',
                'values' => [
                    'admin.commodities-merge-preprocess.commodity-plans.cancel',
                ],
            ]
        ]
    ],
];
