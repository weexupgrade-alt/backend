<?php

namespace App\Http\Controllers\Admin;

use App\BulkCommodity;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\Exceptions\InventoryException;
use App\InventoryLog;
use Illuminate\Http\Request;


/**
 * 大宗商品，零星上下架
 */
class BulkScatteredPutAwayController extends BaseController
{
    /**
     * @param Request $request
     * 查询
     */
    public function query(Request $request)
    {
        $barCode = $request->input('barCode', null);
        $sku = $request->input('SKU', null);
        $warehouseId = $request->input('warehouseId', null);
        if (empty($warehouseId)) {
            return $this->response([], '请选择仓库', 422);
        }
        if (empty($barCode) && empty($sku)) {
            return $this->response([], '请填写条码或SKU', 422);
        }
        $whereCommodity = [];
        if ($barCode){
            $whereCommodity['barCode'] = $barCode;
        }
        if ($sku){
            $whereCommodity['SKU'] = $sku;
        }
        //找到对应商品
        $commodities = BulkCommodity::where($whereCommodity)->get();
        if (empty($commodities)) {
            return $this->response([], '条码对应商品不存在', 422);
        }
        if ($commodities->count() > 1){
            return $this->response([], '找到多个商品，请使用条码搜索', 422);
        }

        //找到对应的批次
        $batches = BulkStorageBoxItem::where([
            'commodity_id' => $commodities->first()->id
        ])->with('box','box.container')->get()->filter(function ($item) use ($warehouseId) {
            if ($item->box->container != $warehouseId){
                return false;
            }
            //只能上下架到非转运头程 或 小转大来源 的储位，这里做过滤
            return $item->box->container->source == BulkWarehouseStorage::SOURCE_FROM_COMMODITY ||
                in_array($item->box->container->type,[BulkWarehouseStorage::TYPE_BOX,BulkWarehouseStorage::TYPE_TRUCK]);
        });
        if ($batches->count() == 0){
            return $this->response([], '当前没有占据储位', 422);
        }

        //根据批次提取出储位
        $containers = [];
        foreach ($batches as $batch){
            $container_id = $batch->box->container->id;
            $containers[$container_id] = $batch->box->container;
        }
        return $this->response(array_values($containers), '查找到对应储位', 422);
    }

    public function update($id, Request $request)
    {
        $changeMethod = $request->input('change-method');
        $quantity = $request->input('quantity');
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());

        $commodity = Commodity::find($id);

        if (is_null($commodity)) {
            return $this->response([], '商品不存在', 400);
        }

        if ($changeMethod == 'add') {
            $commodity->addCount($quantity, InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY, $warehouseId);
        } elseif ($changeMethod == 'deduce') {
            try {
                $commodity->deduceCount($quantity, InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY, $warehouseId);
            } catch (InventoryException $e) {
                return $this->response([], $e->getMessage(), 400);
            }
        }

        return $this->response();
    }
}
