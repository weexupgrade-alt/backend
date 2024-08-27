<?php

namespace App\Console\Commands\Ones\Warehouse3;

use App\Helper;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\Services\DataType\Scopes\DataTypeScope;
use App\Services\Notify\Feishu;
use App\WarehousesStorage;
use Illuminate\Console\Command;

/**
 * 储位锁定和储位最老批次时间字段检测和修复脚本
 */
class CheckContainerBackLog extends Command
{
    protected $signature = 'storage3:check-container-backlog';

    protected $description = '储位锁定和储位最老批次时间字段检测和修复脚本';

    public function handle()
    {
        //根据配置切换到主从DB，读自动到从库，写自动到主库
        Helper::switchReadDatabase(true);

        $log = 'check-container-backlog';
        Helper::writeLog($log, '开始检测储位锁定和储位最老批次时间字段');
        $containers = WarehousesStorage::whereNotNull('commodity_id')
            ->withoutGlobalScope(DataTypeScope::class) // 这样同时读取到大宗和小包的储位
            ->where('updated_at', '>', now()->subDays(60)) // 只检测近期内有变动的储位就可以，全面检测耗费较多资源
            ->where('is_transport', false) // 不用检测转运储位
            ->cursor();
        foreach ($containers as $container) {
            Helper::writeLog($log, "开始检测储位 $container->id , $container->container_id , $container->warehouse_id");
            $this->checkStorage($container, $log);
        }
        Helper::writeLog($log, '检测储位锁定和储位最老批次时间字段结束');
    }

    /**
     * @param $container
     * @param $log
     * @return void
     * 检测小包储位
     */
    public function checkStorage($container, $log)
    {
        // 校验储位的最老批次对不对
        $batches = $container->storageCommodity()
            ->withoutGlobalScope(DataTypeScope::class) // 这样不管小包还是大宗，都能拿到批次
            ->cursor();
        foreach ($batches as $batch) {
            $batch->refresh();
            $lockSum = $batch->backlogsDraft()->sum('count');
            Helper::writeLog($log, "当前批次：$batch->id, 锁定数量：$lockSum, 库存数量：$batch->mounted_count");
            if ($lockSum < $batch->mounted_count) {
                // 如果当前批次未有全部锁定，那么储位的最老批次应当是 当前批次
                if (
                    $container->take_batch_id != $batch->id &&
                    $container->take_batch_time != $batch->put_on_at && $container->refresh()->take_batch_time != $batch->put_on_at
                ) { // 也许这个储位有多个批次上架时间是一样的，所以必须要判断下最老批次时间
                    Helper::writeLog($log, '储位：' . $container->id . ' ' . $container->container_id . '；批次：' . $batch->id .
                    '；锁定数量：' . $lockSum . '；批次数量：' . $batch->mounted_count);
                    $message = "储位： $container->id  $container->container_id ；最老批次应该为：{$batch->id} ( {$batch->put_on_at} ) ；但记录为 {$container->take_batch_id} ({$container->take_batch_time})";
                    Helper::writeLog($log, $message);
                    Feishu::sendNotifyText($message, Feishu::LEVEL_ERROR, [
                        Feishu::TAG_STORAGE
                    ]);
                }
                break;
            } elseif ($lockSum > $batch->mounted_count) {
                $message = "储位： $container->id  $container->container_id 的批次 $batch->id, 锁定数量：$lockSum , 超过批次数量: $batch->mounted_count ";
                Helper::writeLog($log, $message);
                Feishu::sendNotifyText($message, Feishu::LEVEL_ERROR, [
                    Feishu::TAG_STORAGE
                ]);
            }
        }

        // 从储位的角度来看，如果其为 null 了，那么锁定的数量，应当等于当前的库存数量
        if ($container->take_batch_id === null) {
            $lockCount = WarehousesStorageCommoditiesBacklog::where([
                'warehouses_storages_id' => $container->id,
                'status' => WarehousesStorageCommoditiesBacklog::STATUS_DRAFT,
            ])->sum('count');
            if ($lockCount !== $container->getTotalMountedCountAttribute()) {
                $message = '储位：' . $container->id . ' ' . $container->container_id . ' 最老批次为 null，但当前锁定数量：' . $lockCount . ' 库存数量：' . $container->getTotalMountedCountAttribute();
                Helper::writeLog($log, $message);
                Feishu::sendNotifyText($message, Feishu::LEVEL_ERROR, [
                    Feishu::TAG_STORAGE
                ]);
            }
        }
    }
}
