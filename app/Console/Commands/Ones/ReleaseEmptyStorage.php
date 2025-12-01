<?php

namespace App\Console\Commands\Ones;

use App\Helper;
use App\WarehouseStorage;
use Illuminate\Console\Command;

/**
 * 释放空储位命令
 * 排查和释放已经空了的储位
 */
// @codingStandardsIgnoreStart
class ReleaseEmptyStorage extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'storage:release-empty {--save : 实际执行释放操作，否则只是检查和记录}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '释放空储位 - 找到已经空了的储位并尝试释放';

    private function infoAndLog($message)
    {
        $this->line($message);
        \App\Helper::writeLog('temp', $message);
    }


    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle(): int
    {
        $saveMode = $this->option('save');

        $this->infoAndLog('开始检查空储位...');
        $this->infoAndLog($saveMode ? '模式: 实际释放' : '模式: 仅检查');

        // 查询所有非转运且有商品的储位
        $containers = WarehouseStorage::where('is_transport', false)
            ->whereNotNull('commodity_id')
            ->cursor();

        $emptyStorageCount = 0;
        $releasedCount = 0;
        $errorCount = 0;

        $bar = $this->output->createProgressBar($containers->count());
        $bar->start();

        foreach ($containers as $container) {
            $bar->advance();

            // 检查储位是否为空
            if ($container->getTotalMountedCountAttribute() == 0) {
                $this->infoAndLog("开始释放储位：{$container->id} {$container->container_id})");
                $emptyStorageCount++;

                $logData = [
                    'id' => $container->id,
                    'container_id' => $container->container_id,
                    'commodity_id' => $container->commodity_id,
                    'total_mounted_count' => $container->getTotalMountedCountAttribute(),
                    'area' => $container->storage_area,
                    'warehouse_id' => $container->warehouse_id,
                ];

                if ($saveMode) {
                    // 实际释放储位
                    try {
                        Helper::writeLog("storage_release", $logData);

                        // 尝试释放储位
                        $container->tryRelease();

                        $releasedCount++;
                        Helper::writeLog("storage_release", $logData);
                    } catch (\Throwable $e) {
                        $errorCount++;
                        $logData['error'] = $e->getMessage();
                        Helper::writeLog("storage_release", $logData);

                        $this->infoAndLog("释放储位失败 ID: {$container->id}, 错误: " . $e->getMessage());
                    }
                } else {
                    // 仅记录空储位信息
                    Helper::writeLog("storage_release", $logData);
                }
            }
        }

        $bar->finish();

        // 输出统计信息
        $this->infoAndLog("检查完成!");
        $this->infoAndLog("发现空储位数量: {$emptyStorageCount}");

        if ($saveMode) {
            $this->infoAndLog("成功释放数量: {$releasedCount}");
            if ($errorCount > 0) {
                $this->infoAndLog("释放失败数量: {$errorCount}");
            }
        }
        return 0;
    }
}

//@codingStandardsIgnoreEnd
