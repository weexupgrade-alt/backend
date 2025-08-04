<?php

// @codingStandardsIgnoreStart
return [
    [
        'key' => 'accounts',
        'name' => '账号管理',
        'name_en' => 'Account Management',
        'children' => [
            [
                'name' => '认证信息',
                'name_en' => 'Authentication',
                'values' => [
                    'home.certificate.index',
                    'home.certificate.update'
                ],
            ],
            [
                'name' => '修改手机',
                'name_en' => 'Change Mobile',
                'values' => [
                    'home.account.send-email-code',
                    'home.account.send-email-verify',
                    'home.account.check-email-verify',
                    'home.account.change-mobile'
                ],
            ],
            [
                'name' => '修改邮箱',
                'name_en' => 'Change Email',
                'values' => [
                    'home.account.change-email',
                    'home.account.send-email-verify',
                    'home.account.check-email-verify',
                    'home.account.change-mobile'
                ],
            ],

            [
                'name' => '修改密码',
                'name_en' => 'Change Password',
                'values' => [
                    'home.account.change-password'
                ],
            ],
            [
                'name' => 'Api Tokens',
                'name_en' => 'Api Tokens',
                'values' => [
                    'home.account.create-token'
                ],
            ],
            [
                'name' => '参数设置',
                'name_en' => 'Settings',
                'values' => [
                    'home.settings.index',
                    'home.settings.store',
                    'home.settings.create',
                    'home.settings.show',
                    'home.settings.update',
                    'home.settings.destroy',
                    'home.settings.edit'
                ],
            ],
            [
                'name' => '微信授权账号管理',
                'name_en' => 'WeChat Authorization',
                'values' => [
                    'weixin.accounts',
                    'weixin.bind-qr-code',
                    'weixin.account.delete',
                ],
            ]
        ]
    ],
    [
        'key' => 'employees',
        'name' => '子账号管理',
        'name_en' => 'Sub-account Management',
        'children' => [
            [
                'name' => '列表',
                'name_en' => 'List',
                'values' => [
                    'home.user-employees.index'
                ],
            ],
            [
                'name' => '新建',
                'name_en' => 'Create',
                'values' => [
                    'home.user-employees.store',
                    'home.user-employees.create'
                ]
            ],
            [
                'name' => '修改',
                'name_en' => 'Edit',
                'values' => [
                    'home.user-employees.show',
                    'home.user-employees.update',
                    'home.user-employees.edit'
                ],
            ],
            [
                'name' => '详情',
                'name_en' => 'Detail',
                'values' => [
                    'home.user-employees.show'
                ],
            ],
            [
                'name' => '删除',
                'name_en' => 'Delete',
                'values' => [
                    'home.user-employees.destroy'
                ],
            ]
        ]
    ],
    [
        'key' => 'messages',
        'name' => '站内消息',
        'name_en' => 'Messages',
        'children' => [
            [
                'name' => '列表',
                'name_en' => 'List',
                'values' => [
                    'home.messages.index'
                ],
            ],
            [
                'name' => '标记已读',
                'name_en' => 'Mark as Read',
                'values' => [
                    'home.messages.mark-all-as-read',
                    'home.messages.read-all-new',
                    'home.messages.read-all',
                    'home.messages.read-all-batch'
                ]
            ],
            [
                'name' => '详情',
                'name_en' => 'Detail',
                'values' => [
                    'home.messages.show'
                ],
            ]
        ]
    ],
    [
        'key' => 'warehouses',
        'name' => '仓库管理',
        'name_en' => 'Warehouse Management',
        'children' => [
            [
                'name' => '切换默认仓库',
                'name_en' => 'Switch Default Warehouse',
                'values' => [
                    'home.warehouse-address.set-default'
                ],
            ]
        ]
    ],
    [
        'key' => 'support-tickets',
        'name' => '工单',
        'name_en' => 'Support Tickets',
        'children' => [
            [
                'name' => '列表',
                'name_en' => 'List',
                'values' => [
                    'home.support-tickets.index'
                ],
            ],
            [
                'name' => '新建',
                'name_en' => 'Create',
                'values' => [
                    'home.support-tickets.choose-category',
                    'home.support-tickets.store',
                    'home.support-tickets.create',
                ]
            ],
            [
                'name' => '详情',
                'name_en' => 'Detail',
                'values' => [
                    'home.support-tickets.show'
                ],
            ],
            [
                'name' => '处理',
                'name_en' => 'Process',
                'values' => [
                    'home.support-tickets.close',
                    'home.support-tickets.reopen',
                    'home.support-tickets.reply',
                    'home.support-tickets.show',
                    'home.support-tickets.update',
                    'home.support-tickets.edit'
                ],
            ],
        ]
    ],
    [
        'key' => 'user-statements',
        'name' => '金额流水',
        'name_en' => 'Transaction Records',
        'children' => [
            [
                'name' => '金额流水列表',
                'name_en' => 'Transaction List',
                'values' => [
                    'home.user-statements.index',
                ],
            ],
            [
                'name' => '金额流水导出',
                'name_en' => 'Export Transactions',
                'values' => [
                    'home.user-statements.export',
                ],
            ]
        ]
    ],
    [
        'key' => 'user-statements-bill',
        'name' => '已出账单',
        'name_en' => 'Billed Statements',
        'children' => [
            [
                'name' => '已出账单列表',
                'name_en' => 'Billed List',
                'values' => [
                    'home.user-statements.bill',
                ],
            ],
            [
                'name' => '已出账单导出',
                'name_en' => 'Export Billed',
                'values' => [
                    'home.user-statements.bill.export',
                ],
            ]
        ]
    ],
    [
        'key' => 'online-charge',
        'name' => '在线充值',
        'name_en' => 'Online Recharge',
        'children' => [
            [
                'name' => '充值',
                'name_en' => 'Recharge',
                'values' => [
                    'home.online-charge.index',
                    'home.online-charge.search',
                    'home.online-charge.create'
                ],
            ]
        ]
    ],
    [
        'key' => 'commodities',
        'name' => '产品',
        'name_en' => 'Products',
        'children' => [
            [
                'name' => '列表',
                'name_en' => 'List',
                'values' => [
                    'home.commodities.index'
                ],
            ],
            [
                'name' => '创建',
                'name_en' => 'Create',
                'values' => [
                    'home.commodities.store',
                ],
            ],
            [
                'name' => '批量创建',
                'name_en' => 'Batch Create',
                'values' => [
                    'home.commodities.batch-store',
                ],
            ],
            [
                'name' => '查看',
                'name_en' => 'View',
                'values' => [
                    'home.commodities.show'
                ],
            ],
            [
                'name' => '修改',
                'name_en' => 'Edit',
                'values' => [
                    'home.commodities.show',
                    'home.commodities.update',
                ],
            ],
            [
                'name' => '启用',
                'name_en' => 'Enable',
                'values' => [
                    'home.commodities.enable'
                ],
            ],
            [
                'name' => '禁用',
                'name_en' => 'Disable',
                'values' => [
                    'home.commodities.destroy'
                ],
            ],
            [
                'name' => '打印标签',
                'name_en' => 'Print Label',
                'values' => [
                    'home.commodities.print'
                ],
            ],
            [
                'name' => '待转为小包产品任务',
                'name_en' => 'Pending Small Package Tasks',
                'values' => [
                    'home.storage-task.list'
                ],
            ]
        ]
    ],
    [
        'key' => 'inventory-logs',
        'name' => '出入库记录',
        'name_en' => 'Inventory Logs',
        'children' => [
            [
                'name' => '列表',
                'name_en' => 'List',
                'values' => [
                    'home.inventory-logs.index'
                ],
            ]
        ]
    ],
    [
        'key' => 'warehouse-commodities',
        'name' => '库存列表',
        'name_en' => 'Inventory List',
        'children' => [
            [
                'name' => '列表',
                'name_en' => 'List',
                'values' => [
                    'home.warehouse-commodities.index'
                ],
            ],
            [
                'name' => '查看批次',
                'name_en' => 'View Batch',
                'values' => [
                    'home.warehouse-commodities.batch'
                ],
            ]
        ]
    ],
    [
        'key' => 'warehouse-entries',
        'name' => '头程单(我的入库单)',
        'name_en' => 'Inbound Orders',
        'children' => [
            [
                'name' => '列表',
                'name_en' => 'List',
                'values' => [
                    'home.warehouse-entries.index'
                ],
            ],
            [
                'name' => '新建入库单',
                'name_en' => 'Create Inbound Order',
                'values' => [
                    'home.commodities.index',
                    'home.warehouse-entries.store',
                ],
            ],
            [
                'name' => '批量导入',
                'name_en' => 'Batch Import',
                'values' => [
                    'home.warehouse-entries.batch-store',
                ],
            ],
            [
                'name' => '查看',
                'name_en' => 'View',
                'values' => [
                    'home.warehouse-entries.detail',
                    'home.warehouse-entries.count.detail',
                    'home.warehouse-entries.show'
                ],
            ],
            [
                'name' => '编辑',
                'name_en' => 'Edit',
                'values' => [
                    'home.commodities.index',
                    'home.warehouse-entries.update',
                ],
            ],
            [
                'name' => '运输前编辑',
                'name_en' => 'Edit Before Shipping',
                'values' => [
                    'home.commodities.index',
                    'home.warehouse-entries.update-before-shipping',
                ],
            ],
            [
                'name' => '修改状态',
                'name_en' => 'Change Status',
                'values' => [
                    'home.warehouse-entries.change-state'
                ],
            ],
            [
                'name' => '打印',
                'name_en' => 'Print',
                'values' => [
                    'home.warehouse-entries.print'
                ],
            ],
            [
                'name' => '删除',
                'name_en' => 'Delete',
                'values' => [
                    'home.warehouse-entries.destroy'
                ],
            ],
            [
                'name' => '批量删除',
                'name_en' => 'Batch Delete',
                'values' => [
                    'home.warehouse-entries.spread-batch-delete'
                ],
            ]
        ]
    ],
    [
        'key' => 'direct-orders',
        'name' => '虚拟仓管理',
        'name_en' => 'Direct Order Management',
        'children' => [
            [
                'name' => '新建虚拟仓出库单',
                'name_en' => 'Create Direct Outbound Order',
                'values' => [
                    'home.direct-orders.create',
                    'home.shipping-channels.all',
                    'home.shipping-channels.index',
                    'home.commodities.index',
                    'home.outbound-orders.store',
                    'home.outbound-orders.batch-store'
                ],
            ]
        ]
    ],
    [
        'key' => 'outbound-orders',
        'name' => '出库单',
        'name_en' => 'Outbound Orders',
        'children' => [
            [
                'name' => '新建出库订单',
                'name_en' => 'Create Outbound Order',
                'values' => [
                    'home.shipping-channels.all',
                    'home.shipping-channels.index',
                    'home.commodities.index',
                    'home.outbound-orders.store',
                    'home.outbound-orders.batch-store',
                    'amazon-warehouses',
                    'home.outbound-orders.commodity_available_stock',
                ],
            ],
            [
                'name' => '出库订单列表',
                'name_en' => 'Outbound Order List',
                'values' => [
                    'home.shipping-channels.all',
                    'home.outbound-orders.index',
                ],
            ],
            [
                'name' => '订单未上传Label列表',
                'name_en' => 'Orders Without Labels',
                'values' => [
                    'home.outbound-orders.lack-label-orders'
                ],
            ],
            [
                'name' => '批量上传匹配Label',
                'name_en' => 'Batch Upload Labels',
                'values' => [
                    'home.outbound-order-delivery-boxes.batch-labels'
                ],
            ],
            [
                'name' => '批量上传文件',
                'name_en' => 'Batch Upload Files',
                'values' => [
                    'home.outbound-order-delivery-boxes.batch-upload-files'
                ],
            ],
            [
                'name' => '批量上传匹配箱唛',
                'name_en' => 'Batch Upload Box Marks',
                'values' => [
                    'home.outbound-orders.batch-picking-slips'
                ],
            ],
            [
                'name' => '查看',
                'name_en' => 'View',
                'values' => [
                    'home.outbound-orders.show',
                    'home.outbound-orders.get-box-page-data',
                ],
            ],
            [
                'name' => '修改',
                'name_en' => 'Edit',
                'values' => [
                    'home.outbound-orders.show',
                    'home.outbound-orders.update',
                    'home.shipping-channels.all',
                    'home.shipping-channels.index',
                    'home.commodities.index',
                    'home.outbound-orders.get-box-page-data',
                    'amazon-warehouses',
                    'home.outbound-orders.commodity_available_stock',
                ],
            ],
            [
                'name' => '修改订单状态',
                'name_en' => 'Change Order Status',
                'values' => [
                    'home.outbound-orders.change-state',
                    'home.outbound-orders.spread-batch-confirm'
                ],
            ],
            [
                'name' => '一键重发',
                'name_en' => 'Resend',
                'values' => [
                    'home.outbound-orders.duplicate'
                ],
            ],
            [
                'name' => '删除出库单',
                'name_en' => 'Delete Outbound Order',
                'values' => [
                    'home.outbound-orders.destroy',
                    'home.outbound-orders.spread-batch-delete'
                ],
            ],
            [
                'name' => '添加\修改备注',
                'name_en' => 'Add/Edit Note',
                'values' => [
                    'home.outbound-orders.remark-save',
                ],
            ],
            [
                'name' => '获取箱唛',
                'name_en' => 'Get Box Mark',
                'values' => [
                    'home.outbound-orders.get-packing-slip',
                ],
            ],
            [
                'name' => '修改地址',
                'name_en' => 'Edit Address',
                'values' => [
                    'home.outbound-order-delivery.address-edit',
                    'home.outbound-order-delivery.address-save'
                ],
            ],
            [
                'name' => '创建分箱',
                'name_en' => 'Create Sub-box',
                'values' => [
                    'home.outbound-order-delivery-boxes.store',
                    'home.outbound-order-delivery-boxes.create'
                ],
            ],
            [
                'name' => '分箱列表',
                'name_en' => 'Sub-box List',
                'values' => [
                    'home.outbound-order-delivery-boxes.index'
                ],
            ],
            [
                'name' => '导出分箱结果',
                'name_en' => 'Export Sub-boxes',
                'values' => [
                    'home.outbound-orders.export-sub-boxes'
                ],
            ],
            [
                'name' => '分箱详情',
                'name_en' => 'Sub-box Detail',
                'values' => [
                    'home.outbound-order-delivery-boxes.show'
                ],
            ],
            [
                'name' => '修改分箱',
                'name_en' => 'Edit Sub-box',
                'values' => [
                    'home.outbound-order-delivery-boxes.update',
                    'home.outbound-order-delivery-boxes.edit'
                ],
            ],
            [
                'name' => '删除分箱',
                'name_en' => 'Delete Sub-box',
                'values' => [
                    'home.outbound-order-delivery-boxes.destroy',
                ],
            ],
            [
                'name' => 'Tracking',
                'name_en' => 'Tracking',
                'values' => [
                    'home.outbound-order-deliveries.index',
                    'home.outbound-order-deliveries.store',
                    'home.outbound-order-deliveries.show',
                    'home.outbound-order-deliveries.update',
                    'home.outbound-order-deliveries.destroy',
                    'home.outbound-order-deliveries.edit'
                ],
            ],
            [
                'name' => 'Tracking上传箱唛',
                'name_en' => 'Upload Box Mark',
                'values' => [
                    'home.outbound-order-deliveries.update-slip',
                    'home.delivery-item-new-barcodes.update-pdf'
                ],
            ],
            [
                'name' => 'Tracking批量上传/修改',
                'name_en' => 'Batch Upload/Edit Tracking',
                'values' => [
                    'home.outbound-order-deliveries.batch-edit-tracking',
                    'home.outbound-order-deliveries.batch-upload-tracking',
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
                'name' => '新建退件订单',
                'name_en' => 'Create Return Order',
                'values' => [
                    'home.return-orders.store',
                    'home.return-orders.create',
                    'home.shipping-channels.all',
                    'home.shipping-channels.index',
                    'home.commodities.index',
                ],
            ],
            [
                'name' => '批量新建退件订单（导入）',
                'name_en' => 'Batch Import Return Orders',
                'values' => [
                    'home.return-orders.create',
                    'home.shipping-channels.all',
                    'home.shipping-channels.index',
                    'home.return-orders.batch-store'
                ],
            ],
            [
                'name' => '退件订单列表',
                'name_en' => 'Return Order List',
                'values' => [
                    'home.return-orders.index',
                ],
            ],
            [
                'name' => '查看',
                'name_en' => 'View',
                'values' => [
                    'home.return-orders.show'
                ],
            ],
            [
                'name' => '修改',
                'name_en' => 'Edit',
                'values' => [
                    'home.return-orders.show',
                    'home.return-orders.update',
                    'home.return-orders.edit',
                    'home.shipping-channels.all',
                    'home.shipping-channels.index',
                    'home.commodities.index'
                ],
            ],
            [
                'name' => '确认订单',
                'name_en' => 'Confirm Order',
                'values' => [
                    'home.return-orders.confirm'
                ],
            ],
            [
                'name' => '补充物流信息',
                'name_en' => 'Add Shipping Info',
                'values' => [
                    'home.shipping-orders.update-order-manually',
                    'home.shipping-orders.edit-order-manually'
                ],
            ],
            [
                'name' => '删除',
                'name_en' => 'Delete',
                'values' => [
                    'home.return-orders.destroy'
                ],
            ],
        ]
    ],
    [
        'key' => 'shipping-charge-calculator',
        'name' => '运费计算器',
        'name_en' => 'Shipping Calculator',
        'children' => [
            [
                'name' => '运费计算',
                'name_en' => 'Calculate Shipping',
                'values' => [
                    'user.shipping-charge-calculator.index',
                    'user.shipping-charge-calculator.store'
                ],
            ]
        ]
    ],
    [
        'key' => 'reutrn-plan-commodities',
        'name' => '退仓计划-退仓商品',
        'name_en' => 'Return Plan - Commodities',
        'children' => [
            [
                'name' => '创建',
                'name_en' => 'Create',
                'values' => [
                    'return-plan.commodities.store',
                    'return-plan.commodities.batch-store',
                    'return-plan.commodities.create'
                ],
            ],
            [
                'name' => '列表',
                'name_en' => 'List',
                'values' => [
                    'return-plan.commodities.index'
                ],
            ],
            [
                'name' => '查看',
                'name_en' => 'View',
                'values' => [
                    'return-plan.commodities.show'
                ],
            ],
            [
                'name' => '修改',
                'name_en' => 'Edit',
                'values' => [
                    'return-plan.commodities.show',
                    'return-plan.commodities.update',
                    'return-plan.commodities.edit'
                ],
            ],
            [
                'name' => '打印标签',
                'name_en' => 'Print Label',
                'values' => [
                    'return-plan.commodities.print'
                ],
            ],
            [
                'name' => '弃置',
                'name_en' => 'Discard',
                'values' => [
                    'return-plan.commodities.discard'
                ],
            ],
            [
                'name' => '转为一般货物',
                'name_en' => 'Convert to Regular',
                'values' => [
                    'return-plan.commodities.change-type'
                ],
            ],
            [
                'name' => '禁用',
                'name_en' => 'Disable',
                'values' => [
                    'return-plan.commodities.destroy'
                ],
            ]
        ]
    ],
    [
        'key' => 'reutrn-plan-errors',
        'name' => '退仓计划-异常货物处理',
        'name_en' => 'Return Plan - Exception Handling',
        'children' => [
            [
                'name' => '创建',
                'name_en' => 'Create',
                'values' => [
                    'return-plan.errors.store',
                    'return-plan.errors.create'
                ],
            ],
            [
                'name' => '列表',
                'name_en' => 'List',
                'values' => [
                    'return-plan.errors.index'
                ],
            ],
            [
                'name' => '查看',
                'name_en' => 'View',
                'values' => [
                    'return-plan.errors.show'
                ],
            ],
            [
                'name' => '修改',
                'name_en' => 'Edit',
                'values' => [
                    'return-plan.errors.show',
                    'return-plan.errors.update',
                    'return-plan.errors.edit',
                ],
            ],
            [
                'name' => '删除',
                'name_en' => 'Delete',
                'values' => [
                    'return-plan.errors.destroy',
                ],
            ]
        ]
    ],
    [
        'key' => 'reutrn-plan',
        'name' => '退仓计划-基本信息',
        'name_en' => 'Return Plan - Basic Info',
        'children' => [
            [
                'name' => '基本信息（统计）',
                'name_en' => 'Basic Info (Stats)',
                'values' => [
                    'return-plan.index'
                ],
            ],
            [
                'name' => '新建退仓计划',
                'name_en' => 'Create Return Plan',
                'values' => [
                    'home.commodities.index',
                    'return-plan.return-plan-entries.store',
                    'return-plan.return-plan-entries.batch-store',
                    'return-plan.return-plan-entries.create'
                ],
            ],
            [
                'name' => '退仓计划列表',
                'name_en' => 'Return Plan List',
                'values' => [
                    'return-plan.return-plan-entries.index'
                ],
            ],
            [
                'name' => '查看退仓计划',
                'name_en' => 'View Return Plan',
                'values' => [
                    'return-plan.return-plan-entries.show'
                ],
            ],
            [
                'name' => '修改退仓计划',
                'name_en' => 'Edit Return Plan',
                'values' => [
                    'home.commodities.index',
                    'return-plan.return-plan-entries.show',
                    'return-plan.return-plan-entries.update',
                    'return-plan.return-plan-entries.edit',
                ],
            ],
            [
                'name' => '确认退仓计划',
                'name_en' => 'Confirm Return Plan',
                'values' => [
                    'return-plan.return-plan-entries.confirm'
                ],
            ],
            [
                'name' => '批量确认退仓计划',
                'name_en' => 'Batch Confirm Return Plans',
                'values' => [
                    'return-plan.return-plan-entries.batch-confirm'
                ],
            ],
            [
                'name' => '删除退仓计划',
                'name_en' => 'Delete Return Plan',
                'values' => [
                    'return-plan.return-plan-entries.destroy'
                ],
            ]
        ]
    ],
    [
        'key' => 'truck-service',
        'name' => '卡车服务',
        'name_en' => 'Truck Service',
        'children' => [
            [
                'name' => '首页',
                'name_en' => 'Home',
                'values' => [
                    'truck.index'
                ],
            ],
            [
                'name' => '获取地址编码',
                'name_en' => 'Get Geocode',
                'values' => [
                    'truck.geocode'
                ],
            ],
            [
                'name' => '获取码头列表',
                'name_en' => 'Get Piers List',
                'values' => [
                    'truck.piers'
                ],
            ]
        ]
    ],
    [
        'key' => 'truck-service-queries',
        'name' => '卡车服务-询价订单',
        'name_en' => 'Truck Service - Quotes',
        'children' => [
            [
                'name' => '列表',
                'name_en' => 'List',
                'values' => [
                    'truck.queries.index',
                    'truck.queries.search '
                ],
            ],
            [
                'name' => '查看',
                'name_en' => 'View',
                'values' => [
                    'truck.queries.show'
                ],
            ],
            [
                'name' => '创建',
                'name_en' => 'Create',
                'values' => [
                    'truck.queries.create',
                    'truck.queries.store',
                    'truck.query-batch-store',
                ],
            ],
            [
                'name' => '编辑',
                'name_en' => 'Edit',
                'values' => [
                    'truck.queries.edit',
                    'truck.queries.update',
                ],
            ],
            [
                'name' => '删除',
                'name_en' => 'Delete',
                'values' => [
                    'truck.queries.destroy',
                ],
            ]
        ]
    ],
    [
        'key' => 'truck-service-deliveries',
        'name' => '卡车服务-送货单',
        'name_en' => 'Truck Service - Deliveries',
        'children' => [
            [
                'name' => '列表',
                'name_en' => 'List',
                'values' => [
                    'truck.deliveries.index',
                ],
            ],
            [
                'name' => '查看',
                'name_en' => 'View',
                'values' => [
                    'truck.deliveries.show'
                ],
            ],
            [
                'name' => '创建',
                'name_en' => 'Create',
                'values' => [
                    'truck.deliveries.create',
                    'truck.deliveries.store',
                ],
            ],
            [
                'name' => '复制',
                'name_en' => 'Duplicate',
                'values' => [
                    'truck.duplicate',
                ],
            ],
            [
                'name' => '编辑',
                'name_en' => 'Edit',
                'values' => [
                    'truck.deliveries.edit',
                    'truck.deliveries.update',
                ],
            ],
            [
                'name' => '发送邮件',
                'name_en' => 'Send Email',
                'values' => [
                    'truck.upload-do-link',
                ],
            ],
            [
                'name' => '删除',
                'name_en' => 'Delete',
                'values' => [
                    'truck.deliveries.destroy',
                ],
            ]
        ]
    ],
    [
        'key' => 'truck-service-inbound-orders',
        'name' => '卡车服务-库内操作单',
        'name_en' => 'Truck Service - Inbound Orders',
        'children' => [
            [
                'name' => '列表',
                'name_en' => 'List',
                'values' => [
                    'truck.inbound-orders.index',
                ],
            ],
            [
                'name' => '查看',
                'name_en' => 'View',
                'values' => [
                    'truck.inbound-orders.show'
                ],
            ],
            [
                'name' => '创建',
                'name_en' => 'Create',
                'values' => [
                    'truck.inbound-orders.create',
                    'truck.inbound-orders.store',
                    'truck.inbound-orders.batch-store',
                ],
            ],
            [
                'name' => '编辑',
                'name_en' => 'Edit',
                'values' => [
                    'truck.inbound-orders.edit',
                    'truck.inbound-orders.update',
                ],
            ],
            [
                'name' => '删除',
                'name_en' => 'Delete',
                'values' => [
                    'truck.inbound-orders.destroy',
                ],
            ]
        ]
    ],
    [
        'key' => 'truck-service-outbound-orders',
        'name' => '卡车服务-操作条目',
        'name_en' => 'Truck Service - Operations',
        'children' => [
            [
                'name' => '列表',
                'name_en' => 'List',
                'values' => [
                    'truck.outbound-orders.index',
                ],
            ],
            [
                'name' => '查看',
                'name_en' => 'View',
                'values' => [
                    'truck.outbound-orders.show'
                ],
            ],
            [
                'name' => '创建',
                'name_en' => 'Create',
                'values' => [
                    'truck.outbound-orders.create',
                    'truck.outbound-orders.store',
                ],
            ],
            [
                'name' => '编辑',
                'name_en' => 'Edit',
                'values' => [
                    'truck.outbound-orders.edit',
                    'truck.outbound-orders.update',
                ],
            ],
            [
                'name' => '删除',
                'name_en' => 'Delete',
                'values' => [
                    'truck.outbound-orders.destroy',
                ],
            ]
        ]
    ],
    [
        'key' => 'commodity-discard',
        'name' => '弃置订单管理',
        'name_en' => 'Discard Order Management',
        'children' => [
            [
                'name' => '创建',
                'name_en' => 'Create',
                'values' => [
                    'home.commodities.index',
                    'home.commodity-discard.store'
                ],
            ],
            [
                'name' => '列表',
                'name_en' => 'List',
                'values' => [
                    'home.commodity-discard.index'
                ],
            ],
            [
                'name' => '修改',
                'name_en' => 'Edit',
                'values' => [
                    'home.commodity-discard.update'
                ],
            ],
            [
                'name' => '确认订单',
                'name_en' => 'Confirm Order',
                'values' => [
                    'home.commodity-discard.confirm'
                ],
            ],
            [
                'name' => '批量确认',
                'name_en' => 'Batch Confirm',
                'values' => [
                    'home.commodity-discard.batch-confirm'
                ],
            ],
            [
                'name' => '作废',
                'name_en' => 'Cancel',
                'values' => [
                    'home.commodity-discard.cancel'
                ],
            ],
            [
                'name' => '批量作废',
                'name_en' => 'Batch Cancel',
                'values' => [
                    'home.commodity-discard.batch-cancel'
                ],
            ]
        ]
    ],
    [
        'key' => 'commodity-merge-preprocess',
        'name' => '产品合并预处理',
        'name_en' => 'Product Merge Preprocessing',
        'children' => [
            [
                'name' => '待处理产品',
                'name_en' => 'Pending Products',
                'values' => [
                    'home.commodities-merge-preprocess.pending-commodities',
                ],
            ],
            [
                'name' => '产品处理计划列表',
                'name_en' => 'Product Plans List',
                'values' => [
                    'home.commodities-merge-preprocess.commodity-plans',
                ],
            ],
            [
                'name' => '创建产品处理计划',
                'name_en' => 'Create Product Plan',
                'values' => [
                    'home.commodities-merge-preprocess.commodity-plans.store',
                ],
            ],
            [
                'name' => '确认产品处理计划',
                'name_en' => 'Confirm Product Plan',
                'values' => [
                    'home.commodities-merge-preprocess.commodity-plans.confirm',
                ],
            ],
            [
                'name' => '作废产品处理计划',
                'name_en' => 'Cancel Product Plan',
                'values' => [
                    'home.commodities-merge-preprocess.commodity-plans.cancel',
                ],
            ]
        ]
    ],
    [
        'key'      => 'tiktok-manager',
        'name'     => 'tiktok 管理',
        'name_en'  => 'TikTok Management',
        'children' => [
            [
                'name'   => '店铺授权',
                'name_en' => 'Shop Authorization',
                'values' => [
                    'tiktok.auth-shop',
                ],
            ],
            [
                'name'   => '获取店铺列表',
                'name_en' => 'Get Shop List',
                'values' => [
                    'tiktok.shop-list',
                ],
            ],
            [
                'name'   => '获取tk店铺商品列表',
                'name_en' => 'Get Product List',
                'values' => [
                    'tiktok.product-list',
                ],
            ],
            [
                'name'   => '绑定货主货物和商品sku',
                'name_en' => 'Bind Product SKU',
                'values' => [
                    'tiktok.bind-product-sku',
                ],
            ],
            [
                'name'   => '获取已绑定的货主货物和商品sku列表',
                'name_en' => 'Get Bound Product List',
                'values' => [
                    'tiktok.bind-list',
                ],
            ],
            [
                'name'   => '获取店铺仓库映射',
                'name_en' => 'Get Warehouse Mapping',
                'values' => [
                    'tiktok.warehouse-map',
                ],
            ],
            [
                'name'   => '绑定仓库映射',
                'name_en' => 'Bind Warehouse',
                'values' => [
                    'tiktok.bind-warehouse',
                ],
            ],
            [
                'name'   => '获取tk仓库列表',
                'name_en' => 'Get Warehouse List',
                'values' => [
                    'tiktok.tk-warehouse-list',
                ],
            ],
        ]
    ],
];
// @codingStandardsIgnoreEnd
