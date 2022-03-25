<?php

namespace App\Console\Commands\Charge20_Init;

use App\BulkOutboundOrder;
use App\BulkStorageBoxMap;
use App\BulkWarehouseEntry;
use App\BulkWarehouseEntryBox;
use App\BulkWarehouseStorage;
use App\Exceptions\InventoryException;
use App\Helper;
use App\Services\BusinessEvents\BusinessEventsContainer;
use Illuminate\Console\Command;
use Carbon\Carbon;
use Exception;
use LogicException;

class RecoverBulkWarehouseEntry extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'recover:bulk-warehouse-entry {--user_id=""}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '处理大宗转运卡车头程已拆分的储位及箱子数据';

    private $logfile = "recover_bulk_warehouse_entry";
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
     * Execute the console command
     *
     *
     * @return mixed
     */
    public function handle()
    {
        set_time_limit(0);


        $user_id = $this->option('user_id');
        if (!$user_id){
            dd("没有传入 user_id ");
        }

        Helper::WriteLog($this->logfile, "开始处理大宗转运头程数据 {$user_id}");
        \DB::transaction(function () use ($user_id) {

            //查找大宗头程（bulk_warehouse_entries） is_truck && is_transport等于true并且状态为finish的入库单
            $entries = BulkWarehouseEntry::where(['is_truck' => true, 'is_transport' => true, 'state' => 'on_shelves'])
                ->where('id', $user_id)
                ->orderBy('id', 'asc')
                ->get();

            foreach ($entries as $entry) {

                $boxes = $entry->boxes;

                //判断头程下的箱子是否出库，如果已经全部出库（或者全部禁用），有则不处理跳过。
                $boxState = $this->checkEntryBoxState($boxes);


                if ($boxState == true) {
                    continue;
                }

                //根据头程号查找历史分配的储位及箱子，删除箱子并释放储位(通知dispatch-service)
                $this->deleteOldStorageBox($boxes);

                //将当前头程的箱子按照新仓租的逻辑重新上架(调用上架逻辑代码)
                $this->putAway($boxes, $entry->warehouse_id);

                /**
                 * 检查头程箱子状态
                 * 已禁用（state = disabled 储位里对应的箱子（bulk_storage_boxes）及产品（bulk_storage_box_items）软删除
                   orderId 有值根据orderId查找出库单，如果出库单已经出库，储位里对应的箱子（bulk_storage_boxes）及产品（bulk_storage_box_items）软删除，
                 */
                foreach ($boxes as $box) {
                    $boxId = null;
                    if ($box->state == BulkWarehouseEntryBox::STATE_DISABLED) {
                        $boxId = $box->id;
                    }


                    if ($box->order_id) {
                        $order =  BulkOutboundOrder::find($box->order_id);
                        if ($order->state == BulkOutboundOrder::STATE_FINISHED) {
                            $boxId = $box->id;
                        }
                    }

                    $boxMaps = BulkStorageBoxMap::where('bulk_warehouse_entry_box_id', $boxId)->get();

                    foreach ($boxMaps as $map) {
                        $storageBox = $map->storageBox; //获取关联的storageBox
                        $storageBoxItems = $storageBox->items; //获取关联的storageBoxItem
                        //删除storageBox
                        $storageBox->delete();
                        //删除storageBoxItems
                        foreach ($storageBoxItems as $item) {
                            $item->delete();
                        }
                    }
                }
            }
        });

        Helper::WriteLog($this->logfile, "处理完成");
    }





    public function putAway($boxes, $warehouseId)
    {
        //通过dispatch-service获取可用储位
        $service = app('dispatch_service');
        $bulkStorage = $service->getBulkStorage($warehouseId,  BulkWarehouseStorage::TYPE_TRANSPORT_TRUCK);
        $bulkStorageIds = array_column($bulkStorage, 'container_id');
        if (empty($bulkStorage)) {
            throw new InventoryException('没有可用储位');
        }


        $container = BulkWarehouseStorage::query()
            ->where('warehouse_id', $warehouseId)
            ->where('type', BulkWarehouseStorage::TYPE_TRANSPORT_TRUCK)
            ->whereNull('user_id')
            ->whereIn('container_id', $bulkStorageIds)
            ->orderBy('numeric_container_id', 'asc')
            ->first();


        foreach ($boxes as $box) {
            $storageBox = $container->storageBoxes()->create([
                'tracking_no' => 'bulk_warehouse_entry-' . $box->entry->entryId,
            ]);


            $storageBox->boxMap()->create(
                ['bulk_warehouse_entry_box_id' => $box->id],
            );

            $boxItems = $box->items->toArray();
            foreach ($boxItems as $boxItem) {
                $storageBox->items()->create([
                    'commodity_id' => $boxItem['commodity_id'],
                    'commodity_type' => BulkCommodity::class,
                    'mounted_count' => $boxItem['count'],
                    'count' => $boxItem['count'],
                    'put_on_at' => $box->entry->updated_at->toDateTimeString()
                ]);
            }
        }


        $container->tryHold($box->entry->user_id, BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY);
        Helper::WriteLog($this->logfile, "新分配的储位:" . $container->id);
    }


    /**
     * 清理历史储位相关数据并释放储位
     *
     * @param [type] $boxes
     * @return void
     */
    private function deleteOldStorageBox($boxes)
    {
        $releaseContainer = [];
        $deleteStorageBox = [];
        $deleteStorageBoxItems = [];
        $deleteMaps = [];
        foreach ($boxes as $box) {

            $boxMaps = BulkStorageBoxMap::where('bulk_warehouse_entry_box_id', $box->id)->get();

            if ($boxMaps) {
                foreach ($boxMaps as $map) {
                    $storageBox = $map->storageBox; //获取关联的storageBox
                    $storageBoxItems = $storageBox->items; //获取关联的storageBoxItem
                    $container = $storageBox->container; //获取关联的储位
                    $currentHistory = $container->currentHistory; //获取currentHistory

                    $deleteStorageBox[] = $storageBox->id;
                    //删除storageBox
                    $storageBox->delete();

                    //删除storageBoxItems
                    foreach ($storageBoxItems as $item) {
                        $deleteStorageBoxItems[] = $item->id;
                        $item->delete();
                    }

                    //释放储位
                    $container->user_id = null;
                    $container->source = null;
                    $container->save();
                    $releaseContainer[] = $container->id; //临时储存要释放的储位id

                    //释放currentHistory
                    $currentHistory->released_at = Carbon::now();
                    $currentHistory->save();

                    $deleteMaps[] = $map->id;
                    $map->delete(); //删除map关联关系
                }


            }
        }

        $releaseContainer = array_unique($releaseContainer);
        $logdata = [
            'releaseContainer' => $releaseContainer,
            'deleteStorageBox' => $deleteStorageBox,
            'deleteStorageBoxItems' => $deleteStorageBoxItems,
            'deleteMaps' => $deleteMaps,
        ];

        Helper::WriteLog($this->logfile, "删除的数据:" .json_encode($logdata));


        if (!empty($releaseContainer)) {
            foreach ($releaseContainer as $containerId) {
                $data = [
                    'id' => $containerId,
                ];
                BusinessEventsContainer::addBulkReleases($data);
                //通知dispatch service释放储位
                $service = app('dispatch_service');
                $service->bulkStorageTouch($containerId);
            }
        }
    }
    /**
     * 判断头程箱子是否已经全部出库或者禁用
     *
     * @param [type] $boxes
     * @return void
     */
    private function checkEntryBoxState($boxes)
    {
        $state = true;

        foreach ($boxes as $box) {

            //箱子已经禁用 跳过判断下一个箱子
            if ($box->state == BulkWarehouseEntryBox::STATE_DISABLED) {
                continue;
            }

            //没有订单id表示未出库
            if (!$box->order_id) {
                $state = false;
            } else {
                //有订单id 还要查看出库单是否已经实际出库。
                $order =  BulkOutboundOrder::find($box->order_id);
                if ($order->state != BulkOutboundOrder::STATE_FINISHED) {
                    $state = false;
                }
            }
        }

        return $state;
    }
}
