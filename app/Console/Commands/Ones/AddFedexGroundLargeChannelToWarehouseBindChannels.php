<?php

namespace App\Console\Commands\Ones;

use App\Helper;
use App\Models\WarehouseBindChannel;
use Illuminate\Console\Command;

class AddFedexGroundLargeChannelToWarehouseBindChannels extends Command
{
    protected $signature = 'ones:add-fedex-ground-large-channel-to-warehouse-bind-channels';

    protected $description = '一次性脚本，新增Fedex大货地面服务到仓库绑定渠道表';

    public function handle(): void
    {
        $channelKey = 'FedEx_GRD_LARGE';
        $warehouses = [1,2,3,11];
        $this->line('开始添加FedEx_GRD_LARGE到 warehouse_bind_channels');
        foreach ($warehouses as $warehouse_id) {
            $count = WarehouseBindChannel::where('channel_key', $channelKey)->where('warehouse_id', $warehouse_id)->count();
            if ($count < 1) {
                $model = new WarehouseBindChannel();
                $model->channel_key = $channelKey;
                $model->warehouse_id = $warehouse_id;
                $model->save();
                $msg = "添加{$channelKey}到仓库:{$warehouse_id}成功";
                $this->line($msg);
                Helper::writeLog('debug', $msg);
            } else {
                $this->line("{$channelKey}在仓库:{$warehouse_id}已有记录");
            }
        }
        $this->line('添加绑定关系完成');
    }
}
