<?php

return [
    [
        'key' => 'accounts',
        'name' => '账号管理',
        'children' => [
            [
                'name' => '认证信息',
                'values' => [
                    'home.certificate.index',
                    'home.certificate.update'
                ],
            ],
            [
                'name' => '修改手机',
                'values' => [
                    'home.account.send-email-code',
                    'home.account.send-email-verify',
                    'home.account.check-email-verify',
                    'home.account.change-mobile'
                ],
            ],
            [
                'name' => '修改邮箱',
                'values' => [
                    'home.account.change-email',
                    'home.account.send-email-verify',
                    'home.account.check-email-verify',
                    'home.account.change-mobile'
                ],
            ],

            [
                'name' => '修改密码',
                'values' => [
                    'home.account.change-password'
                ],
            ],
            [
                'name' => 'Api Tokens',
                'values' => [
                    'home.account.create-token'
                ],
            ],
            [
                'name' => '马帮授权',
                'values' => [
                    'home.mabang.mabang-account',
                    'home.mabang.mabang-authorize',
                    'home.mabang.get-product-info',
                    'home.mabang.send-hwc-product',
                    'home.mabang.translation-order-info',
                ],
            ],
            [
                'name' => '参数设置',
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
        'children' => [
            [
                'name' => '列表',
                'values' => [
                    'home.user-employees.index'
                ],
            ],
            [
                'name' => '新建',
                'values' => [
                    'home.user-employees.store',
                    'home.user-employees.create'
                ]
            ],
            [
                'name' => '修改',
                'values' => [
                    'home.user-employees.show',
                    'home.user-employees.update',
                    'home.user-employees.edit'
                ],
            ],
            [
                'name' => '详情',
                'values' => [
                    'home.user-employees.show'
                ],
            ],
            [
                'name' => '删除',
                'values' => [
                    'home.user-employees.destroy'
                ],
            ]
        ]
    ],
    [
        'key' => 'messages',
        'name' => '站内消息',
        'children' => [
            [
                'name' => '列表',
                'values' => [
                    'home.messages.index'
                ],
            ],
            [
                'name' => '标记已读',
                'values' => [
                    'home.messages.mark-all-as-read',
                    'home.messages.read-all-new',
                    'home.messages.read-all',
                    'home.messages.read-all-batch'
                ]
            ],
            [
                'name' => '详情',
                'values' => [
                    'home.messages.show'
                ],
            ]
        ]
    ],
    [
        'key' => 'warehouses',
        'name' => '仓库管理',
        'children' => [
            [
                'name' => '切换默认仓库',
                'values' => [
                    'home.warehouse-address.set-default'
                ],
            ]
        ]
    ],
    [
        'key' => 'support-tickets',
        'name' => '工单',
        'children' => [
            [
                'name' => '列表',
                'values' => [
                    'home.support-tickets.index'
                ],
            ],
            [
                'name' => '新建',
                'values' => [
                    'home.support-tickets.choose-category',
                    'home.support-tickets.store',
                    'home.support-tickets.create',
                ]
            ],
            [
                'name' => '详情',
                'values' => [
                    'home.support-tickets.show'
                ],
            ],
            [
                'name' => '处理',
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
        'children' => [
            [
                'name' => '金额流水列表',
                'values' => [
                    'home.user-statements.index',
                ],
            ],
            [
                'name' => '金额流水导出',
                'values' => [
                    'home.user-statements.export',
                ],
            ]
        ]
    ],
    [
        'key' => 'user-statements-bill',
        'name' => '已出账单',
        'children' => [
            [
                'name' => '已出账单列表',
                'values' => [
                    'home.user-statements.bill',
                ],
            ],
            [
                'name' => '已出账单导出',
                'values' => [
                    'home.user-statements.bill.export',
                ],
            ]
        ]
    ],
    [
        'key' => 'online-charge',
        'name' => '在线充值',
        'children' => [
            [
                'name' => '充值',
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
        'name' => '小包产品',
        'children' => [
            [
                'name' => '列表',
                'values' => [
                    'home.commodities.index'
                ],
            ],
            [
                'name' => '创建',
                'values' => [
                    'home.commodities.store',
                    'home.commodities.create'
                ],
            ],
            [
                'name' => '批量创建',
                'values' => [
                    'home.commodities.batch-store',
                    'home.commodities.create'
                ],
            ],
            [
                'name' => '查看',
                'values' => [
                    'home.commodities.show'
                ],
            ],
            [
                'name' => '修改',
                'values' => [
                    'home.commodities.update',
                    'home.commodities.edit'
                ],
            ],
            [
                'name' => '启用',
                'values' => [
                    'home.commodities.enable'
                ],
            ],
            [
                'name' => '打印标签',
                'values' => [
                    'home.commodities.print'
                ],
            ],
            [
                'name' => '转为大宗',
                'values' => [
                    'home.commodities.change-type'
                ],
            ]
        ]
    ],
    [
        'key' => 'warehouse-commodities',
        'name' => '库存列表',
        'children' => [
            [
                'name' => '列表',
                'values' => [
                    'home.warehouse-commodities.index'
                ],
            ],
            [
                'name' => '查看批次',
                'values' => [
                    'home.warehouse-commodities.batch'
                ],
            ]
        ]
    ],
    [
        'key' => 'inventory-logs',
        'name' => '出入库记录',
        'children' => [
            [
                'name' => '列表',
                'values' => [
                    'home.inventory-logs.index'
                ],
            ]
        ]
    ],
    [
        'key' => 'warehouse-entries',
        'name' => '小包头程单(我的入库单)',
        'children' => [
            [
                'name' => '列表',
                'values' => [
                    'home.warehouse-entries.index'
                ],
            ],
            [
                'name' => '新建入库单',
                'values' => [
                    'home.commodities.index',
                    'home.warehouse-entries.store',
                    'home.warehouse-entries.create'
                ],
            ],
            [
                'name' => '批量导入',
                'values' => [
                    'home.warehouse-entries.batch-store',
                    'home.warehouse-entries.create'
                ],
            ],
            [
                'name' => '查看',
                'values' => [
                    'home.warehouse-entries.detail',
                    'home.warehouse-entries.show'
                ],
            ],
            [
                'name' => '编辑',
                'values' => [
                    'home.commodities.index',
                    'home.warehouse-entries.update',
                    'home.warehouse-entries.edit'
                ],
            ],
            [
                'name' => '运输前编辑',
                'values' => [
                    'home.commodities.index',
                    'home.warehouse-entries.update-before-shipping',
                    'home.warehouse-entries.edit'
                ],
            ],
            [
                'name' => '修改状态',
                'values' => [
                    'home.warehouse-entries.change-state'
                ],
            ],
            [
                'name' => '打印',
                'values' => [
                    'home.warehouse-entries.print'
                ],
            ],
            [
                'name' => '删除',
                'values' => [
                    'home.warehouse-entries.destroy'
                ],
            ],
            [
                'name' => '批量删除',
                'values' => [
                    'home.warehouse-entries.spread-batch-delete'
                ],
            ]
        ]
    ],
    [
        'key' => 'direct-orders',
        'name' => '虚拟仓管理',
        'children' => [
            [
                'name' => '新建虚拟仓出库单',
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
        'name' => '小包出库单',
        'children' => [
            [
                'name' => '新建出库订单',
                'values' => [
                    'home.outbound-orders.create',
                    'home.shipping-channels.all',
                    'home.shipping-channels.index',
                    'home.commodities.index',
                    'home.outbound-orders.store'
                ],
            ],
            [
                'name' => '批量新建出库订单（导入）',
                'values' => [
                    'home.outbound-orders.create',
                    'home.shipping-channels.all',
                    'home.shipping-channels.index',
                    'home.outbound-orders.batch-store'
                ],
            ],
            [
                'name' => '出库订单列表',
                'values' => [
                    'home.shipping-channels.all',
                    'home.outbound-orders.index',
                    'home.outbound-orders.stock-out-index'
                ],
            ],
            [
                'name' => '查看',
                'values' => [
                    'home.outbound-orders.show'
                ],
            ],
            [
                'name' => '修改',
                'values' => [
                    'home.outbound-orders.show',
                    'home.outbound-orders.edit',
                    'home.outbound-orders.update',
                    'home.shipping-channels.all',
                    'home.shipping-channels.index',
                    'home.commodities.index'
                ],
            ],
            [
                'name' => '确认订单',
                'values' => [
                    'home.outbound-orders.confirm',
                    'home.outbound-orders.batch-confirm',
                    'home.outbound-orders.spread-batch-confirm'
                ],
            ],
            [
                'name' => '取消确认订单',
                'values' => [
                    'home.outbound-orders.cancel-confirm',
                    'home.outbound-orders.batch-confirm'
                ],
            ],
            [
                'name' => '一键重发',
                'values' => [
                    'home.outbound-orders.duplicate'
                ],
            ],
            [
                'name' => '删除',
                'values' => [
                    'home.outbound-orders.destroy',
                    'home.outbound-orders.batch-delete',
                    'home.outbound-orders.spread-batch-delete'
                ],
            ],
        ]
    ],
    [
        'key' => 'return-orders',
        'name' => '退件订单',
        'children' => [
            [
                'name' => '新建退件订单',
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
                'values' => [
                    'home.return-orders.create',
                    'home.shipping-channels.all',
                    'home.shipping-channels.index',
                    'home.return-orders.batch-store'
                ],
            ],
            [
                'name' => '退件订单列表',
                'values' => [
                    'home.return-orders.index',
                ],
            ],
            [
                'name' => '查看',
                'values' => [
                    'home.return-orders.show'
                ],
            ],
            [
                'name' => '修改',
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
                'values' => [
                    'home.return-orders.confirm'
                ],
            ],
            [
                'name' => '补充物流信息',
                'values' => [
                    'home.shipping-orders.update-order-manually',
                    'home.shipping-orders.edit-order-manually'
                ],
            ],
            [
                'name' => '删除',
                'values' => [
                    'home.return-orders.destroy'
                ],
            ],
        ]
    ],
    [
        'key' => 'shipping-charge-calculator',
        'name' => '运费计算器',
        'children' => [
            [
                'name' => '运费计算',
                'values' => [
                    'user.shipping-charge-calculator.index',
                    'user.shipping-charge-calculator.store'
                ],
            ]
        ]
    ],
    [
        'key' => 'bulk-index',
        'name' => '大宗首页',
        'children' => [
            [
                'name' => '首页',
                'values' => [
                    'bulk.index'
                ],
            ]
        ]
    ],
    [
        'key' => 'bulk-commodities',
        'name' => '大宗商品',
        'children' => [
            [
                'name' => '列表',
                'values' => [
                    'bulk.commodities.index'
                ],
            ],
            [
                'name' => '创建',
                'values' => [
                    'bulk.commodities.store',
                    'bulk.commodities.create'
                ],
            ],
            [
                'name' => '批量创建',
                'values' => [
                    'bulk.commodities.batch-store',
                    'bulk.commodities.create'
                ],
            ],
            [
                'name' => '查看',
                'values' => [
                    'bulk.commodities.show'
                ],
            ],
            [
                'name' => '修改',
                'values' => [
                    'bulk.commodities.show',
                    'bulk.commodities.update',
                    'bulk.commodities.edit'
                ],
            ],
            [
                'name' => '启用',
                'values' => [
                    'home.commodities.enable'
                ],
            ],
            [
                'name' => '打印标签',
                'values' => [
                    'bulk.commodities.print'
                ],
            ],
            [
                'name' => '转为一般货物',
                'values' => [
                    'bulk.commodities.change-type'
                ],
            ],
            [
                'name' => '弃置',
                'values' => [
                    'bulk.commodities.discard'
                ],
            ],
            [
                'name' => '禁用',
                'values' => [
                    'bulk.commodities.destroy'
                ],
            ],
            [
                'name' => '启用',
                'values' => [
                    'bulk.commodities.enable'
                ],
            ],
            [
                'name' => '添加条码',
                'values' => [
                    'bulk.commodities.add-barcodes'
                ],
            ],
            [
                'name' => '出入库记录',
                'values' => [
                    'bulk.commodities.storage-records'
                ],
            ],
            [
                'name' => '待转为小包产品任务',
                'values' => [
                    'home.storage-task.list'
                ],
            ]
        ]
    ],
    [
        'key' => 'bulk-warehouse-entries',
        'name' => '大宗头程(我的入库单)',
        'children' => [
            [
                'name' => '列表',
                'values' => [
                    'bulk.warehouse-entries.index'
                ],
            ],
            [
                'name' => '新建入库单',
                'values' => [
                    'bulk.warehouse-entries.store',
                    'bulk.warehouse-entries.create',
                    'bulk.commodities.index'
                ],
            ],
            [
                'name' => '批量导入',
                'values' => [
                    'bulk.warehouse-entries.create',
                    'bulk.warehouse-entries.batch-store',
                    'bulk.commodities.index'
                ],
            ],
            [
                'name' => '查看',
                'values' => [
                    'bulk.warehouse-entries.show',
                    'bulk.warehouse-entries.count.detail',
                    'bulk.warehouse-entries.request.count',
                ],
            ],
            [
                'name' => '编辑',
                'values' => [
                    'bulk.commodities.index',
                    'bulk.warehouse-entries.update',
                    'bulk.warehouse-entries.edit'
                ],
            ],
            [
                'name' => '运输前编辑',
                'values' => [
                    'bulk.commodities.index',
                    'bulk.home.warehouse-entries.update-before-shipping',
                    'bulk.warehouse-entries.edit'
                ],
            ],
            [
                'name' => '修改状态',
                'values' => [
                    'bulk.warehouse-entries.change-state'
                ],
            ],
            [
                'name' => '打印',
                'values' => [
                    'bulk.warehouse-entries.print'
                ],
            ],
            [
                'name' => '删除',
                'values' => [
                    'bulk.warehouse-entries.destroy',
                    'bulk.warehouse-entries.spread-batch-delete'
                ],
            ]
        ]
    ],
    [
        'key' => 'bulk-warehouse-commodities',
        'name' => '大宗库存管理',
        'children' => [
            [
                'name' => '列表',
                'values' => [
                    'bulk.warehouse-commodities'
                ],
            ]
        ]
    ],
    [
        'key' => 'bulk-outbound-orders',
        'name' => '大宗出库单',
        'children' => [
            [
                'name' => '新建出库订单',
                'values' => [
                    'bulk.outbound-orders.store',
                    'bulk.outbound-orders.batch-store',
                    'bulk.outbound-orders.create',
                    'bulk.commodities.index',
                    'bulk.amazon-warehouses'
                ],
            ],
            [
                'name' => '出库订单列表',
                'values' => [
                    'bulk.outbound-orders.index'
                ],
            ],
            [
                'name' => '订单未上传Label列表',
                'values' => [
                    'bulk.outbound-orders.lack-label-orders'
                ],
            ],
            [
                'name' => '批量上传匹配Label',
                'values' => [
                    'bulk.outbound-order-delivery-boxes.batch-labels'
                ],
            ],
            [
                'name' => '查看',
                'values' => [
                    'bulk.outbound-orders.show',
                    'bulk.outbound-orders.get-box-page-data'
                ],
            ],
            [
                'name' => '修改',
                'values' => [
                    'bulk.commodities.index',
                    'bulk.amazon-warehouses',
                    'bulk.outbound-orders.show',
                    'bulk.outbound-orders.update',
                    'bulk.outbound-orders.destroy',
                    'bulk.outbound-orders.edit',
                    'bulk.outbound-orders.get-box-page-data',
                ],
            ],
            [
                'name' => '添加\修改备注',
                'values' => [
                    'bulk.outbound-orders.remark-save',
                    'bulk.outbound-orders.remark-edit'
                ],
            ],
            [
                'name' => '修改状态（确认订单）',
                'values' => [
                    'bulk.outbound-orders.change-state',
                    'bulk.outbound-orders.spread-batch-confirm'
                ],
            ],
            [
                'name' => '作废',
                'values' => [
                    'bulk.outbound-orders.destroy',
                    'bulk.outbound-orders.spread-batch-delete'
                ],
            ],
            [
                'name' => '上传/获取箱唛',
                'values' => [
                    'bulk.outbound-orders.upload-packing-slip',
                    'bulk.outbound-orders.get-packing-slip'
                ],
            ],
            [
                'name' => '导出分箱结果',
                'values' => [
                    'bulk.outbound-orders.export-sub-boxes'
                ],
            ],
            [
                'name' => '修改地址',
                'values' => [
                    'bulk.outbound-order-delivery.address-edit',
                    'bulk.outbound-order-delivery.address-save'
                ],
            ],
            [
                'name' => '创建分箱',
                'values' => [
                    'bulk.outbound-order-delivery-boxes.store',
                    'bulk.outbound-order-delivery-boxes.create'
                ],
            ],
            [
                'name' => '分箱列表',
                'values' => [
                    'bulk.outbound-order-delivery-boxes.index'
                ],
            ],
            [
                'name' => '分箱详情',
                'values' => [
                    'bulk.outbound-order-delivery-boxes.show'
                ],
            ],
            [
                'name' => '修改分箱',
                'values' => [
                    'bulk.outbound-order-delivery-boxes.update',
                    'bulk.outbound-order-delivery-boxes.edit'
                ],
            ],
            [
                'name' => '删除分箱',
                'values' => [
                    'bulk.outbound-order-delivery-boxes.destroy',
                ],
            ],
            [
                'name' => 'Tracking',
                'values' => [
                    'bulk.outbound-order-deliveries.index',
                    'bulk.outbound-order-deliveries.store',
                    'bulk.outbound-order-deliveries.create',
                    'bulk.outbound-order-deliveries.show',
                    'bulk.outbound-order-deliveries.update',
                    'bulk.outbound-order-deliveries.destroy',
                    'bulk.outbound-order-deliveries.edit'
                ],
            ],
            [
                'name' => 'Tracking上传箱唛',
                'values' => [
                    'bulk.outbound-order-deliveries.update-slip'
                ],
            ],
            [
                'name' => 'Tracking批量上传/修改',
                'values' => [
                    'bulk.outbound-order-deliveries.batch-edit-tracking',
                    'bulk.outbound-order-deliveries.batch-upload-tracking',
                ],
            ],
        ]
    ],
    [
        'key' => 'bulk-commodity-discard',
        'name' => '大宗弃置订单管理',
        'children' => [
            [
                'name' => '创建',
                'values' => [
                    'bulk.commodities.index',
                    'bulk.commodity-discard.create'
                ],
            ],
            [
                'name' => '列表',
                'values' => [
                    'bulk.commodity-discard.index'
                ],
            ],
            [
                'name' => '修改',
                'values' => [
                    'bulk.commodity-discard.update'
                ],
            ],
            [
                'name' => '确认订单',
                'values' => [
                    'bulk.commodity-discard.confirm'
                ],
            ],
            [
                'name' => '批量确认',
                'values' => [
                    'bulk.commodity-discard.batch-confirm'
                ],
            ],
            [
                'name' => '批量作废',
                'values' => [
                    'bulk.commodity-discard.batch-cancel'
                ],
            ]
        ]
    ],
    [
        'key' => 'reutrn-plan-commodities',
        'name' => '退仓计划-退仓商品',
        'children' => [
            [
                'name' => '创建',
                'values' => [
                    'return-plan.commodities.store',
                    'return-plan.commodities.batch-store',
                    'return-plan.commodities.create'
                ],
            ],
            [
                'name' => '列表',
                'values' => [
                    'return-plan.commodities.index'
                ],
            ],
            [
                'name' => '查看',
                'values' => [
                    'return-plan.commodities.show'
                ],
            ],
            [
                'name' => '修改',
                'values' => [
                    'return-plan.commodities.show',
                    'return-plan.commodities.update',
                    'return-plan.commodities.edit'
                ],
            ],
            [
                'name' => '打印标签',
                'values' => [
                    'return-plan.commodities.print'
                ],
            ],
            [
                'name' => '弃置',
                'values' => [
                    'return-plan.commodities.discard'
                ],
            ],
            [
                'name' => '转为一般货物',
                'values' => [
                    'return-plan.commodities.change-type'
                ],
            ],
            [
                'name' => '禁用',
                'values' => [
                    'return-plan.commodities.destroy'
                ],
            ]
        ]
    ],
    [
        'key' => 'reutrn-plan-errors',
        'name' => '退仓计划-异常货物处理',
        'children' => [
            [
                'name' => '创建',
                'values' => [
                    'return-plan.errors.store',
                    'return-plan.errors.create'
                ],
            ],
            [
                'name' => '列表',
                'values' => [
                    'return-plan.errors.index'
                ],
            ],
            [
                'name' => '查看',
                'values' => [
                    'return-plan.errors.show'
                ],
            ],
            [
                'name' => '修改',
                'values' => [
                    'return-plan.errors.show',
                    'return-plan.errors.update',
                    'return-plan.errors.edit',
                ],
            ],
            [
                'name' => '删除',
                'values' => [
                    'return-plan.errors.destroy',
                ],
            ]
        ]
    ],
    [
        'key' => 'reutrn-plan',
        'name' => '退仓计划-基本信息',
        'children' => [
            [
                'name' => '基本信息（统计）',
                'values' => [
                    'return-plan.index'
                ],
            ],
            [
                'name' => '新建退仓计划',
                'values' => [
                    'bulk.commodities.index',
                    'return-plan.return-plan-entries.store',
                    'return-plan.return-plan-entries.batch-store',
                    'return-plan.return-plan-entries.create'
                ],
            ],
            [
                'name' => '退仓计划列表',
                'values' => [
                    'return-plan.return-plan-entries.index'
                ],
            ],
            [
                'name' => '查看退仓计划',
                'values' => [
                    'return-plan.return-plan-entries.show'
                ],
            ],
            [
                'name' => '修改退仓计划',
                'values' => [
                    'bulk.commodities.index',
                    'return-plan.return-plan-entries.show',
                    'return-plan.return-plan-entries.update',
                    'return-plan.return-plan-entries.edit',
                ],
            ],
            [
                'name' => '确认退仓计划',
                'values' => [
                    'return-plan.return-plan-entries.confirm'
                ],
            ],
            [
                'name' => '批量确认退仓计划',
                'values' => [
                    'return-plan.return-plan-entries.batch-confirm'
                ],
            ],
            [
                'name' => '删除退仓计划',
                'values' => [
                    'return-plan.return-plan-entries.destroy'
                ],
            ]
        ]
    ],
    [
        'key' => 'truck-service',
        'name' => '卡车服务',
        'children' => [
            [
                'name' => '首页',
                'values' => [
                    'truck.index'
                ],
            ],
            [
                'name' => '获取地址编码',
                'values' => [
                    'truck.geocode'
                ],
            ],
            [
                'name' => '获取码头列表',
                'values' => [
                    'truck.piers'
                ],
            ]
        ]
    ],
    [
        'key' => 'truck-service-queries',
        'name' => '卡车服务-询价订单',
        'children' => [
            [
                'name' => '列表',
                'values' => [
                    'truck.queries.index',
                    'truck.queries.search '
                ],
            ],
            [
                'name' => '查看',
                'values' => [
                    'truck.queries.show'
                ],
            ],
            [
                'name' => '创建',
                'values' => [
                    'truck.queries.create',
                    'truck.queries.store',
                    'truck.query-batch-store',
                ],
            ],
            [
                'name' => '编辑',
                'values' => [
                    'truck.queries.edit',
                    'truck.queries.update',
                ],
            ],
            [
                'name' => '删除',
                'values' => [
                    'truck.queries.destroy',
                ],
            ]
        ]
    ],
    [
        'key' => 'truck-service-deliveries',
        'name' => '卡车服务-送货单',
        'children' => [
            [
                'name' => '列表',
                'values' => [
                    'truck.deliveries.index',
                ],
            ],
            [
                'name' => '查看',
                'values' => [
                    'truck.deliveries.show'
                ],
            ],
            [
                'name' => '创建',
                'values' => [
                    'truck.deliveries.create',
                    'truck.deliveries.store',
                ],
            ],
            [
                'name' => '复制',
                'values' => [
                    'truck.duplicate',
                ],
            ],
            [
                'name' => '编辑',
                'values' => [
                    'truck.deliveries.edit',
                    'truck.deliveries.update',
                ],
            ],
            [
                'name' => '发送邮件',
                'values' => [
                    'truck.upload-do-link',
                ],
            ],
            [
                'name' => '删除',
                'values' => [
                    'truck.deliveries.destroy',
                ],
            ]
        ]
    ],
    [
        'key' => 'truck-service-inbound-orders',
        'name' => '卡车服务-库内操作单',
        'children' => [
            [
                'name' => '列表',
                'values' => [
                    'truck.inbound-orders.index',
                ],
            ],
            [
                'name' => '查看',
                'values' => [
                    'truck.inbound-orders.show'
                ],
            ],
            [
                'name' => '创建',
                'values' => [
                    'truck.inbound-orders.create',
                    'truck.inbound-orders.store',
                    'truck.inbound-orders.batch-store',
                ],
            ],
            [
                'name' => '编辑',
                'values' => [
                    'truck.inbound-orders.edit',
                    'truck.inbound-orders.update',
                ],
            ],
            [
                'name' => '删除',
                'values' => [
                    'truck.inbound-orders.destroy',
                ],
            ]
        ]
    ],
    [
        'key' => 'truck-service-outbound-orders',
        'name' => '卡车服务-操作条目',
        'children' => [
            [
                'name' => '列表',
                'values' => [
                    'truck.outbound-orders.index',
                ],
            ],
            [
                'name' => '查看',
                'values' => [
                    'truck.outbound-orders.show'
                ],
            ],
            [
                'name' => '创建',
                'values' => [
                    'truck.outbound-orders.create',
                    'truck.outbound-orders.store',
                ],
            ],
            [
                'name' => '编辑',
                'values' => [
                    'truck.outbound-orders.edit',
                    'truck.outbound-orders.update',
                ],
            ],
            [
                'name' => '删除',
                'values' => [
                    'truck.outbound-orders.destroy',
                ],
            ]
        ]
    ],
    [
        'key' => 'commodity-discard',
        'name' => '一件代发弃置订单管理',
        'children' => [
            [
                'name' => '创建',
                'values' => [
                    'home.commodities.index',
                    'home.commodity-discard.create'
                ],
            ],
            [
                'name' => '列表',
                'values' => [
                    'home.commodity-discard.index'
                ],
            ],
            [
                'name' => '修改',
                'values' => [
                    'home.commodity-discard.update'
                ],
            ],
            [
                'name' => '确认订单',
                'values' => [
                    'home.commodity-discard.confirm'
                ],
            ],
            [
                'name' => '批量确认',
                'values' => [
                    'home.commodity-discard.batch-confirm'
                ],
            ],
            [
                'name' => '作废',
                'values' => [
                    'home.commodity-discard.cancel'
                ],
            ],
            [
                'name' => '批量作废',
                'values' => [
                    'home.commodity-discard.batch-cancel'
                ],
            ]
        ]
    ],
    [
        'key' => 'commodity-merge-preprocess',
        'name' => '产品合并预处理',
        'children' => [
            [
                'name' => '待处理产品',
                'values' => [
                    'home.commodities-merge-preprocess.pending-commodities',
                ],
            ],
            [
                'name' => '产品处理计划列表',
                'values' => [
                    'home.commodities-merge-preprocess.commodity-plans',
                ],
            ],
            [
                'name' => '创建产品处理计划',
                'values' => [
                    'home.commodities-merge-preprocess.commodity-plans.store',
                ],
            ],
            [
                'name' => '确认产品处理计划',
                'values' => [
                    'home.commodities-merge-preprocess.commodity-plans.confirm',
                ],
            ],
            [
                'name' => '作废产品处理计划',
                'values' => [
                    'home.commodities-merge-preprocess.commodity-plans.cancel',
                ],
            ]
        ]
    ],
];
