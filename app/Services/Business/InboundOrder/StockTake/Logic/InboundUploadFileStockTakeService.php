<?php

namespace App\Services\Business\InboundOrder\StockTake\Logic;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\InboundOrder;
use App\InboundOrderStocktake;
use App\Services\Business\InboundOrder\StockTake\Logic\CommonLogic\CommonStockTakeLogic;
use App\Services\Business\InboundOrder\StockTake\Validator\InboundUploadFileStockTakeValidate;
use App\Services\Business\ServiceAbstract;
use App\Services\ExcelWriter\UploadFileCompleteStockTakeImport;
use Maatwebsite\Excel\Facades\Excel;

/**
 * 上传文件自动完成头程单清点，头程根据上传文件内容，进行数据清点
 * 现在主要用于 超大货物上架在使用。
 */
class InboundUploadFileStockTakeService extends ServiceAbstract
{
    public array $rules = [
        InboundUploadFileStockTakeValidate::class
    ];

    /**
     * @throws \Throwable
     * @throws LogicException
     */
    public function run(): mixed
    {
        $data = $this->data;
        $file = $data['file'];

        // 读取上传文件的数据
        $import = new UploadFileCompleteStockTakeImport();
        Excel::import($import, $file);

        $warehouseId = Commodity::currentWarehouse();

        $entryId = $import->entryId;

        /** @var InboundOrder $inbound 拿取头程单 */
        $inbound = InboundOrder::query()
            ->where('entryId', $entryId)
            ->with(['boxes.items'])
            ->first();
        /** @phpstan-ignore-next-line */
        if (empty($inbound)) {
            throw new LogicException(
                Helper::trans('warehouse-entries.upload-file-complete-stock-take.inbound-not-found')
            );
        }
        // 转运头程暂时不给用
        if ($inbound->is_transport) {
            throw new LogicException(
                Helper::trans('warehouse-entries.upload-file-complete-stock-take.warehouse-not-match')
            );
        }
        // 查看入库单的仓库是否和当前操作管理员的仓库一致
        if ($warehouseId != $inbound->warehouse_id) {
            throw new LogicException(
                Helper::trans('warehouse-entries.upload-file-complete-stock-take.warehouse-not-match')
            );
        }
        if ($inbound->state == InboundOrder::STATE_DRAFT) {
            throw new LogicException(
                Helper::trans('warehouse-entries.upload-file-complete-stock-take.draft-not-support')
            );
        }
        // 一些头程相关清点属性存进data
        $data['is_truck'] = $import->isTruck;
        $data['arrivedTruckCount'] = $import->arrivedTruckCount;
        $data['loadType'] = $import->loadType;
        $data['container_standard'] = $import->containerStandard;
        $data['has_live_unloading_charge'] = $import->hasLiveUnloadingCharge;

        $data['source_id'] = $inbound->id;
        $data['source_type'] = InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES;

        // 开始整理清点数据来完成清点
        $items = $import->parsedData;
        // 把涉及到的产品都查询出来
        $Skus = collect($items)->pluck('sku')->unique()->toArray();
        $commodityList = Commodity::query()
            ->whereIn('SKU', $Skus)
            ->get()
            ->keyBy('SKU');

        // 这里需要循环一遍头程箱子表，拿出来每个产品对应的箱子id
        foreach ($items as $key => $item) {
            $items[$key]['box_id'] = [];
            $commodityId = $commodityList[$item['sku']]->id;
            $items[$key]['id'] = $commodityId;
            $items[$key]['unqualified_count'] = 0;
            // 这里去循环头程箱子物品表
            /** @psalm-suppress all */
            foreach ($inbound->boxes as $box) {
                foreach ($box->items as $boxItem) {
                    if ($boxItem->commodity_id == $commodityId) {
                        // 将对应的箱子写入到数据中
                        $items[$key]['box_id'] = array_merge(
                            $items[$key]['box_id'],
                            [$box->boxId]
                        );
                        $items[$key]['box_id'] = array_unique($items[$key]['box_id']);
                    }
                }
            }
            $items[$key]['box_id'] = $items[$key]['box_id'] ? implode(',', $items[$key]['box_id']) : [];
        }

        $data['commodities'] = $items;

        // 进行清点
        $stockTake = CommonStockTakeLogic::stockTake($data);

        return $entryId;
    }
}
