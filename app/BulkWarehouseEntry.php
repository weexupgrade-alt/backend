<?php

namespace App;

use OwenIt\Auditing\Contracts\Auditable;
use Carbon\Carbon;
use App\Traits\HasStateTable;
use Illuminate\Support\Facades\Storage;
use zgldh\QiniuStorage\QiniuStorage;
use App\Services\Inventory\AssignWarehouse;
use LogicException;
use DB;

class BulkWarehouseEntry extends WarehouseEntry implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasStateTable, AssignWarehouse;

    private $chargeManager = null;

    protected $casts = [
        'state_table' => 'array',
    ];

    public static function orderIdPrefix()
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

    // 将头程中的货物，根据实到的箱数arrivedTruckCount，平均分配
    public function averageItemsToBoxes($itemCollect, $planTotalItemsCount, $arrivedTruckCount, $isTransport)
    {
        // 货物按照卡板平均分配
        if ($planTotalItemsCount < $arrivedTruckCount) {
            // 卡车批次货物总数不能比卡板数小，否则不够分
            throw new LogicException("Items total count must greater than arrived count.");
        }

        $arrivedItemsCountPerBox = ceil($planTotalItemsCount / $arrivedTruckCount);
        $tempBoxItemMap = [];
        $boxId = 0;

        foreach ($itemCollect as $boxItem) {
            $items = $boxItem['items'];
            $boxId = $boxItem['boxId'];
            $boxKey = $boxItem['box_id'];

            foreach ($items as $commodityId => $itemTotalCount) {
                $itemsLeftCount = $itemTotalCount;

                while ($itemsLeftCount > 0) {
                    if (!isset($tempBoxItemMap[$boxId])) {
                        $tempBoxItemMap[$boxId] = [$commodityId => 0];
                    }
                    // 构造出来被装填的箱子剩余可用空间
                    $boxSpaceLeft = $arrivedItemsCountPerBox - collect($tempBoxItemMap[$boxId])->sum();

                    if ($itemsLeftCount >= $boxSpaceLeft) {
                        // 还未分配的可用货物数 大于等于 箱子剩余可用空间，则将该箱子装满，箱子ID自增
                        $itemsLeftCount -= $boxSpaceLeft;
                        $tempBoxItemMap[$boxId]['items'][$commodityId] = $boxSpaceLeft;
                        ++$boxId;
                    } else {
                        // 还未分配的可用货物数 小于 箱子剩余可用空间，则将剩余货物全部放入该箱
                        $tempBoxItemMap[$boxId]['items'][$commodityId] = $itemsLeftCount;
                        $itemsLeftCount = 0;
                    }

                    $tempBoxItemMap[$boxId]['boxId'] = $boxId;
                    $tempBoxItemMap[$boxId]['box_id'] = $boxKey;
                }
            }
        }

        $warehouseBoxes = [];
        foreach ($tempBoxItemMap as $boxItems) {
            $warehouseBoxes[] = $this->buildBulkWarehouseBox($boxItems, true, $isTransport);
        }
        return $warehouseBoxes;
    }

    // 将转运的头程中的分箱转化为放置进储位的分箱
    public function transportItemsToBoxes($tempBoxItemMap, $isTransport)
    {
        $warehouseBoxes = [];
        foreach ($tempBoxItemMap as $boxItems) {
            $warehouseBoxes[] = $this->buildBulkWarehouseBox($boxItems, false, $isTransport);
        }
        return $warehouseBoxes;
    }

    // 大宗头程入库前分箱
    public function transformToStorageBoxes($boxItems, $isTruck, $arrivedTruckCount, $isTransport)
    {
        $planTotalItemsCount = 0;
        $tempBoxItemMap = [];

        foreach ($boxItems as $boxItem) {
            $item = BulkWarehouseEntryBoxItem::find($boxItem['id']);
            if (!$item || $item->box_id != $boxItem['box_id'] || $item->commodity_id != $boxItem['commodity_id']) {
                throw new LogicException("Box item validate error.");
            }

            // BulkWarehouseEntryBox 只能上架一次
            if ($item->box && $item->box->state == BulkWarehouseEntryBox::STATE_CHECKED) {
                throw new LogicException("Box state validate error.");
            }

            if (!isset($tempBoxItemMap[$boxItem['box_id']])) {
                $tempBoxItemMap[$boxItem['box_id']] = [];
            }

            $tempBoxItemMap[$boxItem['box_id']]['items'][$boxItem['commodity_id']] = $boxItem['count'];
            $tempBoxItemMap[$boxItem['box_id']]['boxId'] = $item->box->boxId;
            $tempBoxItemMap[$boxItem['box_id']]['box_id'] = $boxItem['box_id'];

            $planTotalItemsCount += $boxItem['count'];
        }

        // 卡车批次，无论是否转运，都按照头程的货物总数平均分配到批次内，一个批次 = 一个箱子 = 一个储位
        if ($isTruck) {
            return $this->averageItemsToBoxes($tempBoxItemMap, $planTotalItemsCount, $arrivedTruckCount, $isTransport);
        }

        // 普通头程，无论是否转运，都以头程中的箱子为储位中的箱子
        return $this->transportItemsToBoxes($tempBoxItemMap, $isTransport);
    }

    // 使用产品和数量构造储位箱子对象
    private function buildBulkWarehouseBox($boxItems, $isTruck, $isTransport): BulkWarehouseBox
    {
        $barcodes = [];

        foreach ($boxItems['items'] as $commodityId => $count) {
            $barcodes[] = [
                'barcode' => BulkCommodity::find($commodityId)->barCode,
                'count' => $count
            ];
        }

        if (!$barcodes) {
            throw new LogicException(__("exceptions.barcode-required"));
        }

        $box = BulkWarehouseBox::putAwayBuild(
            $barcodes,
            $this->warehouse_id,
            BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY,
            null,
            $isTruck,
            $isTransport
        );

        $box->setMeta('entryId', $this->entryId);
        // 非BulkWarehouseEntryBox主键，客户自定义的箱子唯一标识名
        $box->setMeta('boxId', $boxItems['boxId']);
        $box->setMeta('box', BulkWarehouseEntryBox::find($boxItems['box_id']));
        $box->setMeta('key', $this->boxes->search(function ($item, $key) use ($boxItems) {
            return $item->boxId == $boxItems['boxId'];
        }));

        return $box;
    }

    // 居中左间距
    function writeText($image, $fontColor, $fontSize, $bgWidth, $y, $text)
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

        $this->writeText($image, $textColor, $fontSize, $width, 300, $this->entryId . '.' . $box->boxId);
        $this->writeText($image, $textColor, $fontSize, $width, 600, ($key + 1) . '/' . count($this->boxes));
        $this->writeText($image, $textColor, $fontSize, $width, 900, $containerId);

        $fileKey = 'sort-image-of-' . time();
        $filePath = public_path($fileKey . '.png');
        imagepng($image, $filePath);
        imagedestroy($image);
        Storage::disk('qiniu')->put($fileKey, file_get_contents($filePath));

        $originUrl = QiniuStorage::disk('qiniu')->downloadUrl($fileKey);
        return  $originUrl;
    }

    public function saveStateTable()
    {
        $this->state_table = array_merge($this->state_table, [
            $this->state => Carbon::now(),
        ]);
        $this->save();
    }

    // IChargeable implements
    public function getChargeManager()
    {
        if (!$this->chargeManager) {
            $this->chargeManager = new Services\Charge\Manager\BulkWarehouseEntryManager(
                $this
            );
        }
        return $this->chargeManager;
    }

    // IChargeable implements
    public function getOrderId()
    {
        return $this->entryId;
    }

    public function hasFullDataAccess($currentWarehouse = null)
    {
        return app('admin_permission_guard')->can(
            "admin.bulk-warehouse-entries.full-access",
            $currentWarehouse
        );
    }
}
