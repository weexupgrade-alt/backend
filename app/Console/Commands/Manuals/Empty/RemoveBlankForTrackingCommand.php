<?php

namespace App\Console\Commands\Manuals\Empty;

use App\Helper;
use Illuminate\Console\Command;

class RemoveBlankForTrackingCommand extends Command
{
    protected $signature = 'manuals:empty:remove-blank-for-tracking';

    protected $description = '给 tracking 去掉空格'; //当前只处理 bulk_outbound_order_delivery_boxes 这个表

    public function handle()
    {
        \DB::table('bulk_outbound_order_delivery_boxes')
            ->where('tracking_no', 'like', '% %')
            ->chunkById(1000, function ($boxes) {
                foreach ($boxes as $box) {
                    $tracking = Helper::removeBlank($box->tracking_no);
                    Helper::writeLog('bulk_tracking_blank', "id:{$box->id} tracking_no:{$box->tracking_no} => {$tracking}");
                    \DB::table('bulk_outbound_order_delivery_boxes')
                        ->where('id', $box->id)
                        ->update(['tracking_no' => $tracking]);
                }
            });
    }
}
