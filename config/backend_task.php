<?php

use App\Services\AsyncTask\ExcelReader\BulkOutboundOrderBillToThirdExcelReader;
use App\Services\AsyncTask\ExcelReader\BulkOutboundOrderCustomerLabelExcelReader;
use App\Services\AsyncTask\ExcelReader\BulkOutboundOrderTransferExcelReader;
use App\Services\AsyncTask\ExcelReader\BulkOutboundOrderVcExcelReader;
use App\Services\AsyncTask\ExcelReader\CommoditiesExcelReader;
use App\Services\AsyncTask\ExcelReader\OutboundOrdersExcelReader;
use App\Services\AsyncTask\ExcelReader\ReturnOrderExcelReader;
use App\Services\AsyncTask\ExcelReader\ReturnPlanEntryExcelReader;
use App\Services\AsyncTask\ExcelReader\WarehouseEntryExcelReader;
use App\Services\AsyncTask\ExcelWriter\AdminCommoditiesExcelWriter;
use App\Services\AsyncTask\ExcelWriter\AdminReturnPlanEntriesExcelWriter;
use App\Services\AsyncTask\ExcelWriter\BulkCommodityStorageRecordsExcelWriter;
use App\Services\AsyncTask\ExcelWriter\BulkOutboundOrderBoxExcelWriter;
use App\Services\AsyncTask\ExcelWriter\BulkOutboundOrdersExcelWriter;
use App\Services\AsyncTask\ExcelWriter\BulkOutboundOrdersHomeExcelWriter;
use App\Services\AsyncTask\ExcelWriter\BulkWarehouseCommoditiesExcelWriter;
use App\Services\AsyncTask\ExcelWriter\BulkWarehouseCommodityHomeExcelWriter;
use App\Services\AsyncTask\ExcelWriter\ClientUserStatementsExcelWriter;
use App\Services\AsyncTask\ExcelWriter\ClientWarehouseEntryExcelWriter;
use App\Services\AsyncTask\ExcelWriter\CommoditiesExcelWriter;
use App\Services\AsyncTask\ExcelWriter\HostUserStatementsExcelWriter;
use App\Services\AsyncTask\ExcelWriter\InventoryLogExcelWriter;
use App\Services\AsyncTask\ExcelWriter\OutboundOrdersExcelWriter;
use App\Services\AsyncTask\ExcelWriter\OutboundOrdersHomeExcelWriter;
use App\Services\AsyncTask\ExcelWriter\ReturnOrderExcelWriter;
use App\Services\AsyncTask\ExcelWriter\ReturnOrderHomeExcelWriter;
use App\Services\AsyncTask\ExcelWriter\UserReturnPlanEntryExcelWriter;
use App\Services\AsyncTask\ExcelWriter\WarehouseCommoditiesExcelWriter;
use App\Services\AsyncTask\ExcelWriter\WarehouseCommoditiesHomeExcelWriter;
use App\Services\AsyncTask\ExcelWriter\WarehouseEntryExcelWriter;
use App\Services\AsyncTask\ExcelWriter\WarehouseEntryShowExcelWriter;
use App\Services\BackendTask\BTaskAdminBulkPutCommodityBatchCharge;
use App\Services\BackendTask\BTaskAdminBulkTransportStorageHistoryCharge;
use App\Services\BackendTask\BTaskAdminCommodityStorageCharge;
use App\Services\BackendTask\BTaskAdminReturnBulkStorageHistoryCharge;
use App\Services\BackendTask\BTaskOutboundOrdersConfirm;
use App\Services\BackendTask\BTaskOutboundOrdersDelete;
use App\Services\BackendTask\BTaskAdminOutboundOrdersDelete;
use App\Services\BackendTask\BTaskBulkOutboundOrdersDelete;
use App\Services\BackendTask\BTaskBulkOutboundOrdersConfirm;
use App\Services\BackendTask\BTaskAdminBulkOutboundOrdersDelete;
use App\Services\BackendTask\BTaskWarehouseEntriesDelete;
use App\Services\BackendTask\BTaskAdminWarehouseEntriesDelete;
use App\Services\BackendTask\BTaskAdminBulkWarehouseEntriesDelete;
use App\Services\BackendTask\BTaskBulkWarehouseEntriesDelete;
use App\Services\BackendTask\BTaskCreateManifests;
//文件服务新增
use App\Services\BackendTask\BTaskAdminBatchOutboundOrderPrintLabels;
use App\Services\BackendTask\BTaskAdminBulkOutboundOrderGetLabels;
use App\Services\BackendTask\BTaskAdminBulkOutboundOrderPrintLabels;
use App\Services\BackendTask\BTaskAdminBatchOutboundOrderBulkPrintLabels;
use App\Services\BackendTask\BTaskAdminBulkBatchOutboundOrderPrintLabels;
// 大宗弃置
// 废弃
// use App\Services\BackendTask\BTaskBulkCommodityDiscardCancel;
// use App\Services\BackendTask\BTaskBulkCommodityDiscardConfirm;
// use App\Services\BackendTask\BTaskAdminBulkCommodityDiscardFinish;
// use App\Services\BackendTask\BTaskAdminBulkCommodityDiscardCancel;
// 一件代发弃置
use App\Services\BackendTask\BTaskAdminCommodityDiscardCancel;
use App\Services\BackendTask\BTaskAdminCommodityDiscardFinish;
use App\Services\BackendTask\BTaskCommodityDiscardCancel;
use App\Services\BackendTask\BTaskCommodityDiscardConfirm;
// 机器人服务
use App\Services\BackendTask\BTaskRobotOrderJobCancel;
use App\Services\BackendTask\BTaskRobotOrderJobHeldRelease;
use App\Services\BackendTask\BTaskRobotOrderJobHold;
use App\Services\BackendTask\BTaskRobotOrderJobNew;
use App\Services\BackendTask\BTaskRobotOrderJobUpdate;
use App\Services\BackendTask\BTaskRobotTransferPutawayJobCancel;
use App\Services\BackendTask\BTaskRobotTransferPutawayJobConfirm;
use App\Services\BackendTask\BTaskRobotWarehouseEntryPutawayJobCancel;
use App\Services\BackendTask\BTaskRobotWarehouseEntryPutawayJobConfirm;
// 异步导入服务
use App\Services\ExcelReader\BulkOutboundOrderBillToThirdReader;
use App\Services\ExcelReader\BulkOutboundOrderCustomerLabelReader;
use App\Services\ExcelReader\BulkOutboundOrderTransferReader;
use App\Services\ExcelReader\BulkOutboundOrderVcReader;
use App\Services\ExcelReader\CommodityReader;
use App\Services\ExcelReader\OutboundOrderReader;
use App\Services\ExcelReader\ReturnOrderReader;
use App\Services\ExcelReader\ReturnPlanEntryReader;
use App\Services\ExcelReader\WarehouseEntryReader;

return [
    'types' => [
        BTaskOutboundOrdersConfirm::TYPE => [
            'class' => BTaskOutboundOrdersConfirm::class,
            'name' => '跨页批量确认订单',
        ],
        BTaskOutboundOrdersDelete::TYPE => [
            'class' => BTaskOutboundOrdersDelete::class,
            'name' => '跨页批量作废订单',
        ],

        BTaskAdminOutboundOrdersDelete::TYPE => [
            'class' => BTaskAdminOutboundOrdersDelete::class,
            'name' => '跨页批量作废订单',
        ],

        BTaskWarehouseEntriesDelete::TYPE => [
            'class' => BTaskWarehouseEntriesDelete::class,
            'name' => '跨页批量作废入库单',
        ],

        BTaskAdminWarehouseEntriesDelete::TYPE => [
            'class' => BTaskAdminWarehouseEntriesDelete::class,
            'name' => '跨页批量作废入库单',
        ],

        BTaskBulkOutboundOrdersConfirm::TYPE => [
            'class' => BTaskBulkOutboundOrdersConfirm::class,
            'name' => '跨页批量确认大宗订单',
        ],
        BTaskBulkOutboundOrdersDelete::TYPE => [
            'class' => BTaskBulkOutboundOrdersDelete::class,
            'name' => '跨页批量作废大宗订单',
        ],

        BTaskAdminBulkOutboundOrdersDelete::TYPE => [
            'class' => BTaskAdminBulkOutboundOrdersDelete::class,
            'name' => '跨页批量作废大宗订单',
        ],

        BTaskBulkWarehouseEntriesDelete::TYPE => [
            'class' => BTaskBulkWarehouseEntriesDelete::class,
            'name' => '跨页批量作废大宗入库单',
        ],
        BTaskAdminBulkWarehouseEntriesDelete::TYPE => [
            'class' => BTaskAdminBulkWarehouseEntriesDelete::class,
            'name' => '跨页批量作废大宗入库单',
        ],
        BTaskAdminCommodityStorageCharge::TYPE => [
            'class' => BTaskAdminCommodityStorageCharge::class,
            'name' => '扣费计划-小包',
        ],
        BTaskAdminReturnBulkStorageHistoryCharge::TYPE => [
            'class' => BTaskAdminReturnBulkStorageHistoryCharge::class,
            'name' => '扣费计划-退仓',
        ],
        BTaskAdminBulkTransportStorageHistoryCharge::TYPE => [
            'class' => BTaskAdminBulkTransportStorageHistoryCharge::class,
            'name' => '扣费计划-大宗转运',
        ],
        BTaskAdminBulkPutCommodityBatchCharge::TYPE => [
            'class' => BTaskAdminBulkPutCommodityBatchCharge::class,
            'name' => '扣费计划-大宗',
        ],
        BTaskCreateManifests::TYPE => [
            'class' => BTaskCreateManifests::class,
            'name'  => '生成当前 Manifests',
        ],
        BTaskAdminBatchOutboundOrderPrintLabels::TYPE => [
            'class' => BTaskAdminBatchOutboundOrderPrintLabels::class,
            'name'  => '小包出库批量打印标签',
        ],
        BTaskAdminBulkOutboundOrderPrintLabels::TYPE => [
            'class' => BTaskAdminBulkOutboundOrderPrintLabels::class,
            'name'  => '大宗出库批量打印标签',
        ],
        BTaskAdminBulkOutboundOrderGetLabels::TYPE => [
            'class' => BTaskAdminBulkOutboundOrderGetLabels::class,
            'name'  => '大宗出库打印运单',
        ],
        BTaskAdminBatchOutboundOrderBulkPrintLabels::TYPE => [
            'class' => BTaskAdminBatchOutboundOrderBulkPrintLabels::class,
            'name'  => '三方订单拣货出库创建批次',
        ],
        BTaskAdminBulkBatchOutboundOrderPrintLabels::TYPE => [
            'class' => BTaskAdminBulkBatchOutboundOrderPrintLabels::class,
            'name'  => '大宗拣货出库多批次批量打印',
        ],
        // 废弃
        // BTaskAdminBulkCommodityDiscardFinish::TYPE => [
        //     'class' => BTaskAdminBulkCommodityDiscardFinish::class,
        //     'name'  => '大宗弃置订单批量完成',
        // ],
        // BTaskAdminBulkCommodityDiscardCancel::TYPE => [
        //     'class' => BTaskAdminBulkCommodityDiscardCancel::class,
        //     'name'  => '大宗弃置订单批量作废',
        // ],
        // BTaskBulkCommodityDiscardConfirm::TYPE => [
        //     'class' => BTaskBulkCommodityDiscardConfirm::class,
        //     'name'  => '大宗弃置订单批量确认',
        // ],
        // BTaskBulkCommodityDiscardCancel::TYPE => [
        //     'class' => BTaskBulkCommodityDiscardCancel::class,
        //     'name'  => '大宗弃置订单批量作废',
        // ],
        BTaskRobotWarehouseEntryPutawayJobConfirm::TYPE => [
            'class' => BTaskRobotWarehouseEntryPutawayJobConfirm::class,
            'name'  => '机器人头程上架作业确认',
        ],
        BTaskRobotWarehouseEntryPutawayJobCancel::TYPE => [
            'class' => BTaskRobotWarehouseEntryPutawayJobCancel::class,
            'name'  => '机器人头程上架作业取消',
        ],
        BTaskRobotTransferPutawayJobConfirm::TYPE => [
            'class' => BTaskRobotTransferPutawayJobConfirm::class,
            'name'  => '机器人补货上架作业确认',
        ],
        BTaskRobotTransferPutawayJobCancel::TYPE => [
            'class' => BTaskRobotTransferPutawayJobCancel::class,
            'name'  => '机器人补货上架作业取消',
        ],
        BTaskRobotOrderJobNew::TYPE => [
            'class' => BTaskRobotOrderJobNew::class,
            'name'  => '机器人拣货创建作业',
        ],
        BTaskRobotOrderJobHold::TYPE => [
            'class' => BTaskRobotOrderJobHold::class,
            'name'  => '暂停机器人拣货作业',
        ],
        BTaskRobotOrderJobHeldRelease::TYPE => [
            'class' => BTaskRobotOrderJobHeldRelease::class,
            'name'  => '释放已暂停机器人拣货作业',
        ],
        BTaskRobotOrderJobCancel::TYPE => [
            'class' => BTaskRobotOrderJobCancel::class,
            'name'  => '取消机器人拣货作业',
        ],
        BTaskRobotOrderJobUpdate::TYPE => [
            'class' => BTaskRobotOrderJobUpdate::class,
            'name'  => '更新机器人拣货作业',
        ],
        // 一件代发弃置任务
        BTaskCommodityDiscardCancel::TYPE => [
            'class' => BTaskCommodityDiscardCancel::class,
            'name'  => 'client 批量作废一件代发弃置单',
        ],
        BTaskCommodityDiscardConfirm::TYPE => [
            'class' => BTaskCommodityDiscardConfirm::class,
            'name'  => 'client 批量确认一件代发弃置单',
        ],
        BTaskAdminCommodityDiscardCancel::TYPE => [
            'class' => BTaskAdminCommodityDiscardCancel::class,
            'name'  => 'host 批量作废一件代发弃置单',
        ],
        BTaskAdminCommodityDiscardFinish::TYPE => [
            'class' => BTaskAdminCommodityDiscardFinish::class,
            'name'  => 'host 批量完成一件代发弃置单',
        ],
        ReturnOrderExcelWriter::TYPE => [
            'class' => ReturnOrderExcelWriter::class,
            'name'  => ReturnOrderExcelWriter::$name,
        ],
        OutboundOrdersExcelWriter::TYPE => [
            'class' => OutboundOrdersExcelWriter::class,
            'name'  => OutboundOrdersExcelWriter::$name,
        ],
        WarehouseCommoditiesExcelWriter::TYPE => [
            'class' => WarehouseCommoditiesExcelWriter::class,
            'name'  => WarehouseCommoditiesExcelWriter::$name,
        ],
        WarehouseEntryExcelWriter::TYPE => [
            'class' => WarehouseEntryExcelWriter::class,
            'name'  => WarehouseEntryExcelWriter::$name,
        ],
        AdminCommoditiesExcelWriter::TYPE => [
            'class' => AdminCommoditiesExcelWriter::class,
            'name'  => AdminCommoditiesExcelWriter::$name,
        ],
        BulkWarehouseCommoditiesExcelWriter::TYPE => [
            'class' => BulkWarehouseCommoditiesExcelWriter::class,
            'name'  => BulkWarehouseCommoditiesExcelWriter::$name,
        ],
        BulkOutboundOrdersExcelWriter::TYPE => [
            'class' => BulkOutboundOrdersExcelWriter::class,
            'name'  => BulkOutboundOrdersExcelWriter::$name,
        ],
        AdminReturnPlanEntriesExcelWriter::TYPE => [
            'class' => AdminReturnPlanEntriesExcelWriter::class,
            'name'  => AdminReturnPlanEntriesExcelWriter::$name,
        ],
        HostUserStatementsExcelWriter::TYPE => [
            'class' => HostUserStatementsExcelWriter::class,
            'name'  => HostUserStatementsExcelWriter::$name,
        ],
        CommoditiesExcelWriter::TYPE => [
            'class' => CommoditiesExcelWriter::class,
            'name'  => CommoditiesExcelWriter::$name,
        ],
        WarehouseCommoditiesHomeExcelWriter::TYPE => [
            'class' => WarehouseCommoditiesHomeExcelWriter::class,
            'name'  => WarehouseCommoditiesHomeExcelWriter::$name,
        ],
        ClientWarehouseEntryExcelWriter::TYPE => [
            'class' => ClientWarehouseEntryExcelWriter::class,
            'name'  => ClientWarehouseEntryExcelWriter::$name,
        ],
        ReturnOrderHomeExcelWriter::TYPE => [
            'class' => ReturnOrderHomeExcelWriter::class,
            'name'  => ReturnOrderHomeExcelWriter::$name,
        ],
        OutboundOrdersHomeExcelWriter::TYPE => [
            'class' => OutboundOrdersHomeExcelWriter::class,
            'name'  => OutboundOrdersHomeExcelWriter::$name,
        ],
        BulkCommodityStorageRecordsExcelWriter::TYPE => [
            'class' => BulkCommodityStorageRecordsExcelWriter::class,
            'name'  => BulkCommodityStorageRecordsExcelWriter::$name,
        ],
        BulkWarehouseCommodityHomeExcelWriter::TYPE => [
            'class' => BulkWarehouseCommodityHomeExcelWriter::class,
            'name'  => BulkWarehouseCommodityHomeExcelWriter::$name,
        ],
        UserReturnPlanEntryExcelWriter::TYPE => [
            'class' => UserReturnPlanEntryExcelWriter::class,
            'name'  => UserReturnPlanEntryExcelWriter::$name,
        ],
        BulkOutboundOrdersHomeExcelWriter::TYPE => [
            'class' => BulkOutboundOrdersHomeExcelWriter::class,
            'name'  => BulkOutboundOrdersHomeExcelWriter::$name,
        ],
        ClientUserStatementsExcelWriter::TYPE => [
            'class' => ClientUserStatementsExcelWriter::class,
            'name'  => ClientUserStatementsExcelWriter::$name,
        ],
        InventoryLogExcelWriter::TYPE => [
            'class' => InventoryLogExcelWriter::class,
            'name'  => InventoryLogExcelWriter::$name,
        ],
        BulkOutboundOrderBoxExcelWriter::TYPE => [
            'class'  => BulkOutboundOrderBoxExcelWriter::class,
            'name'   => BulkOutboundOrderBoxExcelWriter::$name,
        ],
        WarehouseEntryShowExcelWriter::TYPE => [
            'class'  => WarehouseEntryShowExcelWriter::class,
            'name'   => WarehouseEntryShowExcelWriter::$name,
        ],
        OutboundOrdersExcelReader::TYPE  => [
            'class'  => OutboundOrdersExcelReader::class,
            'name'   => OutboundOrdersExcelReader::$name,
            'reader' => OutboundOrderReader::class,
        ],
        CommoditiesExcelReader::TYPE     => [
            'class'  => CommoditiesExcelReader::class,
            'name'   => CommoditiesExcelReader::$name,
            'reader' => CommodityReader::class
        ],
        WarehouseEntryExcelReader::TYPE => [
            'class'  => WarehouseEntryExcelReader::class,
            'name'   => WarehouseEntryExcelReader::$name,
            'reader' => WarehouseEntryReader::class
        ],
        ReturnOrderExcelReader::TYPE => [
            'class'  => ReturnOrderExcelReader::class,
            'name'   => ReturnOrderExcelReader::$name,
            'reader' => ReturnOrderReader::class
        ],
        BulkOutboundOrderVcExcelReader::TYPE => [
            'class'  => BulkOutboundOrderVcExcelReader::class,
            'name'   => BulkOutboundOrderVcExcelReader::$name,
            'reader' => BulkOutboundOrderVcReader::class
        ],
        BulkOutboundOrderTransferExcelReader::TYPE => [
            'class'  => BulkOutboundOrderTransferExcelReader::class,
            'name'   => BulkOutboundOrderTransferExcelReader::$name,
            'reader' => BulkOutboundOrderTransferReader::class
        ],
        BulkOutboundOrderBillToThirdExcelReader::TYPE => [
            'class'  => BulkOutboundOrderBillToThirdExcelReader::class,
            'name'   => BulkOutboundOrderBillToThirdExcelReader::$name,
            'reader' => BulkOutboundOrderBillToThirdReader::class
        ],
        BulkOutboundOrderCustomerLabelExcelReader::TYPE => [
            'class'  => BulkOutboundOrderCustomerLabelExcelReader::class,
            'name'   => BulkOutboundOrderCustomerLabelExcelReader::$name,
            'reader' => BulkOutboundOrderCustomerLabelReader::class
        ],
        ReturnPlanEntryExcelReader::TYPE => [
            'class'  => ReturnPlanEntryExcelReader::class,
            'name'   => ReturnPlanEntryExcelReader::$name,
            'reader' => ReturnPlanEntryReader::class
        ],
    ],
    // 导出下载任务type配置组
    'typeGroupsWriter' => [
        ReturnOrderExcelWriter::TYPE,
        OutboundOrdersExcelWriter::TYPE,
        WarehouseCommoditiesExcelWriter::TYPE,
        WarehouseEntryExcelWriter::TYPE,
        AdminCommoditiesExcelWriter::TYPE,
        BulkWarehouseCommoditiesExcelWriter::TYPE,
        BulkOutboundOrdersExcelWriter::TYPE,
        HostUserStatementsExcelWriter::TYPE,
        WarehouseEntryShowExcelWriter::TYPE,
        //client
        CommoditiesExcelWriter::TYPE,
        ClientWarehouseEntryExcelWriter::TYPE,
        WarehouseCommoditiesHomeExcelWriter::TYPE,
        ReturnOrderHomeExcelWriter::TYPE,
        OutboundOrdersHomeExcelWriter::TYPE,
        BulkCommodityStorageRecordsExcelWriter::TYPE,
        BulkWarehouseCommodityHomeExcelWriter::TYPE,
        UserReturnPlanEntryExcelWriter::TYPE,
        BulkOutboundOrdersHomeExcelWriter::TYPE,
        ClientUserStatementsExcelWriter::TYPE,
        InventoryLogExcelWriter::TYPE,
        BulkOutboundOrderBoxExcelWriter::TYPE,
        //import
        OutboundOrdersExcelReader::TYPE,
        CommoditiesExcelReader::TYPE,
        WarehouseEntryExcelReader::TYPE,
        ReturnOrderExcelReader::TYPE,
        BulkOutboundOrderVcExcelReader::TYPE,
        BulkOutboundOrderTransferExcelReader::TYPE,
        BulkOutboundOrderBillToThirdExcelReader::TYPE,
        BulkOutboundOrderCustomerLabelExcelReader::TYPE,
        ReturnPlanEntryExcelReader::TYPE
    ],

    'typeGroupsError' => [
        OutboundOrdersExcelReader::TYPE,
        CommoditiesExcelReader::TYPE,
        WarehouseEntryExcelWriter::TYPE,
        ReturnOrderExcelReader::TYPE,
        BulkOutboundOrderVcExcelReader::TYPE,
        BulkOutboundOrderTransferExcelReader::TYPE,
        BulkOutboundOrderBillToThirdExcelReader::TYPE,
        BulkOutboundOrderCustomerLabelExcelReader::TYPE,
        ReturnPlanEntryExcelReader::TYPE,
        WarehouseEntryShowExcelWriter::TYPE,
    ],

    // 回调标识
    'asyncTaskIdentifying' => 'AsyncTask',

    //类型间的排他配置
    'exclusiveTypeGroups' => [
        [BTaskOutboundOrdersConfirm::TYPE, BTaskOutboundOrdersDelete::TYPE],
        [BTaskBulkOutboundOrdersConfirm::TYPE, BTaskBulkOutboundOrdersDelete::TYPE],
    ],
    // 特殊队列分配 https://github.com/zipto/backend-app/issues/3412
    'queueSelection' => [
        'taskTypes' =>  [
            BTaskOutboundOrdersConfirm::TYPE // 批量确认出库单
        ],
        'rules' => [
            'byUserId' => [
                83177 => [
                    'queueName' => 'backend_task_user_83177'
                ],
                82911 => [
                    'queueName' => 'backend_task_user_82911'
                ],
                82299 => [
                    'queueName' => 'backend_task_user_82299'
                ],
                82978 => [
                    'queueName' => 'backend_task_user_82978'
                ]
            ],
            'byTargetsCount' => [
                100 => [
                    'queueName' => 'backend_task_massive_confirm'
                ]
            ]
        ],
    ],
];
