<?php

namespace App\Console\Commands\Manuals\Data;

use App\BulkOutboundOrderDeliveryBox;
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
        \App\Helper::writeLog('bulk-outbound-order-delivery-box-weight-correct', $message);
    }

    public function validate(BulkOutboundOrderDeliveryBox $box)
    {
        if (empty($box->delivery) || empty($box->delivery->order)) {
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
        BulkOutboundOrderDeliveryBox::whereNotNull('weight')->with(['delivery'])
            ->chunkById(100, function ($boxes) use ($save, $packages, &$current, $total) {
                $this->infoAndLog("扫描进度: {$current}/{$total}");
                $current += 100;
                foreach ($boxes as $box) {
                    if (!$this->validate($box)) {
                        continue;
                    }
                    $boxWeight = $box->getAttributes()['weight']; // 数据库中，weight 字段的重量
                    // 这个重量，绝大多数情况下，存的应该是 lb , 很少数可能是 g 或者 乱填的
                    // 正常来说，重量应该与箱子内物品重量 + 包材，大致相等（可能不绝对相等，因为如果自动分箱管理员称重可能有误差，或者商品重量被修改过了）
                    // 所以先分别假设 boxWeight 单位为 lb 和 g , 然后与箱子物品重量+包材重量比较，如果lb或者g重量相差不大，就可认为是这个单位；
                    // 否则就无法确定，记录到文件，人工查看
                    $boxWeightLB = (new WeightConverter($boxWeight, 'lb'))->getWeightInUnit('g');
                    $boxWeightG = $boxWeight;
                    try {
                        $boxActualWeight = $box->calculateBoxTotalWeight();
                    } catch (\Exception $e) {
                        continue; // 如果抛出异常，则是商品不存在了，应当跳过
                    }
                    if ($box->packing_material_id) {
                        $boxActualWeight += $packages[$box->packing_material_id]->weight;
                    }

                    $diffLB = abs($boxWeightLB - $boxActualWeight) / $boxActualWeight;
                    $diffG = abs($boxWeightG - $boxActualWeight) / $boxActualWeight;

                    // 如果 g 或者 lb 有一个误差在10%以内，可以认为是这个单位
                    if ($diffLB < 0.1 || $diffG < 0.1) {
                        $box->weight_unit = $diffLB < $diffG ? 'lb' : 'g';
                        if ($save) {
                            $box->save();
                        }
                        $this->infoAndLog("箱子 {$box->id} 确认到 weight 单位，应当是" . $box->weight_unit);
                    } else {
                        // 如果误差超过10%，则无法确定，先记录到 csv 文件中，然后人工确认和修正
                        $this->infoAndLog("箱子 {$box->id} 无法确认 weight 单位");
                        $info = "{$box->id},{$box->delivery->order->orderId},{$box->weight},$boxWeightLB,{$boxActualWeight}g,{$diffLB},{$diffG}";
                        file_put_contents(storage_path('logs/bulk-outbound-order-delivery-box-weight-correct.csv'), $info . "\n", FILE_APPEND);
                    }
                }
            });
    }
}
