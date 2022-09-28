<?php

namespace App\Console\Commands;

use App\BulkOutboundOrder;
use App\BulkOutboundOrderDeliveryBox;
use App\BulkOutboundOrderDeliveryBoxItem;
use App\BulkOutboundOrderDeliveryTempBox;
use App\BulkOutboundOrderDeliveryTempItem;
use App\Helper;
use Illuminate\Console\Command;

class ClearBulkOutboundOrderBoxData extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'clearBulkOutboundOrderBoxData {orderid : 大宗出库订单id}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '清除 bulkoutboundorder 分箱数据';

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
        $orderid = $this->argument('orderid');

        try {
            $order = BulkOutboundOrder::query()->find($orderid);

            if (!$order) {
                $this->error('订单不存在');
            }

            ini_set('memory_limit', '4096M');
            $order->decideAndDoConfirm();
            $this->info('确认完成');
            return;

            if ($order->state != BulkOutboundOrder::STATE_DRAFT) {
                $this->error('只有草稿状态的订单可以清理');
                return;
            }

            foreach ($order->deliveries as $key => $delivery) {
                // 清理 bulk_outbound_order_delivery_temp_items
                $tempItems = BulkOutboundOrderDeliveryTempItem::query()->where('delivery_id', $delivery->id)->get();
                Helper::WriteLog('zipto_clear_bulkoutboundorder_box_data', "[backup-TempItem] ".\json_encode($tempItems));
                BulkOutboundOrderDeliveryTempItem::where('delivery_id', $delivery->id)->delete();

                // 清理 bulk_outbound_order_delivery_temp_boxes
                $tempBoxes = BulkOutboundOrderDeliveryTempBox::query()->where('delivery_id', $delivery->id)->get();
                Helper::WriteLog('zipto_clear_bulkoutboundorder_box_data', "[backup-TempBox] ".\json_encode($tempBoxes));
                BulkOutboundOrderDeliveryTempBox::where('delivery_id', $delivery->id)->delete();

                // 清理 bulk_outbound_order_delivery_box_items
                $boxes = BulkOutboundOrderDeliveryBox::query()->where('delivery_id', $delivery->id)->get();
                Helper::WriteLog('zipto_clear_bulkoutboundorder_box_data', "[backup-Box] ".\json_encode($boxes));

                foreach ($boxes as $key => $box) {
                    $items = BulkOutboundOrderDeliveryBoxItem::query()->where('box_id', $box->id)->get();
                    Helper::WriteLog('zipto_clear_bulkoutboundorder_box_data', "[backup-BoxItem] ".\json_encode($items));
                    BulkOutboundOrderDeliveryBoxItem::where('box_id', $box->id)->delete();
                }

                // 清理 bulk_outbound_order_delivery_boxes
                BulkOutboundOrderDeliveryBox::where('delivery_id', $delivery->id)->delete();
            }
            $this->info('清理完成');
        } catch (\Throwable $th) {
            Helper::WriteLog('zipto_clear_bulkoutboundorder_box_data', "[error] ".$th->getMessage());
            throw $th;
        }

        ini_set('memory_limit', '2048M');

    }
}
