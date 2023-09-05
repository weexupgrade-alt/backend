<?php

namespace App\Console\Commands\Manuals\Data;

use App\BulkOutboundOrderDeliveryBox;
use App\Exceptions\LogicException;
use App\Helper;
use App\PackingMaterial;
use App\WeightConverter;
use Illuminate\Console\Command;

class BulkOutboundOrderDeliveryBoxWeightIdentify extends Command
{
    protected $signature = 'manuals:data:bulk-outbound-order-delivery-box-weight-identify {--save=0}';

    protected $description = '修正大宗出库订单分箱重量';

    public function __construct()
    {
        parent::__construct();
    }

    private function infoAndLog($message)
    {
        $this->line($message);
        Helper::writeLog('bulk-outbound-order-delivery-box-weight-correct', $message);
    }

    public function validate(BulkOutboundOrderDeliveryBox $box)
    {
        if (empty($box->delivery)) {
            $this->line("$box->id 对应的 delivery 不存在");
            return false;
        }

        if (empty($box->delivery->order)) {
            $this->line("$box->id 对应的 order 不存在");
            return false;
        }

        return true;
    }

    public function handle()
    {
        $save = $this->option('save');
        $total = BulkOutboundOrderDeliveryBox::whereNotNull('weight')->count();
        $current = 0;
        $packages = PackingMaterial::all()->keyBy('id');

        // 遍历所有的 大宗箱子
        BulkOutboundOrderDeliveryBox::select(['id','weight','packing_material_id', 'weight_unit','delivery_id'])
            ->with(['delivery'])
            ->whereNotNull('weight')
            ->chunkById(1000, function ($boxes) use ($save, $packages, &$current, $total) {
                $this->infoAndLog("扫描进度: {$current}/{$total}");
                $current += 1000;
                foreach ($boxes as $box) {
                    if (!$this->validate($box)) {
                        continue;
                    }
                    $boxWeight = $box->getAttributes()['weight']; // 数据库中，weight 字段的重量
                    // 这个重量，绝大多数情况下，存的应该是 lb , 用lb转为g 后，与物品+包材 重量进行对比：
                    // 如果误差在 20% 内，用 物品+包材 重量更新 weight 字段，同时更新 weight_unit 为 g
                    // 误差在 20% 的以上，暂时不动
                    // 误差在 300% 以上，列到文件，进行查看
                    $boxWeightLB = (new WeightConverter($boxWeight, 'lb'))->getWeightInUnit('g');
                    try {
                        $logWeight = "";
                        $boxActualWeightWithPackage = $boxActualWeight = 0;
                        foreach ($box->items as $item) {
                            if (!$item->commodity) {
                                throw new LogicException("商品不存在");
                            }
                            $total = $item->commodity->weight * $item->count;
                            $boxActualWeightWithPackage += $total;
                            $boxActualWeight += $total;
                            $logWeight .= "barcode: {$item->commodity->barCode}; weight: {$item->commodity->weight}, count: {$item->count}; total: {$total}";
                        }
                    } catch (\Exception $e) {
                        continue; // 如果抛出异常，则是商品不存在了，应当跳过
                    }
                    $packgeWeight = 0;
                    if ($box->packing_material_id) {
                        $packgeWeight = $packages[$box->packing_material_id]->weight;
                        $boxActualWeightWithPackage += $packgeWeight;
                    }

                    $diffLB = abs($boxWeightLB - $boxActualWeightWithPackage) / $boxActualWeightWithPackage;
                    $diffLBPercent = $diffLB * 100;

                    if ($diffLBPercent <= 20) {
                        if ($save) {
                            $box->weight = $boxActualWeightWithPackage;
                            $box->weight_unit = 'g';
                            $box->save();
                        }
                        $this->infoAndLog("箱子：{$box->id},产品+包材重：{$boxActualWeightWithPackage},weight字段lb转g重：{$boxWeightLB},误差为：{$diffLBPercent}%，更新weight字段为：{$boxActualWeightWithPackage}");
                    } elseif ($diffLBPercent > 300) {
                        $log = "{$box->id},{$box->delivery_id},{$box->delivery->order->orderId},{$box->delivery->order->created_at},{$boxWeight},{$boxWeightLB},{$boxActualWeight},$logWeight,$packgeWeight,{$boxActualWeightWithPackage},$diffLBPercent";
                        file_put_contents(storage_path('logs/bulk-outbound-order-delivery-box-weight-correct.csv'), $log . "\n", FILE_APPEND);
                        $this->infoAndLog($log);
                    }
                }
            });
    }
}
