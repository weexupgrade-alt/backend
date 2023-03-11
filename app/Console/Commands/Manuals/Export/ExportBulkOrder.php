<?php

namespace App\Console\Commands\Manuals\Export;

use App\BulkOutboundOrder;
use App\Http\Controllers\Traits\ChainQuerySearch;
use App\Services\ExcelWriter\BulkOutboundOrderWriter;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ExportBulkOrder extends Command
{

    use ChainQuerySearch;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:export:bulk-order {--userid=0} {--state=0} {--start_date=2021-11-01} {--end_date=2021-11-30} {--warehouse_id=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '导出某个用户的大宗订单，可通过 日期、仓库、状态过滤';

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
     */
    public function handle()
    {
        $userId = $this->option('userid');
        $warehouseId = $this->option('warehouse_id');
        if ($userId == 0) {
            $this->line("请传入用户id");
            return;
        }

        $start_date = $this->option('start_date');
        $end_date = $this->option('end_date');
        $state = $this->option('state');


        $search = [
            'search-equals-user_id' => $userId,
        ];
        if ($state !== 0) {
            $search['search-equals-state'] = $state;
        }

        $query = $this->chainQueryFromSearch(BulkOutboundOrder::query(), $search)
            ->select(DB::raw("*,
            (select string_agg(tracking_no, ',') from bulk_outbound_order_delivery_boxes
            left join bulk_outbound_order_deliveries on bulk_outbound_order_deliveries.id = bulk_outbound_order_delivery_boxes.delivery_id
            where bulk_outbound_order_deliveries.order_id = bulk_outbound_orders.id
            and bulk_outbound_orders.is_mws = false
            and bulk_outbound_orders.deleted_at IS NULL) as trackings,
            (select string_agg(\"SKU\", ',') from bulk_commodities
            left join bulk_outbound_order_delivery_items on bulk_commodities.id = bulk_outbound_order_delivery_items.commodity_id
            left join bulk_outbound_order_deliveries on bulk_outbound_order_delivery_items.delivery_id = bulk_outbound_order_deliveries.id
            where bulk_outbound_order_deliveries.order_id = bulk_outbound_orders.id
            and bulk_outbound_orders.is_mws = false
            and bulk_outbound_orders.deleted_at IS NULL) as skus"))
            ->where('is_mws', false);

        $from = Carbon::parse($start_date)->startOfDay();
        $to = Carbon::parse($end_date)->endOfDay();
        $query->whereBetween('created_at', [$from, $to]);

        if ($warehouseId != 0) {
            $query->where('warehouse_id', $warehouseId);
        }

        $bulkOutboundOrderWriter = new BulkOutboundOrderWriter($query->get(), $userId . '-bulk-order.csv');
        $bulkOutboundOrderWriter->file();
    }

}
