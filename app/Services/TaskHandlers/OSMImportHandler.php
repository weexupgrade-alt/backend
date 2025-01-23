<?php

namespace App\Services\TaskHandlers;

use App\Exceptions\LogicException;
use App\Helper;
use App\ImportTask;
use App\OutboundOrder;
use App\WeightConverter;
use Carbon\Carbon;

/**
 * @deprecated
 * 没有被引用到，标记未废弃
 */
class OSMImportHandler extends BaseHandler implements CheckParamsInterface
{
    public function handle(ImportTask $task)
    {
        Helper::deprecatedLog('OSMImportHandler');
        $data = Helper::readCsv($task->getFilePath());

        foreach ($data as $key => $val) {
            $row = array_values($val);
            $order = OutboundOrder::where('tracking_no', $row[0])
                ->where('state', 'sorted')
                ->first();

            if ($order) {
                if ($row[0] !== $row[1]) {
                    // 去掉渠道显性判断 ZIPTO_PS 6. 渠道名称转换，暂时无法去掉
                    if ($order->shipping_channel_key == 'ZIPTO_PS') {
                        $order->shipping_channel_key = 'ZIPTO_LTWT';
                    // 去掉渠道显性判断 ZIPTO_LTWT 6. 渠道名称转换，暂时无法去掉
                    } elseif ($order->shipping_channel_key == 'ZIPTO_LTWT') {
                        $order->shipping_channel_key = 'ZIPTO_PS';
                    // 去掉渠道显性判断 ZIPTO_EXP_PLUS 9. 渠道名称转换，暂时无法去掉
                    } elseif ($order->shipping_channel_key == 'ZIPTO_EXP_PLUS') {
                        $order->shipping_channel_key = 'ZIPTO_EXP';
                    // 去掉渠道显性判断 ZIPTO_EXP 10. 渠道名称转换，暂时无法去掉
                    } elseif ($order->shipping_channel_key == 'ZIPTO_EXP') {
                        $order->shipping_channel_key = 'ZIPTO_EXP_PLUS';
                    }
                }

                echo $row[0] . "<br />";
                //检查商品重量是否匹配渠道要求
                $actual_weight = $row[12];

                $order->actual_weight = (new WeightConverter($actual_weight, 'lb'))->getWeightInUnit('g');
                $order->dimension_unit = 'cm';

                // 保存扫码出库完成时间
                $order->scan_order_at = Carbon::now();

                // 标记数据来源是导入，以区分完全由系统扫描出库的订单
                $order->is_imported = true;

                $order->warehouse_id = $task->params['warehouse_id'];
                $order->state = 'sorted';
                $order->save();

                if ($order->canRunEvent('check_finish')) {
                    $order->runEvent('check_finish');
                }
            }
        }
    }

    public static function checkParams(array $params)
    {
        if (!isset($params['warehouse_id'])) {
            throw new LogicException('请选择仓库');
        }
    }
}
