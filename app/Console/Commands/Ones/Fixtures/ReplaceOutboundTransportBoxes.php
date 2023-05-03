<?php

namespace App\Console\Commands\Ones\Fixtures;

use App\BulkOutboundOrder;
use App\BulkStorageBoxMap;
use App\BulkWarehouseEntryBox;
use App\Helper;
use Illuminate\Console\Command;

class ReplaceOutboundTransportBoxes extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:fixtures:replace-outbound-transport-boxes  {--envIn=0} {--toSave=0}';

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
            'orderId'=>'B810012201060002', //
            'orderNumId'=>763, //和orderId必须匹配，防止环境错误
            'userId'=>81001,
            'originBoxes'=>[
                1504,
                1505,
                1506,
                1492,
                1493,
                1494,
                1495,
            ],
            'replaceBoxes'=>[  //
                1488,
                1489,
                1490,
                1508,
                1509,
                1510,
                1511,
            ],
        ];*/
        /*$productionData=[
            'toDisableBoxes' => true, //是否把替换下来的头程箱子置为弃用状态
            'orderId'=>'B823732112030002',
            'orderNumId'=>482560, //和orderId必须匹配，防止环境错误
            'userId'=>82373,
            'originBoxes'=>[
                316135,316136,316137,316138,316139,316140,316141,316142,316143,316144,316145,316146,316147,316148,316149,316150,316151,316152,316153,316154,316155,316156,
                312758,312759,312760,312761,312762,312763,312764,312765,312766,312767,312768,312769,312770,312771,312772,312773,312774,312775,312776,312777,312778,312779,312780,312781,312782,312643,312644,312645,312646,312647,312648,312649,312650,312651,315589,315590,315591,315592,315593,315594,315595,315596,315597,315598,315599,315600,315601,315602,315603,
            ],
            'replaceBoxes'=>[
                315155,315156,315157,315158,315159,315160,315161,315162,315163,315142,315143,315144,315145,315146,315147,315148,315149,315150,315151,315152,315153,315154,
                315840,315841,315842,315843,315844,315845,315846,315847,315848,315849,315850,315851,315852,315853,315854,315855,315856,315857,315858,315859,315860,315861,315862,315863,315864,315865,315866,315867,315868,315869,315870,315871,315872,315873,315874,315875,315876,315877,315878,315879,315880,315881,315882,315883,315884,315885,315886,315887,315888,
            ],
        ];*/
        $data = $this->option('envIn') === 'production' ? $productionData : $testData;
        $toSave = $this->option('toSave') === 'SaveSaveSave' ? true : false;
        if (count($data['replaceBoxes']) !== count(array_unique($data['replaceBoxes']))) {
            throw new \Exception('data replaceBoxes not unique.');
        }
        if (count($data['originBoxes']) !== count(array_unique($data['originBoxes']))) {
            throw new \Exception('data originBoxes not unique.');
        }
        if (!empty(array_intersect($data['replaceBoxes'], $data['originBoxes']))) {
            throw new \Exception('replaceBoxes and originBoxes has intersection.');
        }
        if (count($data['replaceBoxes']) !== count($data['originBoxes'])) {
            throw new \Exception('replaceBoxes count not equal to originBoxes count.');
        }

        \DB::transaction(function () use ($data, $toSave) {
            $order = BulkOutboundOrder::where('orderId', $data['orderId'])->first();
            $this->comment('START to deal with order:' . json_encode([$order->orderId, $order->user_id, $order->transport_meta]));
            Helper::writeLog('replaceOutboundTransportBoxes', 'START to deal with order:' . json_encode([$order->orderId, $order->user_id, $order->transport_meta]));
            if (!$order || (!$order->isState(BulkOutboundOrder::STATE_UNCHARGED) && !$order->isState(BulkOutboundOrder::STATE_CHARGING))) {
                throw new \Exception('order state not right.' . $order->id);
            }
            if ($order->id !== $data['orderNumId']) {
                throw new \Exception('order numeric ID not matched.' . $order->id);
            }
            if ($order->user_id !== $data['userId']) {
                throw new \Exception('order userId not right.' . $order->user_id);
            }
            if (empty($order->transport_meta) || !$order->is_transport) {
                throw new \Exception('order is not transport.');
            }

            $replaceBoxes = [];
            foreach ($data['replaceBoxes'] as $_bid) { //保证顺序
                $query = BulkWarehouseEntryBox::query()->with('entry')->with('items')->with('items.commodity')
                    ->where('id', $_bid);
                $replaceBoxes[] = $query->first();
            }
            foreach ($replaceBoxes as $_b) {
                Helper::writeLog('replaceOutboundTransportBoxes', 'REPLACE BOX get|' . $_b->id);
            }

            $oldTransportMeta = $order->transport_meta[0]; //TODO 目前只替换第一个delivery,后面有需要再改代码
            $newTransportMeta = $oldTransportMeta;
            $newTransportMeta['boxes'] = [];
            $originBoxes = [];
            $oldBoxesIds = [];
            foreach ($oldTransportMeta['boxes'] as $_box) {
                $oldBoxesIds[] = $_box['box_id'];
                $search = array_search($_box['box_id'], $data['originBoxes']);
                if ($search !== false) {
                    $originBoxes[$search] = $_box;
                } else {
                    $newTransportMeta['boxes'][] = $_box;
                }
            }
            ksort($originBoxes);
            Helper::writeLog('replaceOutboundTransportBoxes', '$originBoxes build|' . json_encode($originBoxes));
            if (!empty(array_intersect($data['replaceBoxes'], $oldBoxesIds))) {
                throw new \Exception('replaceBoxes and oldBoxesIds has intersection.');
            }
            if (count(array_intersect($data['originBoxes'], $oldBoxesIds)) !== count($data['originBoxes'])) {
                throw new \Exception('target originBoxes not all in oldBoxesIds.');
            }

            for ($i = 0; $i < count($originBoxes); $i++) {
                $oldBox = $originBoxes[$i];
                $_rpBoxOrig = $replaceBoxes[$i]->toArray();
                //Helper::writeLog('replaceOutboundTransportBoxes', 'start re BOX old | '. json_encode($oldBox));
                //Helper::writeLog('replaceOutboundTransportBoxes', 'start re BOX new | '.$_rpBoxOrig['id']);

                $replaceBox = ['items' => []]; //TODO 目前只做一个items的box，以后有多个要改代码
                $replaceBox['items'][] = [
                    'id' =>  $_rpBoxOrig['items'][0]['id'],
                    'SKU' =>  $_rpBoxOrig['items'][0]['commodity']['SKU'],
                    'count' =>  $_rpBoxOrig['items'][0]['count'],
                    'barCode' =>  $_rpBoxOrig['items'][0]['commodity']['barCode'],
                    'commodity_id' =>  $_rpBoxOrig['items'][0]['commodity_id'],
                ];
                $replaceBox['box_id'] = (string)$_rpBoxOrig['id']; //因为前端传过来是string
                $replaceBox['entryId'] = $_rpBoxOrig['entry']['entryId'];
                $replaceBox['boxIndex'] = (string)$_rpBoxOrig['boxId'];

                $itemsDiff = array_diff_assoc($replaceBox['items'][0], $oldBox['items'][0]);
                if (count($itemsDiff) > 1 || (count($itemsDiff) == 1 && false === key_exists('id', $itemsDiff))) {
                    //只允许id不一样
                    throw new \Exception('items diff wrong| ' . json_encode($itemsDiff) . ' | replaceBox ' . $replaceBox['box_id'] . ' | oldBox ' . $oldBox['box_id']);
                }
                if ($replaceBox['entryId'] !== $oldBox['entryId']) {
                    //throw new \Exception('box diff wrong| '.json_encode($replaceBox).''.json_encode($oldBox));
                }
                if (count($replaceBox['items']) !== count($oldBox['items'])) {
                    throw new \Exception('items count not equal| ' . count($replaceBox['items']));
                }

                Helper::writeLog('replaceOutboundTransportBoxes', 'REPLACING BOX old | ' . json_encode($oldBox));
                Helper::writeLog('replaceOutboundTransportBoxes', 'REPLACING BOX new | ' . json_encode($replaceBox));

                $this->_checkReplaceBox($replaceBoxes[$i], $order);

                if ($data['toDisableBoxes'] === true) {
                    if ($replaceBox['box_id'] != $oldBox['box_id']) { //没有实际替换的就不必弃用
                        BulkWarehouseEntryBox::findOrFail($oldBox['box_id'])->disable();
                    }
                }
                $newTransportMeta['boxes'][] = $replaceBox;
            }

            $this->_checkResult($oldTransportMeta, $newTransportMeta);

            $tmpMeta = $order->transport_meta;
            $tmpMeta[0] = $newTransportMeta;
            $order->transport_meta = $tmpMeta;
            $this->comment('END to deal with order:' . json_encode($order->transport_meta));
            Helper::writeLog('replaceOutboundTransportBoxes', 'END to deal with order:' . json_encode($order->transport_meta));

            if (true !== $toSave) {
                throw new \Exception('End but No Save.');
            }
            $order->save();
            Helper::writeLog('replaceOutboundTransportBoxes', 'REALLY SAVED!');
        });
    }

    private function _checkReplaceBox(BulkWarehouseEntryBox $box, BulkOutboundOrder $order)
    {
        //对boxes做各种验证，是否可用，
        if ($box->state !== 'checked') {
            throw new \Exception('entry box stat wrong.' . $box->state);
        }
        //if(!is_null($box->order_id) && $box->order_id!=$order->id) throw new \Exception('entry box used by order.'.$box->order_id);
        if (!is_null($box->order_id)) {
            throw new \Exception('entry box used by order.' . $box->order_id);
        }
        $boxMaps = $box->hasMany(BulkStorageBoxMap::class, 'bulk_warehouse_entry_box_id')->get();
        if ($boxMaps->count() !== 1) {
            throw new \Exception('entry boxMap count not equal to 1' . $box->id);
        }

        //是否有储位，等等
        $stBox = $boxMaps->first()->storageBox;
        if (!$stBox) {
            throw new \Exception('storage box not exists.' . $box->id);
        }
        //if($stBox->boxMap->count()!==1) throw new \Exception('storage box map count not equal to 1.'.$stBox->id);
        if (
            ($stBox->container->type !== 'transport_box' && $stBox->container->type !== 'transport_truck')
            || $stBox->container->source !== 'bulk_warehouse_entry'
        ) {
            throw new \Exception('storage box container value failed.' . json_encode($stBox->container));
        }

        //对储位箱子的items做各种验证, mounted count
        $entryItem = $box->items[0]; //TODO 现在是只管单个item的头程箱子
        //这里验证item的数量是很宽松的，因为没有考虑如果有多个头程箱子都消耗同一个储位箱子的情况
        $storageItemCount = 0;
        for ($i = 0; $i < $stBox->items->count(); $i++) {
            $stItem = $stBox->items[$i];
            if ($stItem->commodity_id === $entryItem->commodity_id) {
                $storageItemCount += $stItem->mounted_count;
            }
        }
        if ($storageItemCount < $entryItem->mounted_count) {
            throw new \Exception('storage item count not enough | stBox=' . $stBox->id);
        }

        //Helper::writeLog('replaceOutboundTransportBoxes', 'REPLACING storage | '.json_encode($stBox));
    }

    private function _checkResult($oldTrans, $newTrans)
    {
        //检查老的头程箱子们一共有多少商品，新的是不是都对上了
        $oldItems = [];
        foreach ($oldTrans['boxes'] as $_b) {
            foreach ($_b['items'] as $_item) {
                if (!isset($oldItems[$_item['barCode']])) {
                    $oldItems[$_item['barCode']] = 0;
                }
                $oldItems[$_item['barCode']] += $_item['count'];
            }
        }
        ksort($oldItems);
        Helper::writeLog('replaceOutboundTransportBoxes', 'result old items | ' . json_encode($oldItems));

        $newItems = [];
        foreach ($newTrans['boxes'] as $_b) {
            foreach ($_b['items'] as $_item) {
                if (!isset($newItems[$_item['barCode']])) {
                    $newItems[$_item['barCode']] = 0;
                }
                $newItems[$_item['barCode']] += $_item['count'];
            }
        }
        ksort($newItems);
        Helper::writeLog('replaceOutboundTransportBoxes', 'result new items | ' . json_encode($newItems));

        /*if(!empty($diff = array_diff($oldItems, $newItems))) {
            throw new \Exception('result old items diff with new items.'.json_encode($diff));
        }*/
        if (count($oldItems) !== count($newItems)) {
            throw new \Exception('result old items count not equal to new.');
        }
        foreach ($oldItems as $_okey => $_old) {
            if (!isset($newItems[$_okey])) {
                throw new \Exception('result old items not exists in new |' . $_okey);
            }
            if ($_old !== $newItems[$_okey]) {
                throw new \Exception('result old items count equal to new |' . $_okey);
            }
        }
    }
}
