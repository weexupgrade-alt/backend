<?php

namespace App\Services\InterfaceV3;

use App\Commodity;
use App\CommodityWarehouse;
use App\Exceptions\LogicException;
use App\Http\Controllers\Api\V3\FileUploadController;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class InboundOrderService
{
    protected function chainResourceQuery($query)
    {
        return $query->where('user_id', Auth::user()->id);
    }

    protected function getResourceModelName(): string
    {
        return InboundOrder::class;
    }

    protected function getCommodityModelName(): string
    {
        return Commodity::class;
    }

    protected function getWarehouseEntryBoxModelName(): string
    {
        return InboundOrderBox::class;
    }

    protected function getWarehouseEntryBoxItemModelName(): string
    {
        return InboundOrderBoxItem::class;
    }

    /**
     * User: Yan
     * DateTime: 2024/12/8
     * @param $data
     * @param //data.is_official_shipper 是否至美通承运
     * @param //data.entry_type 发货类型
     * @param //data.trackingNumber 运单号
     * @param //data.commercial_invoice_url //Commercial Invoice
     * @param //data.packing_list_url //Packing List
     * @param //data.customs_file_url //Custom File
     * @param //data.boxes //箱子数据
     * @param //data.remark //备注
     * @param //data.is_transport //是否运输 作用于entry_type确定的
     * 创建入库单
     * @throws LogicException
     */
    public function store($data): void
    {
        // 检查boxes里面的每个产品id是否存在
        $commodityModelName = $this->getCommodityModelName();
        $uploadSever = new FileUploadController();
        foreach ($data['boxes'] as $value) {
            foreach ($value['items'] as $item) {
                /** @var Commodity $commodityModelName */
                $commodityModelName::find($item['id']) ?: throw new LogicException('商品id:' . $item['id'] . '不存在');
            }
        }
        if (isset($data['commercial_invoice_url'])) {
            $data['commercial_invoice_url'] = $uploadSever->upload(
                $data['commercial_invoice_url'],
                'commercial_invoice'
            );
        }
        if (isset($data['packing_list_url'])) {
            $data['packing_list_url'] = $uploadSever->upload(
                $data['packing_list_url'],
                'packing_list'
            );
        }
        if (isset($data['customs_file_url'])) {
            $data['customs_file_url'] = $uploadSever->upload(
                $data['customs_file_url'],
                'customs_file'
            );
        }
        DB::transaction(function () use ($data) {
            $warehouseEntryModelName = $this->getResourceModelName();
            $data['user_id'] = Auth::user()->id;
            $warehouseEntry = new $warehouseEntryModelName($data);

            $warehouseEntry->save();

            $warehouseEntryBoxModelName = $this->getWarehouseEntryBoxModelName();
            $warehouseEntryBoxItemModelName = $this->getWarehouseEntryBoxItemModelName();

            $itemCount = 0;
            foreach ($data['boxes'] as $value) {
                $box = new $warehouseEntryBoxModelName(['boxId' => $value['boxId']]);
                $box->entry_id = $warehouseEntry->id;
                $box->save();

                foreach ($value['items'] as $item) {
                    $boxItem = new $warehouseEntryBoxItemModelName([
                        'commodity_id' => $item['id'],
                        'count' => $item['count']
                    ]);
                    $itemCount += $item['count'];
                    $box->items()->save($boxItem);
                }

                $warehouseEntry->boxes()->save($box);
            }
            // 保存 item 总数
            $warehouseEntry->item_count = $itemCount;
            $warehouseEntry->save();
        });
    }
}
