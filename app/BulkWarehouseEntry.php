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

    // 将大宗头程中的货物，根据实到的箱数，平均分配
    public function averageItemsToBoxes($arrivedCount, $isTruck)
    {
        $planTotalItemsCount = 0;
        $itemCollect = [];

        foreach ($this->items as $item) {
            if (!isset($itemCollect[$item->commodity_id])) {
                $itemCollect[$item->commodity_id] = 0;
            }
            $itemCollect[$item->commodity_id] += $item->count;
            $planTotalItemsCount += $item->count;
        }

        $arrivedItemsCountPerBox = ceil($planTotalItemsCount / $arrivedCount);
        $tempBoxCollect = [];
        $boxId = 0;

        foreach ($itemCollect as $commodityId => $itemTotalCount) {
            $itemsLeftCount = $itemTotalCount;
            \Log::info("itemsLeftCount: $itemsLeftCount, arrivedItemsCountPerBox: $arrivedItemsCountPerBox");

            while ($itemsLeftCount > 0) {
                if (!isset($tempBoxCollect[$boxId])) {
                    $tempBoxCollect[$boxId] = [$commodityId => 0];
                }
                // 构造出来被装填的箱子剩余可用空间
                $boxSpaceLeft = $arrivedItemsCountPerBox - collect($tempBoxCollect[$boxId])->sum();
                \Log::info("commodityId: $commodityId, itemsLeftCount: $itemsLeftCount, boxSpaceLeft: $boxSpaceLeft");

                if ($itemsLeftCount >= $boxSpaceLeft) {
                    // 还未分配的可用货物数 大于等于 箱子剩余可用空间，则将该箱子装满，箱子ID自增
                    $itemsLeftCount -= $boxSpaceLeft;
                    $tempBoxCollect[$boxId][$commodityId] = $boxSpaceLeft;
                    \Log::info("boxId: $boxId, " . json_encode($tempBoxCollect[$boxId]));
                    ++$boxId;
                } else {
                    // 还未分配的可用货物数 小于 箱子剩余可用空间，则将剩余货物全部放入该箱
                    $tempBoxCollect[$boxId][$commodityId] = $itemsLeftCount;
                    $itemsLeftCount = 0;
                }
            }
        }

        $warehouseBoxCollect = [];

        foreach ($tempBoxCollect as $boxItems) {
            $warehouseBoxCollect[] = $this->buildBulkWarehouseBox($boxItems, $isTruck);
        }

        return $warehouseBoxCollect;
    }

    // 头程中的分箱转化为放置进储位的分箱
    public function transformToStorageBoxes($boxItems, $isTruck, $arrivedTruckCount, $isTransport)
    {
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
        }

        $warehouseBoxes = [];
        foreach ($tempBoxItemMap as $boxItems) {
            if ($arrivedTruckCount > count($tempBoxItemMap)) {
                throw new LogicException("Truck tray count validate error.");
            }
            $warehouseBoxes[] = $this->buildBulkWarehouseBox($boxItems, $isTruck, $arrivedTruckCount, $isTransport);
        }

        return $warehouseBoxes;
    }

    // 使用产品和数量构造储位箱子对象
    private function buildBulkWarehouseBox($boxItems, $isTruck = false, $arrivedTruckCount = null, $isTransport = false): BulkWarehouseBox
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
            $arrivedTruckCount,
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

    public function sortImageUrl($key, $box, $containerId)
    {
        // 居中左间距
        function writeText($image, $fontColor, $fontSize, $bgWidth, $y, $text)
        {
            $textWidth = 53 * mb_strlen($text);
            $x = ceil(($bgWidth - $textWidth) / 2);

            imagettftext($image, $fontSize, 0, $x, $y, $fontColor, storage_path('/fonts/SourceSansPro-Regular.ttf'), $text);
        }

        $width = 1800;
        $height = 1200;
        $fontSize = 80;

        $image = imagecreate($width, $height);
        imagecolorallocate($image, 255, 255, 255);
        $textColor = imagecolorallocate($image, 0, 0, 0);

        writeText($image, $textColor, $fontSize, $width, 300, $this->entryId . '.' . $box->boxId);
        writeText($image, $textColor, $fontSize, $width, 600, ($key + 1) . '/' . count($this->boxes));
        writeText($image, $textColor, $fontSize, $width, 900, $containerId);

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
