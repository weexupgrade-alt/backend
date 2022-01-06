<?php

namespace App\Console\Commands\Fixtures;

use App\BulkOutboundOrder;
use App\BulkStorageBoxItem;
use App\BulkStorageBoxMap;
use App\BulkWarehouseEntryBox;
use App\Helper;
use Illuminate\Console\Command;
use DB;
use function AlibabaCloud\Client\json;

class ReplaceOutboundTransportBoxes extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'fixtures:replace-outbound-transport-boxes  {--envIn=0} ';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '替换掉大宗发货订单里面勾选的头程箱子, 同时可能会把被替换的箱子弃用';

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
        /*$testData=[
            'toDisableBoxes' => true, //是否把替换下来的头程箱子置为弃用状态
            'orderId'=>'B810012201050001', //
            'userId'=>81001, //和orderId必须匹配，这样可以防止环境输错
            'replaceBoxes'=>[  //
                1479,
                1480,
                1481,
            ],
        ];
        $productionData=[
            'toDisableBoxes' => true, //是否把替换下来的头程箱子置为弃用状态
            'orderId'=>'B823732110280003',
            'userId'=>82373, //和orderId必须匹配，这样可以防止环境输错
            'replaceBoxes'=>[
                314350,
                314327,
                314338,
                314339,
                314340,
                314341,
                314342,
                314343,
                314344,
                314345,
                314346,
                314347,
                314348,
                314349
            ],
        ];*/
        $data = $this->option('envIn') === 'production' ? $productionData : $testData;


        \DB::transaction(function () use ($data) {
            $order = BulkOutboundOrder::where('orderId', $data['orderId'])->first();
            $this->comment('START to deal with order:'.json_encode([$order->orderId, $order->user_id, $order->transport_meta]));
            Helper::writeLog('debug', 'START to deal with order:'.json_encode([$order->orderId, $order->user_id, $order->transport_meta]));
            if (!$order || (!$order->isState(BulkOutboundOrder::STATE_UNCHARGED) && !$order->isState(BulkOutboundOrder::STATE_CHARGING))) {
                throw new \Exception('order state not right.'.$order->id);
            }
            if ($order->user_id !== $data['userId']) {
                throw new \Exception('order userId not right.'.$order->user_id);
            }
            if(empty($order->transport_meta) || !$order->is_transport) {
                throw new \Exception('order is not transport.');
            }

            $oldTransportMeta = $order->transport_meta[0]; //TODO 目前只替换第一个delivery,后面有需要再改代码

            $replaceBoxes = [];
            foreach($data['replaceBoxes'] as $_bid) { //保证顺序
                $query = BulkWarehouseEntryBox::query()->with('entry')->with('items')->with('items.commodity')
                    ->where('id', $_bid);
                $replaceBoxes[] = $query->first();
            }

            foreach($replaceBoxes as $_b) {
                Helper::writeLog('debug', 'REPLACE BOX get|'. $_b->id);
            }
            if(count($replaceBoxes) !== count($oldTransportMeta['boxes'])) {
                throw new \Exception('$replaceBoxes not equal to $oldTransportMeta count.'.count($oldTransportMeta['boxes']));
            }

            $newTransportMeta = $oldTransportMeta;
            $newTransportMeta['boxes'] = [];
            for($i=0;$i<count($oldTransportMeta['boxes']);$i++) {
                $_rpBoxOrig = $replaceBoxes[$i]->toArray();
                $oldBox = $oldTransportMeta['boxes'][$i];
                Helper::writeLog('debug', 'start re BOX old | '. json_encode($oldBox));
                Helper::writeLog('debug', 'start re BOX new | '.$_rpBoxOrig['id']);

                $replaceBox = ['items'=>[]]; //TODO 目前只做一个items的box，以后有多个要改代码
                $replaceBox['items'][]=[
                    'id'=>  $_rpBoxOrig['items'][0]['id'],
                    'SKU'=>  $_rpBoxOrig['items'][0]['commodity']['SKU'],
                    'count'=>  $_rpBoxOrig['items'][0]['count'],
                    'barCode'=>  $_rpBoxOrig['items'][0]['commodity']['barCode'],
                    'commodity_id'=>  $_rpBoxOrig['items'][0]['commodity_id'],
                ];
                $replaceBox['box_id'] = (string)$_rpBoxOrig['id']; //因为前端传过来是string
                $replaceBox['entryId'] = $_rpBoxOrig['entry']['entryId'];
                $replaceBox['boxIndex'] = (string)$_rpBoxOrig['boxId'];

                $itemsDiff = array_diff_assoc($replaceBox['items'][0], $oldBox['items'][0]);
                if(count($itemsDiff)>1 || (count($itemsDiff)==1 && false === key_exists('id', $itemsDiff))) {
                    //只允许id不一样
                    throw new \Exception('items diff wrong| '.json_encode($itemsDiff));
                }
                if($replaceBox['entryId']!==$oldBox['entryId']) {
                    throw new \Exception('box diff wrong| '.json_encode($replaceBox).''.json_encode($oldBox));
                }
                if(count($replaceBox['items']) !== count($oldBox['items'])) {
                    throw new \Exception('items count not equal| '.count($replaceBox['items']));
                }

                Helper::writeLog('debug', 'REPLACING BOX old | '. json_encode($oldBox));
                Helper::writeLog('debug', 'REPLACING BOX new | '.json_encode($replaceBox));

                $this->_checkReplaceBox($replaceBoxes[$i], $order);

                if($data['toDisableBoxes']===true) {
                    if($replaceBox['box_id'] != $oldBox['box_id']) { //没有实际替换的就不必弃用
                        BulkWarehouseEntryBox::findOrFail($oldBox['box_id'])->disable();
                    }
                }
                $newTransportMeta['boxes'][$i]=$replaceBox;
            }

            $tmpMeta = $order->transport_meta;
            $tmpMeta[0] = $newTransportMeta;
            $order->transport_meta = $tmpMeta;
            $order->save();

            $this->comment('END to deal with order:'.json_encode($order->transport_meta));
            Helper::writeLog('debug', 'END to deal with order:'.json_encode($order->transport_meta));
        });
    }

    private function _checkReplaceBox(BulkWarehouseEntryBox $box, BulkOutboundOrder $order) {
        //对boxes做各种验证，是否可用，
        if($box->state!=='checked') throw new \Exception('entry box stat wrong.'.$box->state);
        if(!is_null($box->order_id) && $box->order_id!=$order->id) throw new \Exception('entry box used by order.'.$box->order_id);
        $boxMaps = $box->hasMany(BulkStorageBoxMap::class, 'bulk_warehouse_entry_box_id')->get();
        if($boxMaps->count()!== 1) throw new \Exception('entry boxMap count not equal to 1'.$box->id);

        //是否有储位，等等
        $stBox = $boxMaps->first()->storageBox;
        if(!$stBox) throw new \Exception('storage box not exists.'.$box->id);
        if($stBox->boxMap->count()!==1) throw new \Exception('storage box map count not equal to 1.'.$stBox->boxMap->id);
        if($stBox->container->type!=='transport_box' || $stBox->container->source!=='bulk_warehouse_entry') {
            throw new \Exception('storage box container value failed.'.json_encode($stBox->container));
        }

        //对储位箱子的items做各种验证, mounted count
        if($stBox->items->count() !== $box->items->count()) throw new \Exception('storage box items count not equal to entry box items.'.$stBox->items->count());
        for($i=0; $i<$stBox->items->count(); $i++) {
            $stItem = $stBox->items[$i];
            $entryItem = $box->items[$i];
            if($stItem->mounted_count !== $stItem->count || $stItem->mounted_count !== $entryItem->count) {
                throw new \Exception('storage box items mounted_count not equal to count or entry box items count.'.$stItem->mounted_count);
            }
            if($stItem->commodity_id!==$entryItem->commodity_id) {
                throw new \Exception('storage box items com id not equal to entry'.$stItem->commodity_id);
            }
        }

        Helper::writeLog('debug', 'REPLACING storage | '.json_encode($stBox));
    }
}
