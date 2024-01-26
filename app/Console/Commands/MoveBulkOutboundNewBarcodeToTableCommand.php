<?php

namespace App\Console\Commands;

use App\BulkOutboundOrder;
use App\BulkOutboundOrderDeliveryItem;
use App\Models\BulkOutboundOrderDeliveryItemNewBarcode;
use Illuminate\Console\Command;

class MoveBulkOutboundNewBarcodeToTableCommand extends Command
{
    protected $signature = 'move:bulk-outbound-new-barcode-to-table';

    protected $description = '把 bulk_outbound_order_delivery_items 的 new_barcode 字段移到 bulk_outbound_order_delivery_item_new_barcodes 表中';

    public function handle(): void
    {
        $this->info('开始迁移');
        $this->info('开始迁移 bulk_outbound_order_delivery_items 表');
        BulkOutboundOrderDeliveryItem::whereNotNull('new_barcode')->chunkById(1000, function ($items) {
            foreach ($items as $item) {
                if ($item->new_barcode) {
                    $newItem = new BulkOutboundOrderDeliveryItemNewBarcode([
                        'item_id' => $item->id,
                        'count' => $item['count'],
                        'new_barcode' => $item->new_barcode,
                    ]);
                    $newItem->save();
                }
            }
        });
        $this->info('迁移完成');
    }
}
