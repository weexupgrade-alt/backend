<?php

namespace App\Console\Commands\Ones\Commodity;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\InboundOrder;
use App\OutboundOrder;
use App\ReturnOrder;
use App\Services\Business\CommodityMerge\CheckBuCommodityStatus;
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
                'disabled', // 禁用指定产品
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
        } elseif ($type == 'disabled') {
            $this->disabledHandle();
        }
        return self::SUCCESS;
    }

    /**
     * 禁用指定产品
     * @return void
     */
    public function disabledHandle()
    {
        // 在这里调整条件，我这次使用的条件是 barcode条码
        $dataArray = [
//            '8198200003',
//            '8198200002',
//            '8198200001',
//            '8233700001',
//            '8251300004',
//            '8251300002',
//            '8311800002',
//            'X00408NI03',
//            '8138000022',
//            '8138000094',
//            '8138000264',
//            '8157900032',
//            '8157900034',
//            '8157900014',
//            '8157900013',
//            '8168200006',
//            '8168200007',
//            '8168200013',
//            '8185200167',
//            '8185200082',
//            '8185200102',
//            '8185200103',
//            '8185200190',
//            '8185200157',
//            '8185200180',
//            '8185200077',
//            '8185200166',
//            '8185200172',
//            '8185200212',
//            '8185200121',
//            '8185200144',
//            '8185200154',
//            '8185200142',
//            '8185200151',
//            '8185200176',
//            '8185200219',
//            '8185200081',
//            '8185200171',
//            '8185200222',
//            '8185200216',
//            '8185200134',
//            '8185200137',
//            '8185200161',
//            '8185200156',
//            '8185200189',
//            '8185200075',
//            '8185200073',
//            '8185200175',
//            '8185200227',
//            '8185200105',
//            '8185200192',
//            '8185200076',
//            '8185200104',
//            '8185200098',
//            '8185200162',
//            '8185200181',
//            '8185200149',
//            '8185200135',
//            '8185200086',
//            '8185200072',
//            '8185200083',
//            '8185200211',
//            '8185200218',
//            '8185200206',
//            '8185200200',
//            '8185200119',
//            '8185200114',
//            '8185200118',
//            '8185200150',
//            '8185200111',
//            '8185200163',
//            '8185200110',
//            '8185200107',
//            '8185000015',
//            '10001',
//            '8299400001',
//            '8168200019',
//            '8168200020',
//            '8168200021',
//            '8168200022',
//            '8168200024',
//            '8168200032',
//            '8303300118',
//            'X003R99DUZ',
//            'K25',
            '8185200233',
            'P-22',
        ];
        $bar = $this->output->createProgressBar(count($dataArray));
        foreach ($dataArray as $barcode) {
            $commodity = Commodity::query()->where('barCode', $barcode)->first();
            $commodity->state = 'disabled';

            // 如果数据有变更，才进行保存
            if ($commodity->isDirty()) {
                $commodity->save();
            }
            $bar->advance();
        }
        $bar->finish();
    }

    /**
     * 一些产品的业务有阻塞情况，此函数删除阻塞业务
     * @return void
     */
    public function cancelHandle()
    {
        $dataArray = [
            'outbound' => [
                'O825022206240001',
            ],
            'return-order' => [
                'R825022207260005',
                'R825022302240008',
                'R825022303060005',
                'R825022304190001',
                'R825022403040002',
                'R825022403260005',
                'R825022403290012',
            ],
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
                'barcode' => null, 'sku' => 'K3-HOST2024-9',
            ],
        ];
        $bar = $this->output->createProgressBar(count($dataArray));

        foreach ($dataArray as $barcode => $data) {
            $commodity = Commodity::query()->where('barCode', $barcode)->first();
            $newBarcode = $data['barcode'];
            $newSku = $data['sku'];
            if (!empty($newSku)) { /** @phpstan-ignore-line */
                $commodity->SKU = $newSku;
                if (Commodity::query()->where('SKU', $commodity->SKU)->exists()) {
                    throw new LogicException(Helper::trans('commodity.update-user-commodity-barcode-and-sku.sku-exists', ['sku' => $commodity->SKU]));
                }
            }
            if (!empty($newBarcode)) { /** @phpstan-ignore-line */
                $commodity->barCode = $newBarcode;
                if (Commodity::query()->where('barCode', $commodity->barCode)->exists()) {
                    throw new LogicException(Helper::trans('commodity.update-user-commodity-barcode-and-sku.barcode-exists', ['barcode' => $commodity->barCode]));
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
            throw new LogicException(Helper::trans('commodity.update-user-commodity-barcode-and-sku.barcode-exists', ['barcode' => $commodity->barCode]));
        }
        $commodity->save();

        $this->info('729569153215762432 的barCode，往后顺延一位 修改完毕');
    }

    public function deleteHandle()
    {
        $dataArray = [
//            '614343635089100800', // BOX01 8276300024
//            '128927', // B08T655D51 8229700021
            '699181085321465856', // FQCT1906QGR0L  X002MGOM7N
            '699181086315515904', // FQCT1906QGR1L  X002MGOM7N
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
