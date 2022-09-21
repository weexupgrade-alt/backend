<?php

namespace App\Console\Commands\MismatchBox;

use App\BulkOutboundOrder;
use App\BulkStorageBoxMap;
use App\BulkWarehouseEntryBox;
use App\Helper;
use Illuminate\Console\Command;
use DB;

class DealVoidEntryBox extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'fixtures:MismatchBox-DealVoidEntryBox {--toSave=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '针对头程箱子没被勾选且不是disabled，但是储位箱子已被发走：把没勾选但没库存的头程箱子全部disable掉；把储位没发走的头程箱子全部去除order_id，使之可继续被勾选';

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
        $log = 'mismatchBox';
        $redisKeyPre = 'mismatchBox';
        $toSave = $this->option('toSave') === 'SaveSaveSave' ? true : false;

        $userId = 82646;
        $sql = 'select bweb.id
from bulk_warehouse_entry_boxes bweb
left join bulk_warehouse_entries bwe on bweb.entry_id = bwe.id
left join bulk_storage_box_maps bsbm on bsbm.bulk_warehouse_entry_box_id =bweb.id
left join bulk_storage_boxes bsb on bsb.id = bsbm.bulk_storage_box_id
where bweb.order_id is null
and bwe.is_truck = true
and bwe.is_transport = true
and bwe.user_id ='.$userId.'
and bsb.deleted_at is not null
and bweb.state != \'disabled\';';
        $voidEntryBoxes = DB::select($sql);

        //TODO 看看是不是下面这个sql？不是的话就要改咯
        $sql = 'select bweb.id
from bulk_warehouse_entry_boxes bweb
left join bulk_warehouse_entries bwe on bweb.entry_id = bwe.id
left join bulk_outbound_orders boo on bweb.order_id is not null and bweb.order_id = boo.id
left join bulk_storage_box_maps bsbm on bsbm.bulk_warehouse_entry_box_id =bweb.id
left join bulk_storage_boxes bsb on bsb.id = bsbm.bulk_storage_box_id
where bweb.order_id is not null
and boo.state =\'finished\'
and bwe.is_truck = true
and bwe.is_transport = true
and bsb.deleted_at is null
and bweb.state != \'disabled\'
and bwe.user_id='.$userId.';';
        $reuseEntryBoxes = DB::select($sql);;

        \DB::transaction(function () use ($toSave, $log, $redisKeyPre, $voidEntryBoxes, $reuseEntryBoxes) {
            foreach ($voidEntryBoxes as $vEntryBox) {
                $vEntryBox = BulkWarehouseEntryBox::findOrFail($vEntryBox);
                $_msg = 'DealVoidEntryBox disable vEntryBox:'.$vEntryBox->id;
                $this->line($_msg);
                if ($toSave) {
                    Helper::writeLog($log, $_msg);
                    $vEntryBox->disable();
                }

            }
            foreach ($reuseEntryBoxes as $rEntryBox) {
                $rEntryBox = BulkWarehouseEntryBox::findOrFail($rEntryBox);
                if ($rEntryBox->state !== 'checked') throw new \Exception('rEntryBox not checked.'.$rEntryBox->id);

                $_msg = 'DealVoidEntryBox reuse rEntryBox:'.$rEntryBox->id;
                $this->line($_msg);
                if ($toSave) {
                    Helper::writeLog($log, $_msg);
                    $rEntryBox->order_id = null;
                    $rEntryBox->save();
                }
            }
        });

    }
}
