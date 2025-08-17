<?php

// @codingStandardsIgnoreStart
return [
    [
        'key' => 'menu-home',
        'name' => '首页面板',
        'icon' => 'dashboard',
        'name_en' => 'Home',
        'children' => [
            [
                'path' => '/admin',
                'name' => '首页面板',
                'name_en' => 'Home'
            ]
        ],
    ],
    [
        'key' => 'customer-management',
        'name' => '客户管理',
        'icon' => 'users',
        'name_en' => 'Customer management',
        'children' => [
            [
                'path' => '/admin/users',
                'name' => '客户信息列表',
                'name_en' => 'Customer information list'
            ]
        ],
    ],
    [
        'key' => 'commodity-management',
        'name' => '产品管理',
        'icon' => 'shopping-cart',
        'name_en' => 'Commodity management',
        'children' => [
            [
                'path' => '/admin/commodities',
                'name' => '产品列表',
                'name_en' => 'Commodity list'
            ]
        ],
    ],
    [
        'key' => 'todo-tasks',
        'name' => '待办任务管理',
        'icon' => 'tasks',
        'name_en' => 'Todo Tasks',
        'children' => [
            [
                'path' => '/admin/commodities/tasks',
                'name' => '库内产品待办',
                'name_en' => 'Warehouse commodity tasks'
            ]
        ],
    ],
    [
        'key' => 'commodity-transfer',
        'name' => '产品转移管理',
        'icon' => 'random',
        'name_en' => 'Commodity Transfer',
        'children' => [
            [
                'path' => '/admin/commodities/transfer',
                'name' => '产品库内转移',
                'name_en' => 'Intra warehouse transfer'
            ],
            [
                'path' => '/admin/commodities/manual-restock',
                'name' => '流通区产品补货',
                'name_en' => 'Stack area restocking'
            ],
            [
                'path' => '/admin/commodities/warehouse-storage-transfer-logs',
                'name' => '产品库内转移记录',
                'name_en' => 'Transfer records'
            ]
        ],
    ],
    [
        'key' => 'outbound-order-management',
        'name' => '出库管理',
        'icon' => 'truck',
        'name_en' => 'Outbound management',
        'children' => [
            [
                'path' => '/admin/outbound-orders',
                'name' => '出库订单列表',
                'name_en' => 'Outbound Orders List'
            ]
        ],
    ],
    [
        'key' => 'robot-management',
        'name' => '机器人管理',
        'icon' => 'android',
        'name_en' => 'Robot management',
        'children' => [
            [
                'path' => '/admin/robot/putaway',
                'name' => '机器人头程作业列表',
                'name_en' => 'Robot putaway jobs'
            ],
            [
                'path' => '/admin/robot/pickup',
                'name' => '机器人拣货作业列表',
                'name_en' => 'Robot pickup jobs'
            ],
            [
                'path' => '/admin/robot/pickup-failed',
                'name' => '机器人拣货失败订单',
                'name_en' => 'Robot pickup failed orders'
            ],
            [
                'path' => '/admin/robot/scan-order',
                'name' => '机器人扫描出库',
                'name_en' => 'Scan robot order'
            ],
            [
                'path' => '/admin/robot/restock',
                'name' => '机器人补货',
                'name_en' => 'Robot supply'
            ],
            [
                'path' => '/admin/robot/event-logs',
                'name' => '机器人作业日志',
                'name_en' => 'Robot event logs'
            ],
            [
                'path' => '/admin/robot/tote-list',
                'name' => '机器人料箱列表',
                'name_en' => 'Robot tote list'
            ],
            [
                'path' => '/admin/warehouse-entries/robot',
                'name' => '产品入库上架（机器人）',
                'name_en' => 'Commodity on shelf (robot)'
            ]
        ],
    ],
    [
        'key' => 'storage-management',
        'name' => '仓储管理',
        'icon' => 'database',
        'name_en' => 'Warehouse management',
        'children' => [
            [
                'path' => '/admin/warehouse-entries',
                'name' => '入库单列表',
                'name_en' => 'Inbound orders'
            ],
            [
                'path' => '/admin/warehouse-entries/preprocess-inbound-orders',
                'name' => '入库单预处理',
                'name_en' => 'Preprocessing of inventory orders'
            ],
            [
                'path' => '/admin/warehouse-entries/received-boxes',
                'name' => '箱子签收列表',
                'name_en' => 'Received Boxes'
            ],
            [
                'path' => '/admin/reservation',
                'name' => '预约入库',
                'name_en' => 'Scheduled stock-in'
            ],
            [
                'path' => '/admin/warehouse-entries/stocktake',
                'name' => '产品入库上架',
                'name_en' => 'Commodity on shelf'
            ],
            [
                'path' => '/admin/batch-outbound-orders',
                'name' => '产品拣货出库',
                'name_en' => 'Commodity picking'
            ],
            [
                'path' => '/admin/scattered-put-away',
                'name' => '零星上下架',
                'name_en' => 'Scattered put on/away'
            ],
            [
                'path' => '/admin/warehouse-commodities',
                'name' => '库存查询',
                'name_en' => 'Inventory query'
            ],
            [
                'path' => '/admin/commodity-discard-orders',
                'name' => '产品弃置管理',
                'name_en' => 'Commodity Disposal'
            ],
            [
                'path' => '/admin/commodities/discard/records',
                'name' => '产品弃置记录',
                'name_en' => 'Commodity disposal records'
            ],
            [
                'path' => '/admin/inventory-logs',
                'name' => '出入库记录',
                'name_en' => 'Inventory logs'
            ],
            [
                'path' => '/admin/return-plan-entry-storage',
                'name' => '储位管理',
                'name_en' => 'Container management'
            ]
        ],
    ],
    [
        'key' => 'new-sorting-outbound',
        'name' => '新版分拣出库',
        'icon' => 'database',
        'name_en' => 'New version sorting',
        'children' => [
            [
                'path' => '/admin/hybrid-pickup/create',
                'name' => '领取拣货作业',
                'name_en' => 'Create Hybrid Pickup'
            ],
            [
                'path' => '/admin/hybrid-pickup/finish',
                'name' => '完成拣货作业',
                'name_en' => 'Complete hybrid pickup'
            ],
            [
                'path' => '/admin/hybrid-pickup/list',
                'name' => '混合拣货作业列表',
                'name_en' => 'Hybrid Picking Job List'
            ],
            [
                'path' => '/admin/hybrid-pickup/pickup-failed',
                'name' => '混合拣货失败列表',
                'name_en' => 'Hybrid Picking Failed List'
            ],
            [
                'path' => '/admin/hybrid-pickup/scan',
                'name' => '扫描出库',
                'name_en' => 'Scan orders'
            ],
            [
                'path' => '/admin/hybrid-pickup/event-logs',
                'name' => '作业日志',
                'name_en' => 'Event logs'
            ]
        ],
    ],
    [
        'key' => 'logistics-management',
        'name' => '物流管理',
        'icon' => 'exchange',
        'name_en' => 'Logistics management',
        'children' => [
            [
                'path' => '/admin/scan-order',
                'name' => '扫描出库',
                'name_en' => 'Scan orders'
            ],
            [
                'path' => '/admin/scan-geometry-order',
                'name' => '几何扫描出库',
                'name_en' => 'Geometry scan order'
            ],
            [
                'path' => '/admin/scan-order/uncharged',
                'name' => '未扣费订单',
                'name_en' => 'Uncharged orders'
            ],
            [
                'path' => '/admin/outbound-orders/change-shipping-channel',
                'name' => '变更运输方式',
                'name_en' => 'Change shipping method'
            ],
            [
                'path' => '/admin/daily-orders',
                'name' => '每日检视',
                'name_en' => 'Daily review'
            ]
        ],
    ],
    [
        'key' => 'truck-service',
        'name' => '卡车服务',
        'icon' => 'truck',
        'name_en' => 'Truck service',
        'children' => [
            [
                'path' => '/admin/truck-service/queries',
                'name' => '询价单列表',
                'name_en' => 'Inquiry list'
            ],
            [
                'path' => '/admin/truck-service/deliveries',
                'name' => '送货单列表',
                'name_en' => 'Delivery list'
            ],
            [
                'path' => '/admin/truck-service/inbound-outbound-orders',
                'name' => '库内操作单列表',
                'name_en' => 'Inbound/outbound List'
            ]
        ],
    ],
    [
        'key' => 'return-order-management',
        'name' => '退件管理',
        'icon' => 'share-square',
        'name_en' => 'Return orders',
        'children' => [
            [
                'path' => '/admin/return-orders',
                'name' => '退件订单列表',
                'name_en' => 'Return order list'
            ],
            [
                'path' => '/admin/return-orders/put-away',
                'name' => '退件订单上架',
                'name_en' => 'Return orders puton'
            ]
        ],
    ],
    [
        'key' => 'return-plan-management',
        'name' => '退仓管理',
        'icon' => 'mail-reply',
        'name_en' => 'Return plans',
        'children' => [
            [
                'path' => '/admin/return-plan-entries/list',
                'name' => '退仓入库清单',
                'name_en' => 'Return plans list'
            ],
            [
                'path' => '/admin/return-plan-entries',
                'name' => '退仓入库扫描',
                'name_en' => 'Return plans scan'
            ],
            [
                'path' => '/admin/return-plan-entries/warehouse-storage',
                'name' => '退仓入库删除',
                'name_en' => 'Delete return plan'
            ],
            [
                'path' => '/admin/return-plan-entry-errors',
                'name' => '异常货物处理',
                'name_en' => 'Abnormal cargo handling'
            ]
        ],
    ],
    [
        'key' => 'financial-management',
        'name' => '财务管理',
        'icon' => 'money',
        'name_en' => 'Financial management',
        'children' => [
            [
                'path' => '/admin/user-statements',
                'name' => '金额流水',
                'name_en' => 'User statements'
            ],
            [
                'path' => '/admin/user-statements/create',
                'name' => '订单补扣/客户充值',
                'name_en' => 'Order rebilling/customer recharge'
            ],
            [
                'path' => '/admin/user-statements/bill-list',
                'name' => '账单列表',
                'name_en' => 'Bill list'
            ]
        ],
    ],
    [
        'key' => 'message-management',
        'name' => '消息管理',
        'icon' => 'envelope-open',
        'name_en' => 'Message management',
        'children' => [
            [
                'path' => '/admin/messages',
                'name' => '站内消息',
                'name_en' => 'Messages'
            ],
            [
                'path' => '/admin/support-tickets',
                'name' => '工单列表',
                'name_en' => 'Support tickets list'
            ]
        ],
    ],
    [
        'key' => 'system-setting',
        'name' => '系统设置',
        'icon' => 'cog',
        'name_en' => 'System setting',
        'children' => [
            [
                'path' => '/admin/change-password',
                'name' => '修改密码',
                'name_en' => 'Change password'
            ],
            [
                'path' => '/admin/shipping-channels',
                'name' => '渠道设置',
                'name_en' => 'Channel settings'
            ],
            [
                'path' => '/admin/packing-materials',
                'name' => '包材设置',
                'name_en' => 'Packaging material setting'
            ],
            [
                'path' => '/admin/admin-users',
                'name' => '管理员管理',
                'name_en' => 'Admin management'
            ],
            [
                'path' => '/admin/admin-roles',
                'name' => '管理员角色管理',
                'name_en' => 'Admin role management'
            ],
            [
                'path' => '/admin/admin-users/user-manager',
                'name' => '客户归属管理',
                'name_en' => 'Customer ownership management'
            ],
            [
                'path' => '/admin/warehouse-address',
                'name' => '仓库管理',
                'name_en' => 'Warehouse management'
            ]
        ],
    ]
];
// @codingStandardsIgnoreEnd
