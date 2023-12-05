<?php

namespace App\Console\Commands\Ones\Currency;

use App\Models\WarehouseBindChannel;
use App\ShippingChannel;

class ChangeCadWarehouseChannel extends \Illuminate\Console\Command
{
    protected $signature = 'ones:change-cad-warehouse-channel {--warehouseId=9,12}';

    protected $description = '一次性脚本，加币上线之后修改加币仓库对应绑定的渠道数据';

    public function handle(): void
    {
        // 查找到对应仓库以绑定的渠道
        $warehouseIdStr = $this->option('warehouseId');
        $warehouseIds = explode(',', $warehouseIdStr);

        InitCadCurrencyData::message("-----------------------\n【提示】开始处理仓库绑定的渠道");

        foreach ($warehouseIds as $warehouseId) {
            InitCadCurrencyData::message('【提示】开始处理' . $warehouseId . '号仓库');
            // 删除对应仓库绑定的渠道
            $bindModel = WarehouseBindChannel::query()->where('warehouse_id', $warehouseId)->get();
            $channelKeys = $bindModel->pluck('channel_key')->toArray();
            InitCadCurrencyData::message('【仓库绑定渠道】' . $warehouseId . '号仓库绑定的渠道有：' . implode(',', $channelKeys));
            foreach ($bindModel as $model) {
                InitCadCurrencyData::message('【仓库绑定渠道】【删除】' . $warehouseId . '号仓库开始删除渠道：' . $model->channel_key);
                $model->delete();
            }
            InitCadCurrencyData::message('【仓库绑定渠道】【删除】' . $warehouseId . '号仓库原有渠道删除完毕');
        }

        // 拿取所有渠道
        $channelLists = ShippingChannel::all();
        // 开始新增仓库的渠道
        foreach ($warehouseIds as $warehouseId) {
            foreach ($channelLists as $channelList) {
                $channel_key = $channelList->toArray()['key'];
                if ($channel_key == 'POST_CAD' || $channel_key == 'UPS_CAD_GRD' || $channel_key == 'PAC_SS') {
                    InitCadCurrencyData::message('【仓库绑定渠道】【新增】' . $warehouseId . '号仓库开始新增渠道：' . $channel_key);
                    $bindModel = new WarehouseBindChannel();
                    $bindModel->channel_key = $channel_key;
                    $bindModel->warehouse_id = intval($warehouseId);
                    $bindModel->save();
                }
            }
            InitCadCurrencyData::message('【仓库绑定渠道】【新增】' . $warehouseId . '号仓库新增渠道完毕');
        }
    }
}
