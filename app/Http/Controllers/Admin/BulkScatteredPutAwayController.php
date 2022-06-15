<?php

namespace App\Http\Controllers\Admin;

use App\BulkCommodity;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\Exceptions\LogicException;
use App\Helper;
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
            return $this->response([], '条码和SKU必填一个', 422);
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
            if ($item->container()->warehouse_id != $warehouseId){
                return false;
            }
            //只能上下架到非转运头程 或 小转大来源 的储位
            return $item->container()->source == BulkWarehouseStorage::SOURCE_FROM_COMMODITY  ||
                (in_array($item->container()->type,[BulkWarehouseStorage::TYPE_BOX,BulkWarehouseStorage::TYPE_TRUCK])
                    && $item->container()->source == BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY);
        });
        if ($batches->count() == 0){
            return $this->response([], '没有符合条件的储位', 422);
        }

        //根据批次提取出储位
        $containers = [];
        foreach ($batches as $batch){
            $container_id = $batch->box->container->id;
            $containers[$container_id] = $batch->box->container;
        }
        $data = [
            'commodity' => $commodities->first(),
            'containers' => array_values($containers),
        ];
        return $this->response($data);
    }

    public function change(Request $request)
    {
        $changeMethod = $request->input('change-method');
        $count = $request->input('count');
        $container_id = $request->input('container_id', null);
        $commodity_id = $request->input('commodity_id', null);
        if (empty($changeMethod) || !in_array($changeMethod,['add','deduce'])){
            return $this->response([], '选择上架或下架', 422);
        }
        if (empty($count) || $count <= 0 ){
            return $this->response([], '请填写数量', 422);
        }
        if (empty($container_id) || $commodity_id ){
            return $this->response([], '请传入储位及产品', 422);
        }
        if ($changeMethod == 'add') {
            // 找到该储位的 所有box_items，按 put_on_at 倒序，因为要上架到最新的批次中
            $box_items = BulkStorageBoxItem::where([
                'commodity_id' => $commodity_id
            ])->with('box','box.container')->orderBy('put_on_at','desc')->get()
                ->filter(function ($item) use ($container_id) {
                return $item->container()->id == $container_id;
            });
            $putOnItem = $box_items->first(); //上架到最新一个批次中
            $putOnItem->count += $count;
            $putOnItem->mounted_count += $count;
            $putOnItem->save();
            $log = "储位:{$container_id},类型:{$box_items->container()->type},来源:{$box_items->container()->source},商品:{$commodity_id},上架到批次:{$putOnItem->id},数量{$count}";
            Helper::writeLog('bulk-scatter', $log);
            return $this->response([], '零星上架成功');
        } elseif ($changeMethod == 'deduce') {
            $box_items = BulkStorageBoxItem::where([
                'commodity_id' => $commodity_id
            ])->with('box','box.container')->orderBy('put_on_at','asc')->get() //因为先进先出的原则，先从最老的批次扣减
                ->filter(function ($item) use ($container_id) {
                    return $item->container()->id == $container_id;
                });
            $total_count = $box_items->sum('mounted_count');
            if ($total_count < $count){
                return $this->response([], "没有足够库存，当前库存 {$total_count} ",422);
            }
            \DB::transaction(function () use ($box_items, $count) {
                try {
                    $left_count = $count;
                    foreach ($box_items as $box_item){ //按照先进先出原则，减去数量
                        if ($left_count == 0){
                            break;
                        }
                        $deduceCount =  $box_item->mounted_count > $left_count ? $left_count : $box_item->mounted_count; //这个批次减去的数量
                        $left_count = $left_count - $deduceCount;
                        $box_item->mounted_count -= $deduceCount;
                        $box_item->save();
                    }
                } catch (LogicException $exception) {
                    throw new LogicException($exception->getMessage());
                }
            });
            $log = "储位:{$container_id},类型:{$box_items->container()->type},来源:{$box_items->container()->source},商品:{$commodity_id},下架数量{$count}";
            Helper::writeLog('bulk-scatter', $log);
            return $this->response([],'零星下架成功');
        }
    }
}
