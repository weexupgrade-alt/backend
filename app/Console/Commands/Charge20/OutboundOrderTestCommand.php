<?php

namespace App\Console\Commands\Charge20;

use App\BulkWarehouseEntry;
use App\Commodity;
use App\Helper;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\PackingMaterial;
use App\WarehouseEntry;
use App\WarehouseEntryBox;
use App\WarehouseEntryBoxItem;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Class CommodityTypeTestCommand
 * @package App\Console\Commands
 * 小包出测试脚本
 */
class OutboundOrderTestCommand extends Command
{
    protected $signature = 'test:outbound-order';

    protected $description = '测试小包出库单';


    public function handle()
    {
        //获取测试小包商品

        $commodities = Commodity::where('SKU', 'like', 'STORAGE_20_TEST_' . '%')->get();
        foreach ($commodities  as $commodity) {

            $outboundOrder = factory(OutboundOrder::class)->create([
                'user_id' => 81001,
                'warehouse_id' => $commodity->warehouse_id,
                'shipping_channel_key' => 'FedEx'
            ]);

            $outboundOrder->state = 'sorted';
            $outboundOrder->save();

            $orderItem = factory(OrderItem::class)->create([
                'orderable_id' => $outboundOrder->id,
                'count' => 1,
                'commodity_id' => $commodity->id
            ]);

            $orderAddress = factory(OrderAddress::class)->create([
                'orderable_id' => $outboundOrder->id,
            ]);



            try {
                $order = OutboundOrder::decideTrashed()->find($outboundOrder->id);
                //检查商品重量是否匹配渠道要求
                $actualWeight = 10;
                // ZIPTO_USPS渠道 客户传的重量与实际重量 取大的重量为扫描重量
                // 因为出口易以客户传的重量扣费
                if ($order->shipping_channel_key == "ZIPTO_USPS" && $order->weight) {
                    $actualWeight = max($actualWeight, $order->weight);
                }

                $actualLength = 10;
                $actualWidth  = 10;
                $actualHeight = 10;
                if (!$actualWeight || !$actualWidth || !$actualHeight) {
                    $actualLength = $actualWidth = $actualHeight = null;
                }
                // 长边取最长边
                $maxLength = max($actualLength,$actualWidth,$actualHeight);
                if ($actualLength != $maxLength) {
                    $scanParams = [$actualLength,$actualWidth,$actualHeight];
                    rsort($scanParams);
                    list($actualLength,$actualWidth,$actualHeight) = $scanParams;
                }


                $order->validateOrderItems();
                $order->validateShippingChannel(true, [
                    'width' => $actualWidth,
                    'length' => $actualLength,
                    'height' => $actualHeight,
                    'weight' => $actualWeight,
                ]);

                $material = null;
                $materialId = '';

                if (!$materialId && $order->is_package) {
                    return $this->response([], '客户要求包材', 404);
                } elseif ($materialId) {
                    $material = PackingMaterial::find($materialId);
                }

                \DB::transaction(function () use (&$order, $material, $actualWeight, $actualLength, $actualWidth, $actualHeight) {
                    if ($material) {
                        $order->packing_charge = $material->charge;
                        $order->actual_height = $material->height;
                        $order->actual_width = $material->width;
                        $order->actual_length = $material->length;
                        $order->package_id = $material->id;
                        $order->dimension_unit = 'in';
                    } else {
                        $order->packing_charge = 0;
                        $order->package_id = 0;
                    }

                    $order->actual_weight = $actualWeight;
                    $order->actual_length = $actualLength;
                    $order->actual_width = $actualWidth;
                    $order->actual_height = $actualHeight;

                    // 保存扫码出库完成时间
                    $order->scan_order_at  = \Carbon\Carbon::now();
                    $order->dimension_unit = 'cm';
                    $order->save();

                    // 恢复已删除的订单
                    if (!is_null($order->deleted_at)) {
                        $order->restore();
                    }

                    if ($order->canRunEvent('check_finish')) {
                        $order->runEvent('check_finish');
                    }
                });

                $order->charge();
                // $log = "entryId: {$warehouseEntry->entryId}, 上架商品: 上架时间: {$time}, 上架储位: {$res['rack']['container_id']}, 上架数量: {$res['rack']['fitting_count']}";
                // Helper::writeLog('warehouse-entry-test', $log);
            } catch (\Exception $exception) {
                Helper::writeLog('warehouse-entry-test-error', $exception->getFile() . ':' . $exception->getLine() . ':' . $exception->getMessage());
            }
        }
    }
}
