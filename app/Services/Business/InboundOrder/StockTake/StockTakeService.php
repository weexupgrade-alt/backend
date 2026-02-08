<?php

namespace App\Services\Business\InboundOrder\StockTake;

use App\InboundOrderStocktake;
use App\Services\Business\InboundOrder\StockTake\Logic\InboundOrderStockTakeService;
use App\Services\Business\InboundOrder\StockTake\Logic\InboundTransportStockTakeService;
use App\Services\Business\InboundOrder\StockTake\Logic\InboundUploadFileStockTakeService;
use App\Services\Business\InboundOrder\StockTake\Logic\ReturnOrderStockTakeService;
use App\Services\Business\InboundOrder\StockTake\Logic\ReturnPlanStockTakeService;
use App\Services\Business\InboundOrder\StockTake\Logic\RobotInboundStockTakeService;

class StockTakeService
{
    public static array $serviceMap = [
        // 头程非转运清点
        InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES => InboundOrderStockTakeService::class,
        InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT => InboundOrderStockTakeService::class,
        // 头程转运清点
        InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT => InboundTransportStockTakeService::class,
        // 退件清点
        InboundOrderStocktake::SOURCE_TYPE_RETURN_ORDER => ReturnOrderStockTakeService::class,
        // 退仓清点
        InboundOrderStocktake::SOURCE_TYPE_RETURN_PLAN => ReturnPlanStockTakeService::class,
        // 机器人入库清点
        'robot_inbound_stock_take' => RobotInboundStockTakeService::class,
        // 头程根据上传文件内容，进行数据清点
        'inbound_upload_file_stock_take' => InboundUploadFileStockTakeService::class,
    ];

    public static function getService($type, $data)
    {
        return new self::$serviceMap[$type]($data);
    }
}
