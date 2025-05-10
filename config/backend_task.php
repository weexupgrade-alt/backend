<?php

use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Commodity\CommodityExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Inbound\InboundOrderExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Outbound\OutboundOrderBillToThirdExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Outbound\OutboundOrderCustomerLabelExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Outbound\OutboundOrdersExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Outbound\OutboundOrderTransferExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Return\ReturnOrderExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Return\ReturnPlanEntryExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Commodity\CommodityReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Inbound\InboundOrderReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Outbound\OutboundOrderBillToThirdReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Outbound\OutboundOrderCustomerLabelReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Outbound\OutboundOrderReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Outbound\OutboundOrderTransferReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Return\ReturnOrderReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Return\ReturnPlanEntryReader;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Commodity\CommoditiesExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Inbound\ClientInboundOrderExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Inbound\InboundOrderShowExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Outbound\OutboundOrderBoxExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Outbound\OutboundOrdersClientExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Return\ReturnOrderClientExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Return\UserReturnPlanEntryExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\User\ClientUserStatementsExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Warehouse\InventoryLogExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Warehouse\WarehouseCommoditiesClientExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\Commodity\CommoditiesHostExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\Inbound\InboundOrderExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\Outbound\OutboundOrdersExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\Return\ReturnOrderExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\Return\ReturnPlanEntriesHostExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\User\HostUserStatementsExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\Warehouse\WarehouseCommoditiesExcelWriter;
use App\Services\Business\BackendTask\BTaskAdminBatchOutboundOrderBulkPrintLabels;
use App\Services\Business\BackendTask\BTaskAdminBatchOutboundOrderPrintLabels;
use App\Services\Business\BackendTask\BTaskAdminBulkBatchOutboundOrderPrintLabels;
use App\Services\Business\BackendTask\BTaskAdminBulkOutboundOrderGetLabels;
use App\Services\Business\BackendTask\BTaskAdminBulkOutboundOrderPrintLabels;
use App\Services\Business\BackendTask\BTaskAdminBulkOutboundOrdersDelete;
use App\Services\Business\BackendTask\BTaskAdminBulkPutCommodityBatchCharge;
use App\Services\Business\BackendTask\BTaskAdminBulkTransportStorageHistoryCharge;
use App\Services\Business\BackendTask\BTaskAdminBulkWarehouseEntriesDelete;
use App\Services\Business\BackendTask\BTaskAdminCommodityDiscardCancel;
use App\Services\Business\BackendTask\BTaskAdminCommodityDiscardFinish;
use App\Services\Business\BackendTask\BTaskAdminCommodityStorageCharge;
use App\Services\Business\BackendTask\BTaskAdminOutboundOrdersDelete;
use App\Services\Business\BackendTask\BTaskAdminReturnBulkStorageHistoryCharge;
use App\Services\Business\BackendTask\BTaskAdminWarehouseEntriesDelete;
use App\Services\Business\BackendTask\BTaskBulkOutboundOrdersConfirm;
use App\Services\Business\BackendTask\BTaskBulkOutboundOrdersDelete;
use App\Services\Business\BackendTask\BTaskBulkWarehouseEntriesDelete;
use App\Services\Business\BackendTask\BTaskCommodityDiscardCancel;
use App\Services\Business\BackendTask\BTaskCommodityDiscardConfirm;
use App\Services\Business\BackendTask\BTaskCreateManifests;
use App\Services\Business\BackendTask\BTaskOutboundOrdersConfirm;
use App\Services\Business\BackendTask\BTaskOutboundOrdersDelete;
use App\Services\Business\BackendTask\BTaskRobotOrderJobCancel;
use App\Services\Business\BackendTask\BTaskRobotOrderJobHeldRelease;
use App\Services\Business\BackendTask\BTaskRobotOrderJobHold;
use App\Services\Business\BackendTask\BTaskRobotOrderJobNew;
use App\Services\Business\BackendTask\BTaskRobotOrderJobUpdate;
use App\Services\Business\BackendTask\BTaskRobotTransferPutawayJobCancel;
use App\Services\Business\BackendTask\BTaskRobotTransferPutawayJobConfirm;
use App\Services\Business\BackendTask\BTaskRobotWarehouseEntryPutawayJobCancel;
use App\Services\Business\BackendTask\BTaskRobotWarehouseEntryPutawayJobConfirm;
use App\Services\Business\BackendTask\BTaskWarehouseEntriesDelete;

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
        InboundOrderExcelWriter::TYPE => [
            'class' => InboundOrderExcelWriter::class,
            'name'  => InboundOrderExcelWriter::$name,
        ],
        CommoditiesHostExcelWriter::TYPE => [
            'class' => CommoditiesHostExcelWriter::class,
            'name'  => CommoditiesHostExcelWriter::$name,
        ],
        ReturnPlanEntriesHostExcelWriter::TYPE => [
            'class' => ReturnPlanEntriesHostExcelWriter::class,
            'name'  => ReturnPlanEntriesHostExcelWriter::$name,
        ],
        HostUserStatementsExcelWriter::TYPE => [
            'class' => HostUserStatementsExcelWriter::class,
            'name'  => HostUserStatementsExcelWriter::$name,
        ],
        CommoditiesExcelWriter::TYPE => [
            'class' => CommoditiesExcelWriter::class,
            'name'  => CommoditiesExcelWriter::$name,
        ],
        WarehouseCommoditiesClientExcelWriter::TYPE => [
            'class' => WarehouseCommoditiesClientExcelWriter::class,
            'name'  => WarehouseCommoditiesClientExcelWriter::$name,
        ],
        ClientInboundOrderExcelWriter::TYPE => [
            'class' => ClientInboundOrderExcelWriter::class,
            'name'  => ClientInboundOrderExcelWriter::$name,
        ],
        ReturnOrderClientExcelWriter::TYPE => [
            'class' => ReturnOrderClientExcelWriter::class,
            'name'  => ReturnOrderClientExcelWriter::$name,
        ],
        OutboundOrdersClientExcelWriter::TYPE => [
            'class' => OutboundOrdersClientExcelWriter::class,
            'name'  => OutboundOrdersClientExcelWriter::$name,
        ],
        UserReturnPlanEntryExcelWriter::TYPE => [
            'class' => UserReturnPlanEntryExcelWriter::class,
            'name'  => UserReturnPlanEntryExcelWriter::$name,
        ],
        ClientUserStatementsExcelWriter::TYPE => [
            'class' => ClientUserStatementsExcelWriter::class,
            'name'  => ClientUserStatementsExcelWriter::$name,
        ],
        InventoryLogExcelWriter::TYPE => [
            'class' => InventoryLogExcelWriter::class,
            'name'  => InventoryLogExcelWriter::$name,
        ],
        OutboundOrderBoxExcelWriter::TYPE => [
            'class'  => OutboundOrderBoxExcelWriter::class,
            'name'   => OutboundOrderBoxExcelWriter::$name,
        ],
        InboundOrderShowExcelWriter::TYPE => [
            'class'  => InboundOrderShowExcelWriter::class,
            'name'   => InboundOrderShowExcelWriter::$name,
        ],
        OutboundOrdersExcelReader::TYPE  => [
            'class'  => OutboundOrdersExcelReader::class,
            'name'   => OutboundOrdersExcelReader::$name,
            'reader' => OutboundOrderReader::class,
        ],
        CommodityExcelReader::TYPE     => [
            'class'  => CommodityExcelReader::class,
            'name'   => CommodityExcelReader::$name,
            'reader' => CommodityReader::class
        ],
        InboundOrderExcelReader::TYPE => [
            'class'  => InboundOrderExcelReader::class,
            'name'   => InboundOrderExcelReader::$name,
            'reader' => InboundOrderReader::class
        ],
        ReturnOrderExcelReader::TYPE => [
            'class'  => ReturnOrderExcelReader::class,
            'name'   => ReturnOrderExcelReader::$name,
            'reader' => ReturnOrderReader::class
        ],
        OutboundOrderTransferExcelReader::TYPE => [
            'class'  => OutboundOrderTransferExcelReader::class,
            'name'   => OutboundOrderTransferExcelReader::$name,
            'reader' => OutboundOrderTransferReader::class
        ],
        OutboundOrderBillToThirdExcelReader::TYPE => [
            'class'  => OutboundOrderBillToThirdExcelReader::class,
            'name'   => OutboundOrderBillToThirdExcelReader::$name,
            'reader' => OutboundOrderBillToThirdReader::class
        ],
        OutboundOrderCustomerLabelExcelReader::TYPE => [
            'class'  => OutboundOrderCustomerLabelExcelReader::class,
            'name'   => OutboundOrderCustomerLabelExcelReader::$name,
            'reader' => OutboundOrderCustomerLabelReader::class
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
        InboundOrderExcelWriter::TYPE,
        CommoditiesHostExcelWriter::TYPE,
        HostUserStatementsExcelWriter::TYPE,
        InboundOrderShowExcelWriter::TYPE,
        //client
        CommoditiesExcelWriter::TYPE,
        ClientInboundOrderExcelWriter::TYPE,
        WarehouseCommoditiesClientExcelWriter::TYPE,
        ReturnOrderClientExcelWriter::TYPE,
        OutboundOrdersClientExcelWriter::TYPE,
        UserReturnPlanEntryExcelWriter::TYPE,
        ClientUserStatementsExcelWriter::TYPE,
        InventoryLogExcelWriter::TYPE,
        OutboundOrderBoxExcelWriter::TYPE,
        //import
        OutboundOrdersExcelReader::TYPE,
        CommodityExcelReader::TYPE,
        InboundOrderExcelReader::TYPE,
        ReturnOrderExcelReader::TYPE,
        OutboundOrderTransferExcelReader::TYPE,
        OutboundOrderBillToThirdExcelReader::TYPE,
        OutboundOrderCustomerLabelExcelReader::TYPE,
        ReturnPlanEntryExcelReader::TYPE
    ],

    'typeGroupsError' => [
        OutboundOrdersExcelReader::TYPE,
        CommodityExcelReader::TYPE,
        InboundOrderExcelWriter::TYPE,
        ReturnOrderExcelReader::TYPE,
        OutboundOrderTransferExcelReader::TYPE,
        OutboundOrderBillToThirdExcelReader::TYPE,
        OutboundOrderCustomerLabelExcelReader::TYPE,
        ReturnPlanEntryExcelReader::TYPE,
        InboundOrderShowExcelWriter::TYPE,
    ],

    // 回调标识
    'asyncTaskIdentifying' => 'AsyncTask',

    //类型间的排他配置
    'exclusiveTypeGroups' => [
        [BTaskOutboundOrdersConfirm::TYPE, BTaskOutboundOrdersDelete::TYPE],
        [BTaskBulkOutboundOrdersConfirm::TYPE, BTaskBulkOutboundOrdersDelete::TYPE],
    ],
    // 特殊队列分配 https://github.com/zipto/backend-app/issues/3412
    // 2025-05-10 使用动态分配 https://github.com/zipto/backend-app/issues/4166#issuecomment-2858892397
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
            ],
            'queuePool' => [
                'backend_task',
                'backend_task_second',
                'backend_task_osm',
                'backend_task_massive_confirm',
                'backend_task_v3_api',
                'backend_task_osm_v3_api_2',
                'backend_task_1',
                'backend_task_2',
                'backend_task_3',
                'backend_task_4',
                'backend_task_5',
            ]
        ],
    ],
];
