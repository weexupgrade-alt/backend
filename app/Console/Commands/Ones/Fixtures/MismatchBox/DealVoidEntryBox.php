<?php

namespace App\Console\Commands\Ones\Fixtures\MismatchBox;

use App\BulkOutboundOrder;
use App\BulkStorageBoxMap;
use App\BulkWarehouseEntryBox;
use App\Helper;
use App\User;
use Illuminate\Console\Command;
use DB;
use Illuminate\Support\Facades\Redis;

class DealVoidEntryBox extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:fixtures:mismatch-box:deal-void-entry-box {--save=0} {--user=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '针对头程箱子没被勾选且不是disabled，但是储位箱子已被发走：把没勾选但没库存的头程箱子全部disable掉；把储位没发走的头程箱子全部去除order_id，使之可继续被勾选';

    public static $log = 'mismatchBox';

    public static $redisTable = 'mismatchBox';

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
        $log = static::$log;
        $redisKeyPre = 'DealVoidEntryBox|';
        $toSave = $this->option('save') === 'SaveSaveSave' ? true : false;
        $userId = $this->option('user');
        User::findOrFail($userId);
        $this->line('START . user=' . $userId . ' | toSave=' . (int)$toSave);
        $statData = ['voidSaved' => 0, 'reuseSaved' => 0];

        $sql = 'select bweb.id
from bulk_warehouse_entry_boxes bweb
left join bulk_warehouse_entries bwe on bweb.entry_id = bwe.id
left join bulk_storage_box_maps bsbm on bsbm.bulk_warehouse_entry_box_id =bweb.id
left join bulk_storage_boxes bsb on bsb.id = bsbm.bulk_storage_box_id
where bweb.order_id is null
and bwe.is_truck = true
and bwe.is_transport = true
and bwe.user_id =' . $userId . '
and bsb.deleted_at is not null
and bweb.state != \'disabled\';';
        $voidEntryBoxes = DB::select($sql);
        $this->line('voidEntryBoxes' . json_encode($voidEntryBoxes));
        $redisKey = $redisKeyPre . $userId . '|voidEntryBoxes';
        Redis::hset(static::$redisTable, $redisKey, json_encode($voidEntryBoxes));
        Helper::writeLog($log, $redisKey . '|' . json_encode($voidEntryBoxes));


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
and bwe.user_id=' . $userId . ';';
        $reuseEntryBoxes = DB::select($sql);
        $this->line('reuseEntryBoxes' . json_encode($reuseEntryBoxes));
        $redisKey = $redisKeyPre . $userId . '|reuseEntryBoxes';
        Redis::hset(static::$redisTable, $redisKey, json_encode($reuseEntryBoxes));
        Helper::writeLog($log, $redisKey . '|' . json_encode($reuseEntryBoxes));

        \DB::transaction(function () use ($toSave, $log, $redisKeyPre, $voidEntryBoxes, $reuseEntryBoxes, &$statData) {
            foreach ($voidEntryBoxes as $vEntryBox) {
                $vEntryBox = BulkWarehouseEntryBox::findOrFail($vEntryBox->id);
                $_msg = 'DealVoidEntryBox disable vEntryBox:' . $vEntryBox->id;
                $this->line($_msg);
                if ($toSave) {
                    Helper::writeLog($log, $_msg);
                    $vEntryBox->disable();
                    $statData['voidSaved']++;
                }
            }
            foreach ($reuseEntryBoxes as $rEntryBox) {
                $rEntryBox = BulkWarehouseEntryBox::findOrFail($rEntryBox->id);
                if ($rEntryBox->state !== 'checked') {
                    throw new \Exception('rEntryBox not checked.' . $rEntryBox->id);
                }

                $_msg = 'DealVoidEntryBox reuse rEntryBox:' . $rEntryBox->id;
                $this->line($_msg);
                if ($toSave) {
                    Helper::writeLog($log, $_msg);
                    $rEntryBox->order_id = null;
                    $rEntryBox->save();
                    $statData['reuseSaved']++;
                }
            }
        });

        $msg = 'END:' . json_encode($statData);
        $this->line($msg);
        Helper::writeLog($log, $msg);
    }
}
