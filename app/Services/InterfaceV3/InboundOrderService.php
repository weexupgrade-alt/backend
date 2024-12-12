<?php

namespace App\Services\InterfaceV3;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Traits\ControllerHelpers;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryBoxItem;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class InboundOrderService
{
    use ControllerHelpers;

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
     * @param $request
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
    public function store($request): void
    {
        // 检查boxes里面的每个产品id是否存在
        $commodityModelName = $this->getCommodityModelName();
        foreach ($request['boxes'] as $value) {
            foreach ($value['items'] as $item) {
                /** @var Commodity $commodityModelName */
                $commodityModelName::find($item['id']) ?: throw new LogicException('商品id:' . $item['id'] . '不存在');
            }
        }
        DB::transaction(function () use ($request) {
            $warehouseEntryModelName = $this->getResourceModelName();
            $request['user_id'] = Auth::user()->id;
            $warehouseEntry = new $warehouseEntryModelName($request);

            $warehouseEntry->save();

            $warehouseEntryBoxModelName = $this->getWarehouseEntryBoxModelName();
            $warehouseEntryBoxItemModelName = $this->getWarehouseEntryBoxItemModelName();

            $itemCount = 0;
            foreach ($request['boxes'] as $value) {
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

    /**
     * User: Yan
     * DateTime: 2024/12/12
     * @param $entryIds
     * 查询入库单列表
     */
    public function index($entryIds)
    {
        $list = InboundOrder::query()->withTrashed()
            ->with([
                'boxes' => function ($q) {
                    $q->doesntHave('order');
                    $q->orderBy('id', 'asc');
                },
                'boxes.items'
            ]);
        if ($entryIds) {
            $list->whereIn('entryId', $entryIds);
        }
        $list = $list->paginate(request('limit', 50));
        $list->each(function ($inboundOrderInfo) {
            $inboundOrderInfo->boxes->each(function ($box) {
                $box->items->each->setAppends([
                    'declareEnglishName',
                    'declareChineseName',
                    'SKU',
                    'declareValue',
                    'weight',
                    'barCode',
                ]);
            });
        });
        return $list;
    }

    /**
     * User: Yan
     * DateTime: 2024/12/8
     * @param $entryId
     * @return mixed
     * @throws LogicException
     */
    public function show($entryId)
    {
        $inboundOrderInfo = InboundOrder::query()->withTrashed()
            ->with([
                'boxes' => function ($q) {
                    $q->doesntHave('order');
                    $q->orderBy('id', 'asc');
                },
                'boxes.items'
            ])
            ->where(['entryId' => $entryId])
            ->first();
        if (!$inboundOrderInfo) {
            throw new LogicException('入库单不存在');
        }
        $inboundOrderInfo->boxes->each(function ($box) {
            $box->items->each->setAppends([
                'declareEnglishName',
                'declareChineseName',
                'SKU',
                'declareValue',
                'weight',
                'barCode',
            ]);
        });
        return $inboundOrderInfo;
    }

    /**
     * User: Yan
     * DateTime: 2024/12/8
     * @param int $entryId
     * @param $request
     * @return mixed
     * @throws LogicException 更新入库单
     */
    public function update(int $entryId, $request): mixed
    {
        $inboundInfo = InboundOrder::query()->where('entryId', $entryId)->first();
        if (!$inboundInfo) {
            throw new LogicException('订单不存在，请核对');
        }

        if ($inboundInfo->state != InboundOrder::STATE_DRAFT) {
            throw new LogicException('订单非草稿状态，请核对');
        }
        DB::transaction(function () use ($inboundInfo, $request) {
            $inboundInfo->update($request);
            $inboundInfo->items()->delete();
            $inboundInfo->boxes()->delete();

            $warehouseEntryBoxModelName = $this->getWarehouseEntryBoxModelName();
            $warehouseEntryBoxItemModelName = $this->getWarehouseEntryBoxItemModelName();

            // 记录 item 总数
            $itemCount = 0;
            foreach ($request['boxes'] as $value) {
                $box = new $warehouseEntryBoxModelName(['boxId' => $value['boxId']]);
                $box->entry_id = $inboundInfo->id;
                $box->save();

                foreach ($value['items'] as $item) {
                    $boxItem = new $warehouseEntryBoxItemModelName([
                        'commodity_id' => $item['id'],
                        'count' => $item['count']
                    ]);
                    $itemCount += $item['count'];
                    $box->items()->save($boxItem);
                }

                $inboundInfo->boxes()->save($box);
            }
            $inboundInfo->item_count = $itemCount;
            $inboundInfo->save();
        });
        return $inboundInfo;
    }


    /**
     * User: Yan
     * DateTime: 2024/12/8
     * @param $entryId
     * 删除入库单
     * @return mixed
     * @throws LogicException
     */
    public function destroy($entryId): mixed
    {
        $inboundInfo = InboundOrder::query()->where('entryId', $entryId)->first();
        if (!$inboundInfo) {
            throw new LogicException('入库单不存在');
        }
        $inboundInfo->delete();

        $warehouseEntryModelName = $this->getResourceModelName();
        if ($warehouseEntryModelName == 'App\ReturnPlanEntry') {
            $boxes = ReturnPlanEntryBox::query()->where('entry_id', $entryId)->get();
            foreach ($boxes as $box) {
                ReturnPlanEntryBoxItem::query()->where('box_id', $box->id)->delete();
                $box->delete();
            }
        }
        return $inboundInfo;
    }

    /**
     * User: Yan
     * DateTime: 2024/12/9
     * @param string $base64File
     * base64转文件[xlsx,xls]
     * @throws LogicException
     */
    public function base64toOssUrl(string $base64File, string $fileName)
    {
        $extension = Helper::getBase64Extension($base64File);
        $year = date('Y');
        $month = date('m');
        $fileKey = "{$fileName}/{$year}/{$month}/" . Helper::createUuid() . '.' . $extension;
        $filetype = ['xlsx', 'xls'];
        $type = '';
        if (in_array($extension, $filetype)) {
            $type = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
        }
        if ($type == '') {
            throw new LogicException('不支持的文件类型');
        }
        return Helper::uploadOss($base64File, $fileKey, $type, true);
    }
}
