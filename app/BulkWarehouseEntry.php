<?php

namespace App;

use App\Exceptions\LogicException;
use App\Observers\UserDisableObserver;
use App\Services\Charge\Manager\BulkWarehouseEntry\ThirdParty\UnloadingPartlyManager;
use App\Services\CommodityMerge\Observers\CommodityMergeBuCreatedObserver;
use App\Services\DataType\Observers\CreateDataTypeObserver;
use App\Services\DataType\Scopes\DataTypeScope;
use App\Services\Inventory\AssignWarehouse;
use App\Services\Inventory\Manager\BulkWarehouseEntryManager;
use App\Services\Inventory\Manager\WarehouseEntryManager;
use App\Traits\CurrencyStorage;
use App\Traits\HasSnowflakePrimary;
use App\Traits\HasStateTable;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use OwenIt\Auditing\Contracts\Auditable;
use Illuminate\Support\Facades\DB;

/**
 * @property int $arrived_truck_count
 * @property Collection $boxes
 * @property bool $is_truck
 */
class BulkWarehouseEntry extends WarehouseEntry implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use HasStateTable;
    use AssignWarehouse;
    use CurrencyStorage;

    public $arrivedTruckCount; // 卡车实到卡板数量

    protected $table = 'v2_warehouse_entries';

    protected $casts = [
        'state_table' => 'array',
    ];

    protected static function orderIdPrefix()
    {
        return 'BA';
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function chargeDetails()
    {
        return $this->morphMany(ChargeDetail::class, 'chargeable');
    }

    public function boxes()
    {
        return $this->hasMany(BulkWarehouseEntryBox::class, 'entry_id')->orderBy('id', 'asc');
    }

    public function items()
    {
        return $this->hasManyThrough(BulkWarehouseEntryBoxItem::class, BulkWarehouseEntryBox::class, 'entry_id', 'box_id');
    }

    protected static function commodityQuery()
    {
        return BulkCommodity::query();
    }

    /**
     * 获取首次上架时间
     * @return void
     */
    public function getFirstPutOnTime($id)
    {
        $info = BulkWarehousesPutStorageBatch::query()->where("source", "bulk_warehouse_entry")
            ->where("source_id", $id)
            ->orderBy("put_at", "asc")
            ->first();
        if ($info) {
            return $info->put_at;
        } else {
            return null;
        }
    }

    public static function getFirstPutOnTimeBatch($entries)
    {
        $entries_ids = $entries->pluck('id')->toArray();

        $batch = BulkWarehousesPutStorageBatch::whereIn('source_id', $entries_ids)->where('source', 'bulk_warehouse_entry')
            ->orderBy('put_at')->get()->groupBy('source_id')->toArray();
        foreach ($entries as $entry) {
            if (isset($batch[$entry->id])) {
                $entry->put_on_at = $batch[$entry->id][0]['put_at'];
            }
        }
        return $entries;
    }


    // 将头程中的货物，根据实到的箱数arrivedTruckCount，平均分配
    public function averageItemsToBoxes($boxItems, $arrivedTruckCount, $isTransport)
    {
        $tempResult = $this->mapBoxesByPrimaryId($boxItems, true);
        $warehouseBoxes = [];

        //如果是转运，则储位箱数要与头程一致，不在拆分
        if ($isTransport) {
            foreach ($tempResult['boxMap'] as $box) {
                $warehouseBoxes[] = $this->buildBulkWarehouseBox($box, true, $isTransport);
            }

            return $warehouseBoxes;
        }


        $itemCollect = $tempResult['boxMap'];
        $planTotalItemsCount = $tempResult['totalCount'];

        // 货物按照卡板平均分配
        if ($planTotalItemsCount < $arrivedTruckCount) {
            // 卡车批次货物总数不能比卡板数小，否则不够分
            throw new LogicException("Items total count must greater than arrived count.");
        }

        $arrivedItemsCountPerBox = ceil($planTotalItemsCount / $arrivedTruckCount);
        $tempBoxItemMap = [];
        $boxLoopKey = 0;

        foreach ($itemCollect as $boxPrimaryId => $box) {
            foreach ($box['items'] as $commodityId => $commodityCount) {
                $itemsLeftCount = $commodityCount;

                while ($itemsLeftCount > 0) {
                    if (!isset($tempBoxItemMap[$boxLoopKey])) {
                        $tempBoxItemMap[$boxLoopKey]['items'] = [$commodityId => 0];
                        $tempBoxItemMap[$boxLoopKey]['entryBoxIds'] = [];
                    }
                    if (!isset($tempBoxItemMap[$boxLoopKey]['items'][$commodityId])) {
                        $tempBoxItemMap[$boxLoopKey]['items'][$commodityId] = 0;
                    }
                    // 构造出来被装填的箱子剩余可用空间
                    $boxSpaceLeft = $arrivedItemsCountPerBox - collect($tempBoxItemMap[$boxLoopKey]['items'])->sum();

                    if (!in_array($boxPrimaryId, $tempBoxItemMap[$boxLoopKey]['entryBoxIds'])) {
                        $tempBoxItemMap[$boxLoopKey]['entryBoxIds'][] = $boxPrimaryId;
                    }

                    if ($itemsLeftCount >= $boxSpaceLeft) {
                        // 还未分配的可用货物数 大于等于 箱子剩余可用空间，则将该箱子装满，箱子ID自增
                        $itemsLeftCount -= $boxSpaceLeft;
                        $tempBoxItemMap[$boxLoopKey]['items'][$commodityId] += $boxSpaceLeft;
                        ++$boxLoopKey;
                    } else {
                        // 还未分配的可用货物数 小于 箱子剩余可用空间，则将剩余货物全部放入该箱
                        $tempBoxItemMap[$boxLoopKey]['items'][$commodityId] += $itemsLeftCount;
                        $itemsLeftCount = 0;
                    }
                }
            }
        }

        Helper::writeLog('debug', json_encode($tempBoxItemMap));

        foreach ($tempBoxItemMap as $boxItems) {
            $warehouseBoxes[] = $this->buildBulkWarehouseBox($boxItems, true, $isTransport);
        }
        return $warehouseBoxes;
    }

    // 将转运的头程中的分箱转化为放置进储位的分箱
    public function transportItemsToBoxes($boxItems, $isTransport)
    {
        $tempBoxes = $this->mapBoxesByPrimaryId($boxItems);
        $warehouseBoxes = [];

        foreach ($tempBoxes as $box) {
            $warehouseBoxes[] = $this->buildBulkWarehouseBox($box, false, $isTransport);
        }

        return $warehouseBoxes;
    }

    // 大宗头程入库前分箱
    public function transformToStorageBoxes($boxItems, $isTruck, $arrivedTruckCount, $isTransport)
    {
        // 卡车批次，无论是否转运，都按照头程的货物总数平均分配到批次内，一个批次 = 一个箱子 = 一个储位
        if ($isTruck) {
            return $this->averageItemsToBoxes($boxItems, $arrivedTruckCount, $isTransport);
        }

        // 普通头程，无论是否转运，都以头程中的箱子为储位中的箱子
        return $this->transportItemsToBoxes($boxItems, $isTransport);
    }

    // 使用产品和数量构造储位箱子对象
    private function buildBulkWarehouseBox($box, $isTruck, $isTransport): BulkWarehouseBox
    {
        $barcodes = [];
        foreach ($box['items'] as $commodityId => $count) {
            $barcodes[] = [
                'barcode' => BulkCommodity::find($commodityId)->barCode,
                'count' => $count
            ];
        }

        if (!$barcodes) {
            throw new LogicException(__("exceptions.barcode-required"));
        }

        $buildBox = BulkWarehouseBox::putAwayBuild(
            $barcodes,
            $this->warehouse_id,
            BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY,
            null,
            $isTruck,
            $isTransport
        );

        $buildBox->setMeta('entryId', $this->entryId);
        // TODO 保存储位下箱子货物原本来自哪个头程的哪个箱子
        $buildBox->setMeta('entryBoxIds', $box['entryBoxIds']);

        if (!$isTruck) {
            // TODO 上架后弹出label和打印拣货单时使用
            // 非BulkWarehouseEntryBox主键，客户自定义的箱子唯一标识名
            $buildBox->setMeta('boxId', $box['boxId']);
            $buildBox->setMeta('box', BulkWarehouseEntryBox::find($box['entryBoxIds'][0]));
            $buildBox->setMeta('key', $this->boxes->search(function ($item, $key) use ($box) {
                return $item->boxId == $box['boxId'];
            }));
        }

        return $buildBox;
    }

    /**
     * 构建非转运箱子： 1个储位 = 1个箱子 = 1个产品
     */
    public function buildNonTransportBox($boxitem, $isTruck)
    {
        $buildBox = BulkWarehouseBox::putAwayBuild(
            [
                [
                    'barcode' => BulkCommodity::find($boxitem['commodity_id'])->barCode,
                    'count' => $boxitem['count']
                ]
            ],
            $this->warehouse_id,
            BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY,
            null,
            $isTruck,
            false
        );

        $buildBox->setMeta('entryId', $this->entryId);
        return $buildBox;
    }

    private function mapBoxesByPrimaryId($boxItems, $withTotalCount = false)
    {
        $totalCount = 0;
        $boxMap = [];

        $boxIds = [];
        $itemMap = [];
        foreach ($boxItems as $boxItem) {
            $boxIds[] = $boxItem['id'];
            $itemMap[$boxItem['id']] = $boxItem;
        }

        BulkWarehouseEntryBoxItem::whereIn('id', $boxIds)->chunk(500, function ($items) use ($itemMap, &$boxMap, &$totalCount) {
            foreach ($items as $item) {
                $boxItem = $itemMap[$item->id];
                if (!$item || $item->box_id != $boxItem['box_id'] || $item->commodity_id != $boxItem['commodity_id']) {
                    throw new LogicException("Box item validate error.");
                }

                // BulkWarehouseEntryBox 只能上架一次
                if ($item->box && $item->box->state == BulkWarehouseEntryBox::STATE_CHECKED) {
                    throw new LogicException("Box state validate error.");
                }

                if (!isset($boxMap[$boxItem['box_id']])) {
                    $boxMap[$boxItem['box_id']] = [];
                }

                if (!isset($boxMap[$boxItem['box_id']]['items'][$boxItem['commodity_id']])) {
                    $boxMap[$boxItem['box_id']]['items'][$boxItem['commodity_id']] = 0;
                }

                $boxMap[$boxItem['box_id']]['items'][$boxItem['commodity_id']] += $boxItem['count'];
                $boxMap[$boxItem['box_id']]['boxId'] = $item->box->boxId;
                $boxMap[$boxItem['box_id']]['entryBoxIds'] = [$boxItem['box_id']];

                $totalCount += $boxItem['count'];
            }
        });

        if ($withTotalCount) {
            return [
                'boxMap' => $boxMap,
                'totalCount' => $totalCount,
            ];
        }

        return $boxMap;
    }

    // 居中左间距
    public function writeText($image, $fontColor, $fontSize, $bgWidth, $y, $text)
    {
        $textWidth = 53 * mb_strlen($text);
        $x = ceil(($bgWidth - $textWidth) / 2);

        imagettftext($image, $fontSize, 0, $x, $y, $fontColor, storage_path('/fonts/SourceSansPro-Regular.ttf'), $text);
    }

    public function sortImageUrl($key, $box, $containerId)
    {
        $width = 1800;
        $height = 1200;
        $fontSize = 80;

        $image = imagecreate($width, $height);
        imagecolorallocate($image, 255, 255, 255);
        $textColor = imagecolorallocate($image, 0, 0, 0);

        // todo: 修改为 1储位1箱子1产品之后，需要确定打印内容如何变化
        // $this->writeText($image, $textColor, $fontSize, $width, 300, $this->entryId . '.' . $box->boxId);
        $this->writeText($image, $textColor, $fontSize, $width, 600, ($key + 1) . '/' . count($this->boxes));
        $this->writeText($image, $textColor, $fontSize, $width, 900, $containerId);

        $fileKey = 'sort-image-of-' . time();

        $filePath = public_path($fileKey . '.png');

        imagepng($image, $filePath);
        imagedestroy($image);

        $year = date('Y');
        $month = date('m');
        $fileKey = "sort-images/{$year}/{$month}/sort-image-of-" . rand(1000, 9999) . '-' . $this->entryId;
        Helper::uploadOss($filePath, $fileKey);
        $originUrl = Helper::ossUrl($fileKey);

        //清理临时文件
        Helper::writeLog('rm_sort_image', $filePath);
        @unlink($filePath);

        return $originUrl;
    }

    public function saveStateTable()
    {
        $this->state_table = array_merge($this->state_table, [
            $this->state => Carbon::now(),
        ]);
        $this->save();
    }

    // IChargeable implements
    public function runCharge($params)
    {
        $res = [];
        $now = Carbon::now();
        list($shelvesData, $stockTakeId, $isTransport) = $params;

        DB::transaction(function () use (&$res, $shelvesData, $stockTakeId, $now, $isTransport) {
            // 保存货柜规格，执行扣费
            // 入库单可重复上架，只有第一次上架需要执行扣费
            if ($this->canRunEvent('finished')) {
                $this->setChargeType(static::CHARGE_UNLOADING);
//                $this->container_standard = $containerStandard;
//                if ($this->entry_type == static::TYPE_FULL) {
//                    $this->has_live_unloading_charge = $hasLiveUnloadingCharge;
//                }
                $this->save();

                $manager = $this->getChargeManager();
                $manager->setMeta(['warehouse_id' => $this->warehouse_id]);
                $manager->doCharge();
            }

            // 获取清点详情
            $stockTake = WarehouseEntriesStocktake::query()->findOrFail($stockTakeId);

            // 走到这一步接下来就是要上架了，将本次上架数量 回写到 $entry 的 item_real_count 属性内
            // 如果是转运，那么则从箱子内拿取上架的商品数量
            if ($isTransport) {
                $stockTakeBoxes = $stockTake->boxes;
                $boxItems = BulkWarehouseEntryBoxItem::query()->select(['id', 'count', 'commodity_id', 'box_id'])
                    ->whereIn('box_id', $stockTakeBoxes->pluck('box_id')->toArray())
                    ->get();
                $this->item_real_count += $boxItems->sum('count');
                $this->item_mounted_count += $boxItems->sum('count');
                $this->save();
            } else {
                $item_real_count = collect($shelvesData)->pluck('count')->sum();
                $this->item_real_count += $item_real_count;
                $this->item_mounted_count += $item_real_count;
                $this->save();
            }

            // 大宗小包合并tag，在这里创建批次记录
            $storageBatch = new BulkWarehousesPutStorageBatch();
            $storageBatch->user_id = $this->user_id;
            $storageBatch->warehouse_id = $this->warehouse_id;
            $storageBatch->source = BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY;
            $storageBatch->source_id = $this->id;
            $storageBatch->put_at = $now;
            $storageBatch->save();
            // 执行上架，增加库存
            foreach ($shelvesData as $data) {
                // 如果是转运，则是以整箱来上架的，不走产品的transferCount参数,
                // 将需要上架的箱子通过externalData 传递
                $commodity = new BulkCommodity();
                $commodity->transferCount = 0;
                // 如果是非转运，则以产品为主
                if (!$isTransport) {
                    $commodity = BulkCommodity::query()->find($data['commodity_id']);
                    if (empty($commodity)) {
                        throw new LogicException($data['commodity_id'] . '，商品不存在');
                    }
                    $commodity->transferCount = $data['count'];
                }
                // 库存变更
                /** @var WarehouseEntryManager|BulkWarehouseEntryManager $manager */
                $manager = $commodity->getInventoryManager(InventoryLog::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY);
                $manager->setExternalData(
                    array_merge(
                        $data,
                        [
                            'stockTake' => $stockTake,
                            'warehouse_id' => $this->warehouse_id,
                            'warehouse_entry_id' => $this->id,
                            'stocktake_id' => $stockTakeId,
                            'entry' => $this,
                            'stocktake_item_id' => $data['stocktake_item_id'] ?? null,
                            'storageBatch' => $storageBatch,
                            'now' => $now,
                            // is_full 的判断比较特殊，传递的是 true or false
                            // 这里如果传递进来的有这个字段，那么直接拿取数据来使用
                            'is_full' => in_array('is_full', array_keys($data)) ? $data['is_full'] : null,
                            'is_transport' => $isTransport,
                            'is_truck' => $this->is_truck ?? null,
                        ]
                    )
                );
                $manager->setMeta('头程号：' . $this->entryId);
                $manager->setStorageArea($data['storage_area']); // 设置区域
                $manager->setMaxcount($data['maxcount'] ?? null);  // 最大发货数量
                $manager->setContainerId($data['container_id']);  // 储位编号
                $manager->doInventory();

                if (!$isTransport) {
                    $res[$commodity->id] = $manager->result;
                } else {
                    $res[$data['container_id']] = $manager->result;
                }
            }

            $this->saveStateTable();

            // 入库单可重复上架，只有第一次上架需要执行finished
            if ($this->canRunEvent('finished')) {
                $this->runEvent('finished');
            }
        });
        return $res;

//        $labels = [];
//        list(
//            $boxItems,
//            $containerStandard,
//            $isTruck,
//            $arrivedTruckCount,
//            $isTransport,
//            $hasLiveUnloadingCharge,
//            $stockTake
//        ) = $params;
//
//        DB::transaction(function () use ($stockTake, &$labels, $boxItems, $isTruck, $arrivedTruckCount, $containerStandard, $isTransport, $hasLiveUnloadingCharge) {
//            if ($isTransport) {
//                $warehouseBoxCollect = $this->transformToStorageBoxes($boxItems, $isTruck, $arrivedTruckCount, $isTransport);
//            } else {
//                $warehouseBoxCollect = [];
//                foreach ($boxItems as $boxItem) {
//                    $warehouseBoxCollect[] = $this->buildNonTransportBox($boxItem, $isTruck);
//                }
//            }
//            if (count($warehouseBoxCollect) > 0) {
//                //创建上架批次记录
//                $storageBatch = new BulkWarehousesPutStorageBatch();
//                $storageBatch->user_id = $warehouseBoxCollect[0]->userId();
//                $storageBatch->warehouse_id = $warehouseBoxCollect[0]->warehouseId();
//                //$storageBatch->type = $warehouseBoxCollect[0]->storageType();
//                $storageBatch->source = $warehouseBoxCollect[0]->sourceFrom();
//                $storageBatch->source_id = $this->id;
//                $storageBatch->put_at = Carbon::now();
//                $storageBatch->save();
//
//                /** @var BulkWarehouseBox $warehouseBox */
//                foreach ($warehouseBoxCollect as $warehouseBox) {
//                    $warehouseBox->setMeta('storageBatch', $storageBatch);
//                    /** @var BulkWarehouseEntryManager $manager */
//                    $manager = $warehouseBox->getInventoryManager(InventoryLog::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY);
//                    $manager->setMeta([
//                        "entry_no" => $this->entryId,
//                        'entry_id' => $this->id,
//                    ]);
//                    $manager->doInventory();
//
//                    $container = $manager->result;
//
//                    // TODO 卡车批次不打印label
//                    if (!$isTruck) {
//                        $container->sort_image_url = $this->sortImageUrl(
//                            $warehouseBox->getMeta('key'),
//                            $warehouseBox->getMeta('box'),
//                            $container->join_container_id
//                        );
//                    }
//
//                    $labels[] = $container;
//                }
//            }
//
//            $this->is_truck = $isTruck;
//
//            // 保存货柜规格，执行扣费
//            // 入库单可重复上架，只有第一次上架需要执行扣费
//            // 确保库存被正确扣除，异步扣费置于库存扣减之后
//            if ($this->canRunEvent('finished')) {
//                $this->setChargeType(static::CHARGE_UNLOADING);
//                $this->container_standard = $containerStandard;
//
//                if ($this->entry_type == static::TYPE_FULL) {
//                    $this->has_live_unloading_charge = $hasLiveUnloadingCharge;
//                }
//                $this->save();
//
//                $manager = $this->getChargeManager();
//                $manager->setMeta(['warehouse_id' => $this->warehouse_id,]);
//                $manager->doCharge();
//            }
//
//            if (!$isTransport) {
//                foreach ($boxItems as $boxItem) {
//                    $commodity = BulkCommodity::find($boxItem['commodity_id']);
//                    // 更新实到数量, 找到第一个 item
//                    foreach ($this->boxes as $box) {
//                        foreach ($box->items as $item) {
//                            if ($item->commodity_id == $commodity->id) {
//                                $item->check($boxItem['count']);
//                                break;
//                            }
//                        }
//                    }
//                }
//            } else {
//                // 只更新已选择且已上架的箱子中的货物数
//                foreach ($boxItems as $boxItem) {
//                    $item = BulkWarehouseEntryBoxItem::find($boxItem['id']);
//                    $item->check($boxItem['count']);
//                }
//            }
//
//            // 拿取上架数量，更新入库单参数
//            $itemMountedCount = collect($boxItems)->map(function ($item) {
//                return $item['count'];
//            })->sum();
//            $this->item_mounted_count += $itemMountedCount;
//
//            $this->container_standard = $containerStandard;
//            $this->is_transport = $isTransport;
//            $this->save();
//            $this->saveStateTable();
//
//            $stockTake->runEvent('finished');
//            $stockTake->boxes->each(function ($box) {
//                // 对于转运头程，需要把清点的箱子 都置为已清点
//                $box->box->check();
//            });
//
//            // 入库单可重复上架，只有第一次上架需要执行finished
//            if ($this->canRunEvent('finished')) {
//                $this->runEvent('finished');
//            }
//        });
//        return $labels;
    }

    protected function chargeItemsMap()
    {
        return [
            static::CHARGE_COUNTING => new Services\Charge\Manager\BulkWarehouseEntry\CountingManager($this),
            static::CHARGE_UNLOADING_OFFICIAL_FULL => new Services\Charge\Manager\BulkWarehouseEntry\Official\UnloadingFullManager($this),
            static::CHARGE_UNLOADING_OFFICIAL_PARTLY => new Services\Charge\Manager\BulkWarehouseEntry\Official\UnloadingPartlyManager($this),
            static::CHARGE_UNLOADING_THIRDPARTY_FULL => new Services\Charge\Manager\BulkWarehouseEntry\ThirdParty\UnloadingFullManager($this),
            static::CHARGE_UNLOADING_THIRDPARTY_PARTLY => new Services\Charge\Manager\BulkWarehouseEntry\ThirdParty\UnloadingPartlyManager($this),
            static::CHARGE_UNLOADING_THIRDPARTY_EXPRESS => new Services\Charge\Manager\BulkWarehouseEntry\ThirdParty\UnloadingExpressManager($this),
        ];
    }

    public function hasFullDataAccess($currentWarehouse = null)
    {
        return app('admin_permission_guard')->can(
            "admin.bulk-warehouse-entries.full-access",
            $currentWarehouse
        );
    }

    // 关联清点表
    public function stockTake()
    {
        return $this->hasMany(WarehouseEntriesStocktake::class, 'source_id', 'id')
            ->whereIn('source', [
                WarehouseEntriesStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT,
                WarehouseEntriesStocktake::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT,
            ]);
    }

    public static function boot()
    {
        parent::boot();
        self::currencyBoot();
        // 业务删除时，标明业务结束
        self::observe(CommodityMergeBuCreatedObserver::class);
        self::observe(CreateDataTypeObserver::class);
        self::observe(UserDisableObserver::class);
    }

    protected static function booted()
    {
        static::addGlobalScope(new DataTypeScope());
    }

    public function getBoxInstances()
    {
        return new BulkWarehouseEntryBox();
    }

    public function getBoxItemInstances()
    {
        return new BulkWarehouseEntryBoxItem();
    }
}
