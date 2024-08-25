<?php

namespace App\Console\Commands\Manuals\Import;

use App\BackendTask;
use Illuminate\Console\Command;

/**
 * backend-task 驼峰数据修复
 */
class ExcelImportHump extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:import-hump';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'backend-task驼峰数据修复';

    protected array $arrFix = [
        'ReturnOrderExcelWriter',
        'OutboundOrdersExcelWriter',
        'WarehouseCommoditiesExcelWriter',
        'WarehouseEntryExcelWriter',
        'AdminCommoditiesExcelWriter',
        'BulkWarehouseCommoditiesExcelWriter',
        'BulkOutboundOrdersExcelWriter',
        'HostUserStatementsExcelWriter',
        'CommoditiesExcelWriter',
        'ClientWarehouseEntryExcelWriter',
        'WarehouseCommoditiesHomeExcelWriter',
        'ReturnOrderHomeExcelWriter',
        'OutboundOrdersHomeExcelWriter',
        'BulkCommodityStorageRecordsExcelWriter',
        'BulkWarehouseCommodityHomeExcelWriter',
        'UserReturnPlanEntryExcelWriter',
        'BulkOutboundOrdersHomeExcelWriter',
        'ClientUserStatementsExcelWriter',
        'InventoryLogExcelWriter'
    ];

    protected array $arrFixKeyValue = [
        'ReturnOrderExcelWriter' => 'return_order_excel_writer',
        'OutboundOrdersExcelWriter' => 'bulk_outbound_orders_excel_writer',
        'WarehouseCommoditiesExcelWriter' => 'warehouse_commodities_excel_writer',
        'WarehouseEntryExcelWriter' => 'client_warehouse_entry_excel_writer',
        'AdminCommoditiesExcelWriter' => 'admin_commodities_excel_writer',
        'BulkWarehouseCommoditiesExcelWriter' => 'bulk_warehouse_commodities_excel_writer',
        'BulkOutboundOrdersExcelWriter' => 'bulk_outbound_orders_excel_writer',
        'HostUserStatementsExcelWriter' => 'host_user_statements_excel_writer',
        'CommoditiesExcelWriter' => 'commodities_excel_writer',
        'ClientWarehouseEntryExcelWriter' => 'client_warehouse_entry_excel_writer',
        'WarehouseCommoditiesHomeExcelWriter' => 'warehouse_commodities_home_excel_writer',
        'ReturnOrderHomeExcelWriter' => 'return_order_home_excel_writer',
        'OutboundOrdersHomeExcelWriter' => 'outbound_orders_home_excel_writer',
        'BulkCommodityStorageRecordsExcelWriter' => 'bulk_commodity_storage_records_excel_writer',
        'BulkWarehouseCommodityHomeExcelWriter' => 'bulk_warehouse_commodity_home_excel_writer',
        'UserReturnPlanEntryExcelWriter' => 'user_return_plan_entry_excel_writer',
        'BulkOutboundOrdersHomeExcelWriter' => 'bulk_outbound_orders_home_excel_writer',
        'ClientUserStatementsExcelWriter' => 'client_user_statements_excel_writer',
        'InventoryLogExcelWriter' => 'inventory_log_excel_writer',
    ];

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        // 需要修复的数据
        $items = BackendTask::query()
            ->whereIn('type', $this->arrFix)
            ->get();
        $count = 0;
        $this->info('需要处理的数据：' . $items->count());
        $items->each(function ($item) use (&$count) {
            $item->type = $this->arrFixKeyValue[$item->type];
            $changes = [
                'type' => $item->type,
            ];
            $count++;
            $this->info('backend_task数据：' . $item->id . '；变动字段：' . json_encode($changes));
            $item->forceFill($changes);
//                $item->save();
        });
        $this->info('处理条数：' . $count);
        $this->info('检测完毕');
    }
}
