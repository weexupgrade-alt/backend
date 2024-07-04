<?php

return [
    [
        'key' => 'accounts',
        'name' => '账号',
        'children' => [
            [
                'name' => '管理员列表',
                'values' => [
                    'admin.admin-users.index',
                    'admin.admin-users.user-manager',
                ],
            ],
            // [
            //     'name' => '管理员详情',
            //     'values' => [
            //         'admin.admin-users.show',
            //     ],
            // ],
            [
                'name' => '新建管理员',
                'values' => [
                    'admin.admin-users.create',
                    'admin.admin-users.store'
                ],
            ],
            [
                'name' => '修改管理员',
                'values' => [
                    'admin.admin-users.edit',
                    'admin.admin-users.update',
                    'admin.admin-users.assign-user',
                    'admin.admin-users.assigned-users'
                ],
            ],
            [
                'name' => '自定义管理员权限',
                'values' => [
                    'admin.admin-users.sync-permissions',
                ],
            ],
            [
                'name' => '删除管理员',
                'values' => [
                    'admin.admin-users.destroy'
                ],
            ],
            [
                'name' => '管理员角色列表',
                'values' => [
                    'admin.admin-roles.index',
                ],
            ],
            // [
            //     'name' => '管理员角色详情',
            //     'values' => [
            //         'admin.admin-roles.show'
            //     ],
            // ],
            [
                'name' => '新建管理员角色',
                'values' => [
                    'admin.admin-roles.create',
                    'admin.admin-roles.store'
                ],
            ],
            [
                'name' => '修改管理员角色',
                'values' => [
                    'admin.admin-roles.edit',
                    'admin.admin-roles.update',
                ],
            ],
            [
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
                'name' => '完整数据访问',
                'values' => [
                    'admin.users.full-access'
                ],
            ],
            [
                'name' => '客户列表',
                'values' => [
                    'admin.users.index',
                    'admin.users.show'
                ],
            ],
            [
                'name' => '修改客户',
                'values' => [
                    'admin.users.edit',
                    'admin.users.update'
                ],
            ],
            [
                'name' => '修改客户状态',
                'values' => [
                    'admin.users.change-state',
                    'admin.users.show-change-state'
                ],
            ],
            [
                'name' => '查看客户折扣',
                'values' => [
                    'admin.users.showDiscounts',
                    'admin.users.saveDiscounts'
                ],
            ],
            [
                'name' => '审核用户折扣',
                'values' => [
                    'admin.users.reviewDiscounts'
                ],
            ],
            [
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
                'name' => '完整数据访问',
                'values' => [
                    'admin.commodities.full-access'
                ],
            ],
            [
                'name' => '小包产品列表',
                'values' => [
                    'admin.commodities.index'
                ],
            ],
            [
                'name' => '小包产品导出',
                'values' => [
                    'admin.commodities.index.export-excel'
                ],
            ],
            [
                'name' => '小包产品详情',
                'values' => [
                    'admin.commodities.show'
                ],
            ],
            [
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
                'name' => '完整数据访问',
                'values' => [
                    'admin.warehouse-storages.full-access'
                ],
            ],
            [
                'name' => '小包出入库记录',
                'values' => [
                    'admin.inventory-logs.index'
                ],
            ],
            [
                'name' => '获取推荐储位',
                'values' => [
                    'admin.warehouse-entries.recommend'
                ],
            ],
            [
                'name' => '零星上架',
                'values' => [
                    'admin.scattered-put-away.shelves'
                ],
            ],
            [
                'name' => '获取储位信息',
                'values' => [
                    'admin.warehouse-storage.container'
                ],
            ],
            [
                'name' => '提交清点商品数据',
                'values' => [
                    'admin.warehouse-storage.stock-take'
                ],
            ],
            [
                'name' => '获取对应订单商品清点数据',
                'values' => [
                    'admin.warehouse-storage.get-stock-take'
                ],
            ],
            [
                'name' => '修改清点单打印',
                'values' => [
                    'admin.warehouse-storage.stock-take-print'
                ],
            ],
            [
                'name' => '下架任务列表',
                'values' => [
                    'admin.storage-task.list'
                ],
            ],[
                'name' => '订单补货',
                'values' => [
                    'admin.storage-task.create-outbound-transfer'
                ],
            ],[
                'name' => '下架任务完成',
                'values' => [
                    'admin.storage-task.finish'
                ],
            ],[
                'name' => '大转小/大转小完成',
                'values' => [
                    'admin.storage-task.finish-bulk-commodity'
                ],
            ],[
                'name' => '小转大/小转大完成',
                'values' => [
                    'admin.storage-task.finish-commodity'
                ],
            ],[
                'name' => '下架任务详情',
                'values' => [
                    'admin.storage-task.show'
                ],
            ],[
                'name' => '下架任务取消',
                'values' => [
                    'admin.storage-task.cancel'
                ],
            ],[
                'name' => '下架任务开始',
                'values' => [
                    'admin.storage-task.start'
                ],
            ],[
                'name' => '下架任务拒绝',
                'values' => [
                    'admin.storage-task.reject'
                ],
            ],[
                'name' => '储位可补货列表',
                'values' => [
                    'admin.storage-task.can-transfer-list'
                ],
            ],[
                'name' => '创建手动补货任务',
                'values' => [
                    'admin.storage-task.create-transfer'
                ],
            ],[
                'name' => '创建零星下架任务',
                'values' => [
                    'admin.storage-task.create-scatterd-deduce'
                ],
            ],[
                'name' => '商品转移搜索',
                'values' => [
                    'admin.storage-task.commodity-transfer-search'
                ],
            ],[
                'name' => '商品转移创建',
                'values' => [
                    'admin.storage-task.commodity-transfer-create'
                ],
            ],[
                'name' => '商品转移完成',
                'values' => [
                    'admin.storage-task.commodity-transfer-finish'
                ],
            ],[
                'name' => '获得商品占据储位',
                'values' => [
                    'admin.warehouse-commodities.containers'
                ],
            ],[
                'name' => '修改储位最大容量',
                'values' => [
                    'admin.warehouse-commodities.update-container'
                ],
            ],

            // [
            //     'name' => '盘点列表',
            //     'values' => [
            //         'admin.inventory-checks.index'
            //     ],
            // ],
            // [
            //     'name' => '盘点详情',
            //     'values' => [
            //         'admin.inventory-checks.show'
            //     ],
            // ],
            // [
            //     'name' => '新建盘点',
            //     'values' => [
            //         'admin.inventory-checks.create',
            //         'admin.inventory-checks.store'
            //     ],
            // ],
            [
                'name' => '小包储位查询',
                'values' => [
                    'admin.warehouse-commodities.index'
                ],
            ],
            [
                'name' => '小包库存转移',
                'values' => [
                    'admin.warehouse-commodities.transfer'
                ],
            ],
            [
                'name' => '零星上下架',
                'values' => [
                    'admin.scattered-put-away.index',
                    'admin.scattered-put-away.update'
                ],
            ],
            [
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
                'name' => '完整数据访问',
                'values' => [
                    'admin.warehouse-entries.full-access'
                ],
            ],
            [
                'name' => '仓库客户数据访问', //
                'values' => [
                    'admin.warehouse-entries.users-access'
                ],
            ],
            [
                'name' => '仓库小包产品数据访问',
                'values' => [
                    'admin.warehouse-entries.commodities-access'
                ],
            ],
            [
                'name' => '小包头程单列表',
                'values' => [
                    'admin.warehouse-entries.index'
                ],
            ],
            [
                'name' => '小包头程单导出',
                'values' => [
                    'admin.warehouse-entries.index.export-excel'
                ],
            ],
            [
                'name' => '小包头程单详情',
                'values' => [
                    'admin.warehouse-entries.show',
                    'admin.warehouse-entry-box-items.show'
                ],
            ],
            [
                'name' => '查看头程产品',
                'values' => [
                    'admin.warehouse-entries.detail',
                ],
            ],
            [
                'name' => '小包头程单上架',
                'values' => [
                    'admin.warehouse-entries.put-away',
                    'admin.warehouse-entries.do-put-away',
                    'admin.warehouse-entries.change-state',
                    'admin.warehouse-entries.search'
                ],
            ],
            [
                'name' => '打印小包头程单',
                'values' => [
                    'admin.warehouse-entries.print'
                ],
            ],
            [
                'name' => '删除小包头程单',
                'values' => [
                    'admin.warehouse-entries.destroy'
                ],
            ],
            [
                'name' => '机器人上架搜索头程单',
                'values' => [
                    'admin.robot.robot-warehouse-entry-search',
                ],
            ],
            [
                'name' => '机器人头程清点',
                'values' => [
                    'admin.robot.robot-warehouse-entry-stocktake',
                    'admin.robot.robot-warehouse-entry-get-stock-take',
                ],
            ],
            [
                'name' => '机器人提交上架作业',
                'values' => [
                    'admin.robot.robot-warehouse-entry-do-put-away-job',
                ],
            ],
            [
                'name' => '机器人取消上架作业',
                'values' => [
                    'admin.robot.robot-warehouse-entry-cancel-put-away-job',
                ],
            ],
            [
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
                'name' => '完整数据访问',
                'values' => [
                    'admin.outbound-orders.full-access'
                ],
            ],
            [
                'name' => '仓库客户数据访问', //
                'values' => [
                    'admin.outbound-orders.users-access'
                ],
            ],
            [
                'name' => '仓库小包产品数据访问',
                'values' => [
                    'admin.outbound-orders.commodities-access'
                ],
            ],
            [
                'name' => '一件代发订单列表',
                'values' => [
                    'admin.outbound-orders.index',
                    'admin.direct-orders.index'
                ],
            ],
            [
                'name' => '一件代发订单导出',
                'values' => [
                    'admin.outbound-orders.index.export-excel',
                    'admin.direct-orders.index.export-excel'
                ],
            ],
            [
                'name' => '一件代发订单详情',
                'values' => [
                    'admin.outbound-orders.show',
                    'admin.direct-orders.show',
                ],
            ],
            [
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
                'name' => '列表',
                'values' => [
                    'admin.commodity-discard.index'
                ],
            ],
            [
                'name' => '完成',
                'values' => [
                    'admin.commodity-discard.finish'
                ],
            ],
            [
                'name' => '批量完成',
                'values' => [
                    'admin.commodity-discard.batch-finish'
                ],
            ],
            [
                'name' => '作废',
                'values' => [
                    'admin.commodity-discard.cancel'
                ],
            ],
            [
                'name' => '批量作废',
                'values' => [
                    'admin.commodity-discard.batch-cancel'
                ],
            ],
            [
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
                'name' => '拣货出库列表',
                'values' => ['admin.batch-outbound-orders.index'],
            ],
            [
                'name' => '新建拣货批次',
                'values' => ['admin.batch-outbound-orders.create', 'admin.batch-outbound-orders.store'],
            ],
            [
                'name' => '打印拣货批次Label',
                'values' => ['admin.batch-outbound-orders.print-labels', 'admin.batch-outbound-orders.print-pick-list'],
            ],
            [
                'name' => '拣货批次详情',
                'values' => ['admin.batch-outbound-orders.show'],
            ],
            [
                'name' => '取消拣货批次',
                'values' => ['admin.batch-outbound-orders.cancel'],
            ],
            [
                'name' => '完成拣货批次',
                'values' => ['admin.batch-outbound-orders.finish'],
            ],
            [
                'name' => '出库单完成分拣',
                'values' => ['admin.outbound-orders.finishSort'],
            ],
            [
                'name' => '变更运输方式',
                'values' => [
                    'admin.outbound-orders.change-shipping-channel',
                    'admin.outbound-orders.change-order-shipping-channel'
                ],
            ],
            [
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
                'name' => '批量提交机器人分拣',
                'values' => ['admin.batch-outbound-orders.batch-sort-with-robot'],
            ],
            [
                'name' => '提交机器人分拣',
                'values' => ['admin.batch-outbound-orders.sort-with-robot'],
            ],
            [
                'name' => '重新推送拣货作业到机器人',
                'values' => ['admin.batch-outbound-orders.resend-robot-sort'],
            ],
            [
                'name' => '取消机器人分拣（终止拣货）',
                'values' => ['admin.batch-outbound-orders.cancel-robot-sort'],
            ],
            // [
            //     'name' => '暂停机器人分拣',
            //     'values' => ['admin.batch-outbound-orders.hold-robot-sort'],
            // ],
            // [
            //     'name' => '释放已暂停机器人分拣',
            //     'values' => ['admin.batch-outbound-orders.held-robot-sort-release'],
            // ],
            // [
            //     'name' => '更新机器人分拣',
            //     'values' => ['admin.batch-outbound-orders.update-robot-sort'],
            // ],
            [
                'name' => '从机器人分拣移除订单',
                'values' => ['admin.batch-outbound-orders.remove-order-from-robot-sort'],
            ],
            [
                'name' => '查询机器人分拣状态',
                'values' => ['admin.batch-outbound-orders.get-robot-sort-status'],
            ],
            [
                'name' => '扫描机器人出库单',
                'values' => ['admin.robot.robot-scan-order'],
            ],
        ]
    ],
    [
        'key' => 'bulk-order-batch',
        'name' => '大宗分拣出库',
        'children' => [
            [
                'name' => '大宗分拣中/已分拣列表',
                'values' => ['admin.batch-outbound-orders.index'],
            ],
            [
                'name' => '大宗待分拣列表',
                'values' => ['admin.batch-outbound-orders.wait-sort'],
            ],
            [
                'name' => '大宗创建分拣批次',
                'values' => ['admin.batch-outbound-orders.bulk-store'],
            ],
            [
                'name' => '打印状态',
                'values' => ['admin.batch-outbound-orders.bulk-print-state'],
            ],
            [
                'name' => '批量打印标签',
                'values' => ['admin.batch-outbound-orders.bulk-print-labels'],
            ],
            [
                'name' => '拣货批次详情',
                'values' => ['admin.batch-outbound-orders.show'],
            ],
            [
                'name' => '取消拣货批次',
                'values' => ['admin.batch-outbound-orders.cancel'],
            ],
            [
                'name' => '完成拣货批次',
                'values' => ['admin.batch-outbound-orders.finish'],
            ],
            [
                'name' => '批量提交机器人分拣',
                'values' => ['admin.batch-outbound-orders.batch-sort-with-robot'],
            ],
            [
                'name' => '提交机器人分拣',
                'values' => ['admin.batch-outbound-orders.sort-with-robot'],
            ],
            [
                'name' => '重新推送拣货作业到机器人',
                'values' => ['admin.batch-outbound-orders.resend-robot-sort'],
            ],
            [
                'name' => '取消机器人分拣（终止拣货）',
                'values' => ['admin.batch-outbound-orders.cancel-robot-sort'],
            ],
            [
                'name' => '从机器人分拣移除订单',
                'values' => ['admin.batch-outbound-orders.remove-order-from-robot-sort'],
            ],
            [
                'name' => '查询机器人分拣状态',
                'values' => ['admin.batch-outbound-orders.get-robot-sort-status'],
            ],
            [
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
                'name' => '完整数据访问',
                'values' => [
                    'admin.return-orders.full-access'
                ],
            ],
            [
                'name' => '仓库客户数据访问', //
                'values' => [
                    'admin.return-orders.users-access'
                ],
            ],
            [
                'name' => '仓库小包产品数据访问',
                'values' => [
                    'admin.return-orders.commodities-access'
                ],
            ],
            [
                'name' => '退件订单列表',
                'values' => [
                    'admin.return-orders.index'
                ],
            ],
            [
                'name' => '退件订单详情',
                'values' => [
                    'admin.return-orders.show',
                    'admin.order-items.show'
                ],
            ],
            [
                'name' => '退件订单上架',
                'values' => [
                    'admin.order-items.put-away-shelves',
                    'admin.return-orders.put-away',
                ],
            ],
            [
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
                'name' => '完整数据访问',
                'values' => [
                    'admin.bulk-commodities.full-access'
                ],
            ],
            [
                'name' => '大宗产品列表',
                'values' => [
                    'admin.bulk-commodities.index'
                ],
            ],
            [
                'name' => '大宗产品导出',
                'values' => [
                    'admin.bulk-commodities.index.export-excel'
                ],
            ],
            [
                'name' => '大宗产品详情',
                'values' => [
                    'admin.bulk-commodities.show'
                ],
            ],
            [
                'name' => '修改大宗产品',
                'values' => [
                    'admin.bulk-commodities.edit',
                    'admin.bulk-commodities.update',
                ],
            ],
            [
                'name' => '大宗产品弃置记录',
                'values' => [
                    'admin.bulk-commodities.discard-records'
                ],
            ],[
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
                'name' => '完整数据访问',
                'values' => [
                    'admin.bulk-warehouse-storages.full-access'
                ],
            ],
            [
                'name' => '获取推荐储位',
                'values' => [
                    'admin.bulk-warehouse-entries.recommend'
                ],
            ],
            [
                'name' => '提交清点商品数据',
                'values' => [
                    'admin.warehouse-storage.stock-take'
                ],
            ],
            [
                'name' => '获取对应订单商品清点数据',
                'values' => [
                    'admin.warehouse-storage.get-stock-take'
                ],
            ],
            [
                'name' => '修改清点单打印',
                'values' => [
                    'admin.warehouse-storage.stock-take-print'
                ],
            ],
            [
                'name' => '大宗储位查询',
                'values' => [
                    'admin.return-plan-entry-storage',
                    'admin.bulk-warehouse-commodities'
                ],
            ],
            [
                'name' => '大宗零星上下架',
                'values' => [
                    'admin.bulk-scattered.query',
                    'admin.bulk-scattered.change',
                    'admin.bulk-scattered-put-away.shelves',
                ],
            ],
            [
                'name' => '大宗库存列表',
                'values' => [
                    'admin.bulk-warehouse-commodities',
                ],
            ],
            [
                'name' => '大宗库存导出',
                'values' => [
                    'admin.bulk-warehouse-commodities.export-excel',
                ],
            ],
            [
                'name' => '大宗库内转移',
                'values' => [
                    'admin.bulk-storage-task.commodity-transfer-search',
                    'admin.bulk-storage-task.commodity-transfer-create',
                    'admin.bulk-storage-task.commodity-transfer-finish',
                ],
            ],
            [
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
                'name' => '完整数据访问',
                'values' => [
                    'admin.bulk-warehouse-entries.full-access'
                ],
            ],
            [
                'name' => '仓库客户数据访问', //
                'values' => [
                    'admin.bulk-warehouse-entries.users-access'
                ],
            ],
            [
                'name' => '仓库大宗产品数据访问',
                'values' => [
                    'admin.bulk-warehouse-entries.bulk-commodities-access'
                ],
            ],
            [
                'name' => '大宗头程单列表',
                'values' => [
                    'admin.bulk-warehouse-entries.index'
                ],
            ],
            [
                'name' => '大宗头程单导出',
                'values' => [
                    'admin.bulk-warehouse-entries.index.export-excel'
                ],
            ],
            [
                'name' => '大宗头程单详情',
                'values' => [
                    'admin.bulk-warehouse-entries.show',
                    'admin.bulk-warehouse-entry-box-items.show'
                ],
            ],
            [
                'name' => '修改大宗头程单',
                'values' => [
                    'admin.bulk-warehouse-entries.update',
                ],
            ],
            [
                'name' => '查看头程产品',
                'values' => [
                    'admin.bulk-warehouse-entries.count-tail'
                ],
            ],
            [
                'name' => '大宗头程单上架',
                'values' => [
                    'admin.bulk-warehouse-entries.search',
                    'admin.bulk-warehouse-entries.do-put-away',
                    'admin.bulk-warehouse-entries.change-state',
                ],
            ],
            [
                'name' => '清点大宗头程单货物',
                'values' => [
                    'admin.bulk-warehouse-entries.items-check'
                ],
            ],
            [
                'name' => '打印大宗头程单',
                'values' => [
                    'admin.bulk-warehouse-entries.print'
                ],
            ],
            [
                'name' => '删除大宗头程单',
                'values' => [
                    'admin.bulk-warehouse-entries.destroy'
                ],
            ],
            [
                'name' => '机器人上架搜索头程单',
                'values' => [
                    'admin.robot.robot-bulk-warehouse-entry-search',
                ],
            ],
            [
                'name' => '机器人头程清点',
                'values' => [
                    'admin.robot.robot-warehouse-entry-stocktake',
                    'admin.robot.robot-warehouse-entry-get-stock-take',
                ],
            ],
            [
                'name' => '机器人提交上架作业',
                'values' => [
                    'admin.robot.robot-warehouse-entry-do-put-away-job',
                ],
            ],
            [
                'name' => '机器人取消上架作业',
                'values' => [
                    'admin.robot.robot-warehouse-entry-cancel-put-away-job',
                ],
            ],
            [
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
                'name' => '完整数据访问',
                'values' => [
                    'admin.bulk-outbound-orders.full-access'
                ],
            ],
            [
                'name' => '仓库客户数据访问', //
                'values' => [
                    'admin.bulk-outbound-orders.users-access'
                ],
            ],
            [
                'name' => '仓库大宗产品数据访问',
                'values' => [
                    'admin.bulk-outbound-orders.bulk-commodities-access'
                ],
            ],
            [
                'name' => '大宗订单列表',
                'values' => [
                    'admin.bulk-outbound-orders.index'
                ],
            ],
            [
                'name' => '大宗订单列表导出',
                'values' => [
                    'admin.bulk-outbound-orders.index.export-excel'
                ],
            ],
            [
                'name' => '大宗订单详情',
                'values' => [
                    'admin.bulk-outbound-orders.show',
                    'admin.bulk-outbound-orders.get-box-page-data'
                ],
            ],
            [
                'name' => '修改订单状态',
                'values' => [
                    'admin.bulk-outbound-orders.edit',
                    'admin.bulk-outbound-orders.update',
                    'admin.bulk-outbound-orders.change-state',
                ],
            ],
            [
                'name' => '删除大宗订单',
                'values' => [
                    'admin.bulk-outbound-orders.destroy',
                    'admin.bulk-outbound-orders.spread-batch-delete'
                ],
            ],
            [
                'name' => '大宗订单批量打印',
                'values' => [
                    'admin.bulk-outbound-orders.print-labels',
                    'admin.bulk-outbound-orders.check-inventories',
                    'admin.bulk-outbound-orders.last-printed-at'
                ],
            ],
            [
                'name' => '大宗订单扣费',
                'values' => [
                    'admin.bulk-outbound-orders.charge'
                ],
            ],
            [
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
                'name' => '大宗订单附加费调整',
                'values' => [
                    'admin.bulk-outbound-orders.create-addtion-price',
                    'admin.bulk-outbound-orders.store-addtion-price',
                    'admin.bulk-outbound-orders.destroy-addtion-price'
                ],
            ],
            [
                'name' => '获取订单Tracking',
                'values' => [
                    'admin.bulk-outbound-orders.edit-tracking',
                    'admin.bulk-outbound-orders.get-label',
                    'admin.bulk-outbound-orders.get-labels',
                    'admin.bulk-outbound-order-delivery-boxes.get-label',
                ],
            ],
            [
                'name' => '打印拣货单',
                'values' => [
                    'admin.bulk-outbound-orders.print-pick-list'
                ],
            ],
            [
                'name' => '打印分箱单',
                'values' => [
                    'admin.bulk-outbound-orders.print-subbox-list'
                ],
            ],
            [
                'name' => '大宗订单新建分箱',
                'values' => [
                    'admin.bulk-outbound-orders.subBox',
                    'admin.bulk-delivery-boxes.create',
                    'admin.bulk-delivery-boxes.store'
                ],
            ],
            [
                'name' => '大宗订单修改分箱',
                'values' => [
                    'admin.bulk-delivery-boxes.edit',
                    'admin.bulk-delivery-boxes.update',
                ],
            ],
            [
                'name' => '大宗订单删除分箱',
                'values' => [
                    'admin.bulk-delivery-boxes.destroy',
                    'admin.bulk-outbound-order-delivery-boxes.delete-all',
                ],
            ],
            [
                'name' => '大宗订单修改Tracking',
                'values' => [
                    'admin.bulk-outbound-order-deliveries.batch-edit-tracking',
                    'admin.bulk-outbound-order-deliveries.batch-upload-tracking',
                    'admin.bulk-outbound-order-delivery-boxes.edit-tracking',
                    'admin.bulk-outbound-order-delivery-boxes.upload-tracking'
                ],
            ],
            [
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
                'name' => '完整数据访问',
                'values' => [
                    'admin.return-plan-entries.full-access'
                ],
            ],
            [
                'name' => '仓库客户数据访问', //
                'values' => [
                    'admin.return-plan-entries.users-access'
                ],
            ],
            [
                'name' => '仓库大宗产品数据访问',
                'values' => [
                    'admin.return-plan-entries.bulk-commodities-access'
                ],
            ],
            [
                'name' => '退仓订单列表',
                'values' => [
                    'admin.return-plan-entries.list',
                    'admin.return-plan-entries.show-box',
                    'admin.return-plan-entries.show'
                ],
            ],
            [
                'name' => '退仓订单上架',
                'values' => [
                    'admin.return-plan-entries.put-away-shelves',
                    'admin.return-plan-entries.put-away-batch-shelves',
                    'admin.return-plan-entries.search',
                ],
            ],
            [
                'name' => '退仓订单导出',
                'values' => [
                    'admin.return-plan-entries.list.export-excel',
                ],
            ],
            [
                'name' => '异常货物列表',
                'values' => [
                    'admin.return-plan-entry-errors.index'
                ]
            ],
            [
                'name' => '异常货物详情',
                'values' => [
                    'admin.return-plan-entry-errors.show'
                ]
            ],
            [
                'name' => '处理异常货物',
                'values' => [
                    'admin.return-plan-entry-errors.edit',
                    'admin.return-plan-entry-errors.update',
                ]
            ],
            [
                'name' => '异常货物换标上架',
                'values' => [
                    'admin.return-plan-entry-errors.charge-barcode-put-away',
                ]
            ],
            [
                'name' => '异常货物认领上架',
                'values' => [
                    'admin.return-plan-entry-errors.claim-barcode-put-away',
                ]
            ],
            [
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
                'name' => '退仓入库扫描',
                'values' => [
                    'admin.return-plan-entries.index',
                    'admin.return-plan-entries.search',
                    'admin.return-plan-entries.warehouse',
                ],
            ],
            [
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
                'name' => '询价单查询',
                'values' => [
                    'admin.truck.queries.index',
                    'admin.truck.queries.view',
                    'admin.truck.queries.show',
                    'admin.truck.queries.search',
                ],
            ],
            [
                'name' => '询价单报价',
                'values' => [
                    'admin.truck.queries.update'
                ],
            ],
            [
                'name' => '送货单查询',
                'values' => [
                    'admin.truck.deliveries.index',
                    'admin.truck.deliveries.view',
                    'admin.truck.deliveries.show',
                ],
            ],
            [
                'name' => '送货单更新',
                'values' => [
                    'admin.truck.deliveries.update'
                ],
            ],
            [
                'name' => '库内操作单查询',
                'values' => [
                    'admin.truck.inbound-orders.index',
                    'admin.truck.inbound-orders.view',
                    'admin.truck.inbound-orders.show'
                ],
            ],
            [
                'name' => '库内操作单操作',
                'values' => [
                    'admin.truck.inbound-orders.update',
                    'admin.truck.inbound-orders.destroy',
                ],
            ],
            [
                'name' => '操作条目查询',
                'values' => [
                    'admin.truck.outbound-orders.index',
                    'admin.truck.outbound-orders.view',
                    'admin.truck.outbound-orders.show',
                ],
            ],
            [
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
                'name' => '查看上架作业',
                'values' => [
                    'admin.robot.robot-putaway-jobs.index',
                    'admin.robot.robot-putaway-job.detail',
                    'admin.robot.robot-putaway-job.task',
                ],
            ],
            [
                'name' => '查看拣货作业',
                'values' => [
                    'admin.robot.robot-order-jobs.index',
                    'admin.robot.robot-order-jobs.task',
                ],
            ],
            [
                'name' => '查看机器人料箱',
                'values' => [
                    'admin.robot.robot-totes.index',
                    'admin.robot.robot-tote-bins.index',
                    'admin.robot.robot-tote.detail',
                ],
            ],
            [
                'name' => '查询机器人作业日志',
                'values' => ['admin.robot.event-logs.index'],
            ],
        ]
    ],
    [
        'key' => 'messages',
        'name' => '站内消息',
        'children' => [
            [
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
                'name' => '完整数据访问',
                'values' => [
                    'admin.support-tickets.full-access'
                ],
            ],
            [
                'name' => '工单列表',
                'values' => [
                    'admin.support-tickets.index'
                ],
            ],
            [
                'name' => '工单详情',
                'values' => [
                    'admin.support-tickets.show'
                ],
            ],
            [
                'name' => '工单赔付',
                'values' => [
                    'admin.support-tickets.compensate'
                ],
            ],
            [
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
                'name' => '完整数据访问',
                'values' => [
                    'admin.user-panel.full-access',
                ],
            ],
            [
                'name' => '删除/重置用户折扣数据',
                'values' => [
                    'admin.user-panel.reset-discounts-transfer',
                ],
            ],
            [
                'name' => '获取用户折扣数据',
                'values' => [
                    'admin.user-panel.take-discounts-transfer',
                ],
            ],
            [
                'name' => '保存用户折扣数据',
                'values' => [
                    'admin.user-panel.save-discounts-transfer',
                ],
            ],
            [
                'name' => '审核用户折扣数据',
                'values' => [
                    'admin.user-panel.confirm-discounts-transfer',
                ],
            ],
            [
                'name' => '获取用户渠道配置',
                'values' => [
                    'admin.user-panel.take-vendors-transfer',
                ],
            ],
            [
                'name' => '保存用户渠道配置',
                'values' => [
                    'admin.user-panel.save-vendors-transfer',
                ],
            ],
            [
                'name' => '获取用户考核参数',
                'values' => [
                    'admin.user-panel.take-discount-tests-transfer',
                ],
            ],
            [
                'name' => '保存用户考核参数',
                'values' => [
                    'admin.user-panel.save-discount-tests-transfer',
                ],
            ],
            [
                'name' => '确认用户考核参数',
                'values' => [
                    'admin.user-panel.confirm-discount-tests-transfer',
                ],
            ],
            [
                'name' => '获取用户账期',
                'values' => [
                    'admin.user-panel.get-users-transfer',
                ],
            ],
            [
                'name' => '保存用户账期',
                'values' => [
                    'admin.user-panel.save-users-transfer',
                ],
            ],
            [
                'name' => '获取用户账单',
                'values' => [
                    'admin.user-panel.take-invoices-to-bills-transfer',
                ],
            ],
            [
                'name' => '导出用户账单',
                'values' => [
                    'admin.user-panel.export-invoices-transfer',
                    'admin.user-panel.export-invoices-transfer.export-excel',
                ],
            ],
            [
                'name' => '查看用户流水',
                'values' => [
                    'admin.user-panel.take-statements-transfer',
                ],
            ],
            [
                'name' => '导出用户流水',
                'values' => [
                    'admin.user-panel.export-statements-transfer',
                    'admin.user-panel.export-statements-transfer.export-excel',
                ],
            ],
            [
                'name' => '动态获取设置显示模板',
                'values' => [
                    'admin.user-panel.take-vendors-template-transfer',
                ],
            ],
            [
                'name' => '获取卡车收费项',
                'values' => [
                    'admin.user-panel.take-truck-charges-transfer'
                ],
            ],
            [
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
                'name' => '完整数据访问',
                'values' => [
                    'admin.user-statements.full-access'
                ],
            ],
            [
                'name' => '金额流水列表',
                'values' => [
                    'admin.user-statements.index'
                ],
            ],
            [
                'name' => '金额流水导出',
                'values' => [
                    'admin.user-statements.index.export-excel'
                ],
            ],
            [
                'name' => '欠费账单列表',
                'values' => [
                    'admin.user-statements.bill'
                ],
            ],
            [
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
                'name' => '完整数据访问',
                'values' => [
                    'admin.statistical-data.full-access'
                ],
            ],
            [
                'name' => '一件代发订单统计',
                'values' => [
                    'admin.statistical-data.outbound-orders'
                ],
            ],
            [
                'name' => '大宗订单统计',
                'values' => [
                    'admin.statistical-data.bulk-outbound-orders'
                ],
            ],
            [
                'name' => '销售提成提现统计',
                'values' => [
                    'admin.statistical-data.profit-cashed-out'
                ],
            ],
            [
                'name' => '销售提成详情统计',
                'values' => [
                    'admin.statistical-data.profit-details'
                ],
            ],
            [
                'name' => '销售提成统计',
                'values' => [
                    'admin.statistical-data.profit-statements'
                ],
            ],
            [
                'name' => '退仓计划统计',
                'values' => [
                    'admin.statistical-data.return-plan-entries'
                ],
            ],
            [
                'name' => '销售业绩统计',
                'values' => [
                    'admin.statistical-data.sales-performances'
                ],
            ],
            [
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
                'name' => '每日检视',
                'values' => [
                    'admin.daily-orders.index'
                ],
            ],
            [
                'name' => 'Manifests列表',
                'values' => [
                    'admin.manifests.index'
                ],
            ],
            [
                'name' => '生成当前Manifests',
                'values' => [
                    'admin.manifests.create',
                    'admin.manifests.store',
                    'admin.manifests.edit',
                    'admin.manifests.update',
                ],
            ],
            [
                'name' => '渠道列表',
                'values' => [
                    'admin.shipping-channels.index'
                ],
            ],
            [
                'name' => '批量查询仓库渠道列表',
                'values' => [
                    'admin.shipping-channels.batch-query-warehouse-channels'
                ],
            ],
            [
                'name' => '包材列表',
                'values' => [
                    'admin.packing-materials.index'
                ],
            ],
            [
                'name' => '包材详情',
                'values' => [
                    'admin.packing-materials.show'
                ],
            ],
            [
                'name' => '新建包材',
                'values' => [
                    'admin.packing-materials.create',
                    'admin.packing-materials.store',
                ],
            ],
            [
                'name' => '修改包材',
                'values' => [
                    'admin.packing-materials.edit',
                    'admin.packing-materials.update',
                ],
            ],
            [
                'name' => '删除包材',
                'values' => [
                    'admin.packing-materials.destroy',
                ],
            ],
            [
                'name' => '仓库地址列表',
                'values' => [
                    'admin.warehouse-address.index',
                ],
            ],
            [
                'name' => '切换仓库',
                'values' => [
                    'admin.warehouse-address.set-default',
                ],
            ],
            [
                'name' => '仓库详情',
                'values' => [
                    'admin.warehouse-address.show',
                ],
            ],
            [
                'name' => '修改仓库',
                'values' => [
                    'admin.warehouse-address.edit',
                    'admin.warehouse-address.update',
                ],
            ],
            [
                'name' => '出口易OAuth鉴权',
                'values' => [
                    'admin.chukouyi.oauth2'
                ],
            ],
            [
                'name' => 'FedEx鉴权',
                'values' => [
                    'admin.fedex.oauth2.start'
                ],
            ],
            [
                'name' => 'FedEx获取Token',
                'values' => [
                    'admin.fedex.oauth2.token'
                ],
            ],
            [
                'name' => 'USPS鉴权',
                'values' => [
                    'admin.usps.oauth2.start'
                ],
            ],
            [
                'name' => 'USPS获取token',
                'values' => [
                    'admin.usps.oauth2.token'
                ],
            ],
            [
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
                'name' => '查看仓库绑定渠道',
                'values' => [
                    'admin.warehouse-bind-channels.index'
                ],
            ],
            [
                'name' => '设置仓库绑定渠道',
                'values' => [
                    'admin.warehouse-bind-channels.save'
                ],
            ]
        ],
    ]
];
