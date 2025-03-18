<?php

namespace App\Console\Commands\Manuals\Import;

use App\Helper;
use App\OutboundOrder;
use App\WeightConverter;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Storage;

/**
 * ImportOSMOrder
 */
class ImportOSMOrder extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:import:osm-order {--warehouseid=0} {--save=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '导入OSM订单';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        $warehouseId = $this->option('warehouseid');

        if ($warehouseId == 0) {
            return;
        }

        $today = Carbon::now()->format('Ymd');
        $files = Storage::disk('local')->files('imports' . $today);

        foreach ($files as $file) {
            $fileName = storage_path("/app/{$file}");
            $data = Helper::readCsv($fileName);

            foreach ($data as $val) {
                $row = array_values($val);
                $order = OutboundOrder::decideTrashed()->where('tracking_no', $row[0])
                    ->where('state', 'sorted')
                    ->first();
                if ($order) {
                    if ($row[0] !== $row[1]) {
                        // 去掉渠道显性判断 ZIPTO_PS 1. 渠道名称转换，暂时无法去掉
                        if ($order->shipping_channel_key == 'ZIPTO_PS') {
                            $order->shipping_channel_key = 'ZIPTO_LTWT';
                        } elseif (
                            // 去掉渠道显性判断 ZIPTO_LTWT 2. 渠道名称转换，暂时无法去掉
                            $order->shipping_channel_key == 'ZIPTO_LTWT'
                        ) {
                            $order->shipping_channel_key = 'ZIPTO_PS';
                        } elseif (
                            // 去掉渠道显性判断 ZIPTO_EXP_PLUS 2. 渠道名称转换，暂时无法去掉
                            $order->shipping_channel_key == 'ZIPTO_EXP_PLUS'
                        ) {
                            $order->shipping_channel_key = 'ZIPTO_EXP';
                        // 去掉渠道显性判断 ZIPTO_EXP 3. 渠道名称转换，暂时无法去掉
                        } elseif ($order->shipping_channel_key == 'ZIPTO_EXP') {
                            $order->shipping_channel_key = 'ZIPTO_EXP_PLUS';
                        }
                    }

                    echo $row[0] . '<br />';
                    //检查商品重量是否匹配渠道要求
                    $actual_weight = $row[12];

                    // note: 如果导出的数据中， $row[12] 的重量为 lb ，才需要转换为 g ； 也许这个脚本是废弃了
                    $order->actual_weight =  (new WeightConverter($actual_weight, 'lb'))->getWeightInUnit('g');
                    $order->dimension_unit = 'cm';

                    // 保存扫码出库完成时间
                    $order->scan_order_at = Carbon::now();

                    // 标记数据来源是导入，以区分完全由系统扫描出库的订单
                    $order->is_imported = true;

                    $order->warehouse_id = intval($warehouseId);
                    $order->state = 'sorted';
                    $order->save();

                    if ($order->canRunEvent('check_finish')) {
                        $order->runEvent('check_finish');
                    }
                }
            }
        }
    }
}
