<?php

namespace App\Console\Commands\Manuals\Sync;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BulkOutboundOrderDeliveryHistoryMigrate extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:sync:bulk-outbound-order-delivery-history';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '同步大宗出库订单Delivery未完成订单的数据';

    protected $initChannel = [];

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
     * @return int
     */
    public function handle()
    {
        $sql = "select boo.* from bulk_outbound_orders boo inner join bulk_outbound_order_deliveries bood on boo.id=bood.order_id
where boo.state != 'finished' and bood.shipping_channel_key = 'custom_channel' and deleted_at is null
order by boo.id desc ";

        $result = DB::select($sql);

        foreach ($result as $key => $value) {
            DB::table('bulk_outbound_order_deliveries')->where('order_id', $value->id)->update([
                'shipping_channel_key' => array_key_exists($value->id, $this->initChannel) ? $this->initChannel[$value->id] : '',
                'custom_channel' => 1,
            ]);
        }

        return 0;
    }
}
