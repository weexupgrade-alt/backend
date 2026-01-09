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
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\ChargeOrder\ChargeOrderClientExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Return\UserReturnPlanEntryExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\User\ClientUserStatementsExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Warehouse\InventoryLogExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Client\Warehouse\WarehouseCommoditiesClientExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\Commodity\CommoditiesHostExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\Inbound\InboundOrderExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\Outbound\OutboundOrdersExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\Return\ReturnOrderExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\ChargeOrder\ChargeOrderExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\Return\ReturnPlanEntriesHostExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\User\HostUserStatementsExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\Warehouse\WarehouseCommoditiesExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\Financial\FinancialTransactionsExcelWriter;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Host\FinancialTransaction\StatementRefundExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Host\FinancialTransaction\StatementRefundReader;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Host\FinancialTransaction\SpecialRefundExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Host\FinancialTransaction\SpecialRefundReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Host\FinancialTransaction\SurchargeReader;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Host\FinancialTransaction\SurchargeExcelReader;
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
use App\Helper;

return [
    'types' => [
        BTaskOutboundOrdersConfirm::TYPE => [
            'class' => BTaskOutboundOrdersConfirm::class,
            'name' => function () {
                return Helper::trans('backend-task.outbound-orders-confirm.name');
            },
        ],
        BTaskOutboundOrdersDelete::TYPE => [
            'class' => BTaskOutboundOrdersDelete::class,
            'name' => function () {
                return Helper::trans('backend-task.outbound-orders-delete.name');
            },
        ],

        BTaskAdminOutboundOrdersDelete::TYPE => [
            'class' => BTaskAdminOutboundOrdersDelete::class,
            'name' => function () {
                return Helper::trans('backend-task.admin-outbound-orders-delete.name');
            },
        ],

        BTaskWarehouseEntriesDelete::TYPE => [
            'class' => BTaskWarehouseEntriesDelete::class,
            'name' => function () {
                return Helper::trans('backend-task.warehouse-entries-delete.name');
            },
        ],

        BTaskAdminWarehouseEntriesDelete::TYPE => [
            'class' => BTaskAdminWarehouseEntriesDelete::class,
            'name' => function () {
                return Helper::trans('backend-task.admin-warehouse-entries-delete.name');
            },
        ],

        BTaskAdminBulkOutboundOrdersDelete::TYPE => [
            'class' => BTaskAdminBulkOutboundOrdersDelete::class,
            'name' => function () {
                return Helper::trans('backend-task.admin-bulk-outbound-orders-delete.name');
            },
        ],

        BTaskBulkWarehouseEntriesDelete::TYPE => [
            'class' => BTaskBulkWarehouseEntriesDelete::class,
            'name' => function () {
                return Helper::trans('backend-task.bulk-warehouse-entries-delete.name');
            },
        ],
        BTaskAdminBulkWarehouseEntriesDelete::TYPE => [
            'class' => BTaskAdminBulkWarehouseEntriesDelete::class,
            'name' => function () {
                return Helper::trans('backend-task.admin-bulk-warehouse-entries-delete.name');
            },
        ],
        BTaskAdminCommodityStorageCharge::TYPE => [
            'class' => BTaskAdminCommodityStorageCharge::class,
            'name' => function () {
                return Helper::trans('backend-task.admin-commodity-storage-charge.name');
            },
        ],
        BTaskAdminReturnBulkStorageHistoryCharge::TYPE => [
            'class' => BTaskAdminReturnBulkStorageHistoryCharge::class,
            'name' => function () {
                return Helper::trans('backend-task.admin-return-bulk-storage-history-charge.name');
            },
        ],
        BTaskAdminBulkTransportStorageHistoryCharge::TYPE => [
            'class' => BTaskAdminBulkTransportStorageHistoryCharge::class,
            'name' => function () {
                return Helper::trans('backend-task.admin-bulk-transport-storage-history-charge.name');
            },
        ],
        BTaskAdminBulkPutCommodityBatchCharge::TYPE => [
            'class' => BTaskAdminBulkPutCommodityBatchCharge::class,
            'name' => function () {
                return Helper::trans('backend-task.admin-bulk-put-commodity-batch-charge.name');
            },
        ],
        BTaskCreateManifests::TYPE => [
            'class' => BTaskCreateManifests::class,
            'name'  => function () {
                return Helper::trans('backend-task.create-manifests.name');
            },
        ],
        BTaskAdminBatchOutboundOrderPrintLabels::TYPE => [
            'class' => BTaskAdminBatchOutboundOrderPrintLabels::class,
            'name'  => function () {
                return Helper::trans('backend-task.admin-batch-outbound-order-print-labels.name');
            },
        ],
        BTaskAdminBulkOutboundOrderPrintLabels::TYPE => [
            'class' => BTaskAdminBulkOutboundOrderPrintLabels::class,
            'name'  => function () {
                return Helper::trans('backend-task.admin-bulk-outbound-order-print-labels.name');
            },
        ],
        BTaskAdminBulkOutboundOrderGetLabels::TYPE => [
            'class' => BTaskAdminBulkOutboundOrderGetLabels::class,
            'name'  => function () {
                return Helper::trans('backend-task.admin-bulk-outbound-order-get-labels.name');
            },
        ],
        BTaskAdminBatchOutboundOrderBulkPrintLabels::TYPE => [
            'class' => BTaskAdminBatchOutboundOrderBulkPrintLabels::class,
            'name'  => function () {
                return Helper::trans('backend-task.admin-batch-outbound-order-bulk-print-labels.name');
            },
        ],
        BTaskAdminBulkBatchOutboundOrderPrintLabels::TYPE => [
            'class' => BTaskAdminBulkBatchOutboundOrderPrintLabels::class,
            'name'  => function () {
                return Helper::trans('backend-task.admin-bulk-batch-outbound-order-print-labels.name');
            },
        ],
        BTaskRobotWarehouseEntryPutawayJobConfirm::TYPE => [
            'class' => BTaskRobotWarehouseEntryPutawayJobConfirm::class,
            'name'  => function () {
                return Helper::trans('backend-task.robot-warehouse-entry-putaway-job-confirm.name');
            },
        ],
        BTaskRobotWarehouseEntryPutawayJobCancel::TYPE => [
            'class' => BTaskRobotWarehouseEntryPutawayJobCancel::class,
            'name'  => function () {
                return Helper::trans('backend-task.robot-warehouse-entry-putaway-job-cancel.name');
            },
        ],
        BTaskRobotTransferPutawayJobConfirm::TYPE => [
            'class' => BTaskRobotTransferPutawayJobConfirm::class,
            'name'  => function () {
                return Helper::trans('backend-task.robot-transfer-putaway-job-confirm.name');
            },
        ],
        BTaskRobotTransferPutawayJobCancel::TYPE => [
            'class' => BTaskRobotTransferPutawayJobCancel::class,
            'name'  => function () {
                return Helper::trans('backend-task.robot-transfer-putaway-job-cancel.name');
            },
        ],
        BTaskRobotOrderJobNew::TYPE => [
            'class' => BTaskRobotOrderJobNew::class,
            'name'  => function () {
                return Helper::trans('backend-task.robot-order-job-new.name');
            },
        ],
        BTaskRobotOrderJobHold::TYPE => [
            'class' => BTaskRobotOrderJobHold::class,
            'name'  => function () {
                return Helper::trans('backend-task.robot-order-job-hold.name');
            },
        ],
        BTaskRobotOrderJobHeldRelease::TYPE => [
            'class' => BTaskRobotOrderJobHeldRelease::class,
            'name'  => function () {
                return Helper::trans('backend-task.robot-order-job-held-release.name');
            },
        ],
        BTaskRobotOrderJobCancel::TYPE => [
            'class' => BTaskRobotOrderJobCancel::class,
            'name'  => function () {
                return Helper::trans('backend-task.robot-order-job-cancel.name');
            },
        ],
        BTaskRobotOrderJobUpdate::TYPE => [
            'class' => BTaskRobotOrderJobUpdate::class,
            'name'  => function () {
                return Helper::trans('backend-task.robot-order-job-update.name');
            },
        ],
        // 一件代发弃置任务
        BTaskCommodityDiscardCancel::TYPE => [
            'class' => BTaskCommodityDiscardCancel::class,
            'name'  => function () {
                return Helper::trans('backend-task.commodity-discard-cancel.name');
            },
        ],
        BTaskCommodityDiscardConfirm::TYPE => [
            'class' => BTaskCommodityDiscardConfirm::class,
            'name'  => function () {
                return Helper::trans('backend-task.commodity-discard-confirm.name');
            },
        ],
        BTaskAdminCommodityDiscardCancel::TYPE => [
            'class' => BTaskAdminCommodityDiscardCancel::class,
            'name'  => function () {
                return Helper::trans('backend-task.admin-commodity-discard-cancel.name');
            },
        ],
        BTaskAdminCommodityDiscardFinish::TYPE => [
            'class' => BTaskAdminCommodityDiscardFinish::class,
            'name'  => function () {
                return Helper::trans('backend-task.admin-commodity-discard-finish.name');
            },
        ],
        ReturnOrderExcelWriter::TYPE => [
            'class' => ReturnOrderExcelWriter::class,
            'name'  => function () {
                return Helper::trans('backend-task.return-order-excel-writer.name');
            },
        ],
        OutboundOrdersExcelWriter::TYPE => [
            'class' => OutboundOrdersExcelWriter::class,
            'name'  => function () {
                return Helper::trans('backend-task.outbound-orders-excel-writer.name');
            },
        ],
        WarehouseCommoditiesExcelWriter::TYPE => [
            'class' => WarehouseCommoditiesExcelWriter::class,
            'name'  => function () {
                return Helper::trans('backend-task.warehouse-commodities-excel-writer.name');
            },
        ],
        InboundOrderExcelWriter::TYPE => [
            'class' => InboundOrderExcelWriter::class,
            'name'  => function () {
                return Helper::trans('backend-task.inbound-order-excel-writer.name');
            },
        ],
        CommoditiesHostExcelWriter::TYPE => [
            'class' => CommoditiesHostExcelWriter::class,
            'name'  => function () {
                return Helper::trans('backend-task.commodities-host-excel-writer.name');
            },
        ],
        ReturnPlanEntriesHostExcelWriter::TYPE => [
            'class' => ReturnPlanEntriesHostExcelWriter::class,
            'name'  => function () {
                return Helper::trans('backend-task.return-plan-entries-host-excel-writer.name');
            },
        ],
        HostUserStatementsExcelWriter::TYPE => [
            'class' => HostUserStatementsExcelWriter::class,
            'name'  => function () {
                return Helper::trans('backend-task.host-user-statements-excel-writer.name');
            },
        ],
        CommoditiesExcelWriter::TYPE => [
            'class' => CommoditiesExcelWriter::class,
            'name'  => function () {
                return Helper::trans('backend-task.commodities-excel-writer.name');
            },
        ],
        WarehouseCommoditiesClientExcelWriter::TYPE => [
            'class' => WarehouseCommoditiesClientExcelWriter::class,
            'name'  => function () {
                return Helper::trans('backend-task.warehouse-commodities-client-excel-writer.name');
            },
        ],
        ClientInboundOrderExcelWriter::TYPE => [
            'class' => ClientInboundOrderExcelWriter::class,
            'name'  => function () {
                return Helper::trans('backend-task.client-inbound-order-excel-writer.name');
            },
        ],
        ReturnOrderClientExcelWriter::TYPE => [
            'class' => ReturnOrderClientExcelWriter::class,
            'name'  => function () {
                return Helper::trans('backend-task.return-order-client-excel-writer.name');
            },
        ],
        OutboundOrdersClientExcelWriter::TYPE => [
            'class' => OutboundOrdersClientExcelWriter::class,
            'name'  => function () {
                return Helper::trans('backend-task.outbound-orders-client-excel-writer.name');
            },
        ],
        UserReturnPlanEntryExcelWriter::TYPE => [
            'class' => UserReturnPlanEntryExcelWriter::class,
            'name'  => function () {
                return Helper::trans('backend-task.user-return-plan-entry-excel-writer.name');
            },
        ],
        ClientUserStatementsExcelWriter::TYPE => [
            'class' => ClientUserStatementsExcelWriter::class,
            'name'  => function () {
                return Helper::trans('backend-task.client-user-statements-excel-writer.name');
            },
        ],
        InventoryLogExcelWriter::TYPE => [
            'class' => InventoryLogExcelWriter::class,
            'name'  => function () {
                return Helper::trans('backend-task.inventory-log-excel-writer.name');
            },
        ],
        OutboundOrderBoxExcelWriter::TYPE => [
            'class'  => OutboundOrderBoxExcelWriter::class,
            'name'   => function () {
                return Helper::trans('backend-task.outbound-order-box-excel-writer.name');
            },
        ],
        InboundOrderShowExcelWriter::TYPE => [
            'class'  => InboundOrderShowExcelWriter::class,
            'name'   => function () {
                return Helper::trans('backend-task.inbound-order-show-excel-writer.name');
            },
        ],
        FinancialTransactionsExcelWriter::TYPE => [
            'class' => FinancialTransactionsExcelWriter::class,
            'name' => function () {
                return Helper::trans('backend-task.financial-transactions-excel-writer.name');
            },
        ],
        OutboundOrdersExcelReader::TYPE  => [
            'class'  => OutboundOrdersExcelReader::class,
            'name'   => function () {
                return Helper::trans('backend-task.outbound-orders-excel-reader.name');
            },
            'reader' => OutboundOrderReader::class,
        ],
        CommodityExcelReader::TYPE     => [
            'class'  => CommodityExcelReader::class,
            'name'   => function () {
                return Helper::trans('backend-task.commodity-excel-reader.name');
            },
            'reader' => CommodityReader::class
        ],
        InboundOrderExcelReader::TYPE => [
            'class'  => InboundOrderExcelReader::class,
            'name'   => function () {
                return Helper::trans('backend-task.inbound-order-excel-reader.name');
            },
            'reader' => InboundOrderReader::class
        ],
        ReturnOrderExcelReader::TYPE => [
            'class'  => ReturnOrderExcelReader::class,
            'name'   => function () {
                return Helper::trans('backend-task.return-order-excel-reader.name');
            },
            'reader' => ReturnOrderReader::class
        ],
        OutboundOrderTransferExcelReader::TYPE => [
            'class'  => OutboundOrderTransferExcelReader::class,
            'name'   => function () {
                return Helper::trans('backend-task.outbound-order-transfer-excel-reader.name');
            },
            'reader' => OutboundOrderTransferReader::class
        ],
        OutboundOrderBillToThirdExcelReader::TYPE => [
            'class'  => OutboundOrderBillToThirdExcelReader::class,
            'name'   => function () {
                return Helper::trans('backend-task.outbound-order-bill-to-third-excel-reader.name');
            },
            'reader' => OutboundOrderBillToThirdReader::class
        ],
        OutboundOrderCustomerLabelExcelReader::TYPE => [
            'class'  => OutboundOrderCustomerLabelExcelReader::class,
            'name'   => function () {
                return Helper::trans('backend-task.outbound-order-customer-label-excel-reader.name');
            },
            'reader' => OutboundOrderCustomerLabelReader::class
        ],
        ReturnPlanEntryExcelReader::TYPE => [
            'class'  => ReturnPlanEntryExcelReader::class,
            'name'   => function () {
                return Helper::trans('backend-task.return-plan-entry-excel-reader.name');
            },
            'reader' => ReturnPlanEntryReader::class
        ],
        SpecialRefundExcelReader::TYPE  => [
            'class'  => SpecialRefundExcelReader::class,
            'name'   => function () {
                return Helper::trans('backend-task.financial-transaction-special-refund-excel-reader.name');
            },
            'reader' => SpecialRefundReader::class,
        ],
        StatementRefundExcelReader::TYPE  => [
            'class'  => StatementRefundExcelReader::class,
            'name'   => function () {
                return Helper::trans('backend-task.financial-transaction-statement-refund-excel-reader.name');
            },
            'reader' => StatementRefundReader::class,
        ],
        SurchargeExcelReader::TYPE  => [
            'class'  => SurchargeExcelReader::class,
            'name'   => function () {
                return Helper::trans('backend-task.financial-transaction-surcharge-excel-reader.name');
            },
            'reader' => SurchargeReader::class,
        ],
        ChargeOrderClientExcelWriter::TYPE => [
            'class' => ChargeOrderClientExcelWriter::class,
            'name'  => function () {
                return Helper::trans('backend-task.charge-order-client-excel-writer.name');
            },
        ],
        ChargeOrderExcelWriter::TYPE => [
            'class' => ChargeOrderExcelWriter::class,
            'name'  => function () {
                return Helper::trans('backend-task.charge-order-excel-writer.name');
            },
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
        FinancialTransactionsExcelWriter::TYPE,
        ChargeOrderExcelWriter::TYPE,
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
        ChargeOrderClientExcelWriter::TYPE,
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
                'backend_task_osm_v3_api',
                'backend_task_1',
            ],
            'vipQueuePool' => [
                'backend_task_vip_1',
                'backend_task_vip_2',
                'backend_task_vip_3',
                'backend_task_vip_4',
            ]
        ],
    ],
];
