<?php

namespace App\Console\Commands\Ones\Commodity;

use App\Commodity;
use App\Exceptions\LogicException;
use App\InboundOrder;
use App\OutboundOrder;
use App\ReturnOrder;
use App\Services\CommodityMerge\CheckBuCommodityStatus;
use App\WarehouseStorageBoxCommodity;
use Illuminate\Console\Command;

class UpdateUserCommodityBarcodeAndSku extends Command
{
    protected $signature = 'ones:commodity:update-user-commodity-barcode-and-sku {--type=1}';

    protected $description = '根据群内文件，变动用户部分产品数据';

    public function handle()
    {
        $type = $this->option('type');

        if (
            !in_array($type, [
                'delete',
                'update',
                'cancel', // 作废历史业务
            ])
        ) {
            $this->error('请填写正确的 type');
            return self::FAILURE;
        };

        if ($type == 'update') {
            // 进行修改 sku  和 barcode 的操作
            $this->updateHandle();
        } elseif ($type == 'delete') {
            // 进行产品软删的操作
            $this->deleteHandle();
        } elseif ($type == 'cancel') {
            // 进行产品作废的操作
            $this->cancelHandle();
        }
        return self::SUCCESS;
    }

    /**
     * 一些产品的业务有阻塞情况，此函数删除阻塞业务
     * @return void
     */
    public function cancelHandle()
    {
        $dataArray = [
//            'outbound' => [
//                'O800032105100002',
//                'O800032105100004',
//                'O800032204120002',
//                'O800032204130008',
//                'O800032105100005',
//                'O827122501100001',
//                'O825392210120001',
//                'O825392211220001',
//                'O825392302030001',
//                'O825392306260001',
//                'O818822112240001',
//                'O800002406070006',
//                'O800002406070007',
//                'O800002406070008',
//                'O800002406070009',
//                'O800002406140001',
//                'O800002401170001',
//            ],
//            'return-order' => [
//                'R800031709110005',
//                'R800032005050006',
//                'R800032005220086',
//                'R826932312110001',
//            ],
//            'warehouse-entry' => [
//                'A825392305230001',
//                'A825392306010001',
//            ]
        ];
        foreach ($dataArray as $bu => $orderIds) {
            foreach ($orderIds as $orderId) {
                switch ($bu) {
                    case 'outbound':
                        $order = OutboundOrder::query()->where('orderId', $orderId)->first();
                        $order->delete();
                        echo PHP_EOL;
                        $this->info("{$orderId} 删除成功");
                        break;
                    case 'return-order':
                        $order = ReturnOrder::query()->where('orderId', $orderId)->first();
                        $order->delete();
                        echo PHP_EOL;
                        $this->info("{$orderId} 删除成功");
                        break;
                    case 'warehouse-entry':
                        $order = InboundOrder::query()->where('entryId', $orderId)->first();
                        $order->delete();
                        echo PHP_EOL;
                        $this->info("{$orderId} 删除成功");
                        break;
                    default:
                        echo PHP_EOL;
                        $this->warn("{$bu} 不存在");
                        break;
                }
            }
        }
    }

    public function updateHandle()
    {
        $dataArray = [
            '8235000451' => [
                'barcode' => null,'sku' => 'K3-HOST2024-9',
            ],
        ];
        $bar = $this->output->createProgressBar(count($dataArray));

        foreach ($dataArray as $barcode => $data) {
            $commodity = Commodity::query()->where('barCode', $barcode)->first();
            $newBarcode = $data['barcode'];
            $newSku = $data['sku'];
            if (!empty($newSku)) {
                $commodity->SKU = $newSku;
                if (Commodity::query()->where('SKU', $commodity->SKU)->exists()) {
                    throw new LogicException("SKU：{$commodity->SKU} 已存在，请重新填写");
                }
            }
            if (!empty($newBarcode)) {
                $commodity->barCode = $newBarcode;
                if (Commodity::query()->where('barCode', $commodity->barCode)->exists()) {
                    throw new LogicException("barCode：{$commodity->barCode} 已存在，请重新填写");
                }
            }
            if ($commodity->isDirty()) {
                $commodity->save();
            }
            $bar->advance();
        }
        echo PHP_EOL;
        $bar->finish();

        $this->info('开始单独修改 729569153215762432 的barCode，往后顺延一位');
        // 单独修改一个产品的barCode，自增后延一位。
        $commodity = Commodity::query()->find('729569153215762432');
        $commodity->barCode = Commodity::calcBarCode($commodity->user_id);
        if (Commodity::query()->where('barCode', $commodity->barCode)->exists()) {
            throw new LogicException("barCode：{$commodity->barCode} 已存在，请重新填写");
        }
        $commodity->save();

        $this->info('729569153215762432 的barCode，往后顺延一位 修改完毕');
    }

    public function deleteHandle()
    {
        $dataArray = [
//            '614343635089100800', // BOX01 8276300024
            '128927', // B08T655D51 8229700021
//            '699181085321465856', // FQCT1906QGR0L  X002MGOM7N
//            '699181086315515904', // FQCT1906QGR1L  X002MGOM7N
        ];
        $bar = $this->output->createProgressBar(count($dataArray));
        foreach ($dataArray as $id) {
            // 回滚删除代码
//            $commodity = Commodity::query()->withTrashed()->where('barCode', $barcode)->first();
//            $commodity->deleted_at = null;
//            if ($commodity->isDirty()) {
//                $commodity->save();
//            }
            $commodity = Commodity::query()->withTrashed()->find($id);

            if (empty($commodity)) {
                echo PHP_EOL;
                $this->warn('没有查找到产品信息：' . $id);
                continue;
            }
            // 首先查看这些产品 有没有 业务占用， 有业务占用的提醒之后 跳过
            $queryManager = new CheckBuCommodityStatus($commodity->id);
            // 使用同步查询
            $queryManager->setAsync(false);
            // 检查业务占用情况
            $queryManager->checkAll();
            $result = $queryManager->result;
            $log = $queryManager->log;
            if (count($result) == 0) {
                // 查一下是否有库存占用
                $storageExists = WarehouseStorageBoxCommodity::query()
                    ->where('commodity_id', $commodity->id)
                    ->where('mounted_count', '>', 0)
                    ->exists();

                // 没有库存的话可以删除
                if ($storageExists) {
                    echo PHP_EOL;
                    $this->warn('存在库存占用：产品条码：' . $commodity->barCode);
                } else {
                    $commodity->delete();
                }
            } else {
                echo PHP_EOL;
                // 有冲突，提醒出来
                $this->warn('存在冲突：产品条码：' . $commodity->barCode);
                print_r($log);
            }
            $bar->advance();
        }
        echo PHP_EOL;
        $bar->finish();
    }
}
