<?php

namespace App\Console\Commands\Ones;

use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use App\Helper;
use Illuminate\Support\Facades\Redis;

class AddPrefixToRedisKey extends Command
{
    use ConfirmableTrait;

    protected $signature = 'ones:add-prefix-to-redis-key {--dry-run} {--revert}';

    protected $description = '给 Redis Facde 创建的 key 添加前缀';// @codingStandardsIgnoreLine

    public static $keysPattern = [
        'PROPERTY_CHANGE_LOCK_*', // 属性修改锁
        'container_supply', // 流通区补货，自动密集区出库记录
        'BackendTask:running', // 后端任务运行中
        'unpaid-orders-charge-schedule*', // 未扣费订单计划
        'CHARGE_SCHEDULE_NEED_CHECK*',//扣费计划检查
        'recent_shelves_*', // 最近上架商品
        'LOCK_CHECK*', // 扣费计划锁检查
        'artisan_stats*', // artisan 统计
        'artisan:*', // artisan 相关
        'logCache*', // 日志缓存
        'USER_UNCHARGED_*', // 未扣费订单
        'TRUCK_QUERY_OUTDATED', // truck 查询过期
        'ebay_access_token', // ebay 获取 access_token
        'LOCKS:SimpleRoughLock:*', // 锁
        'hybrid_picking_order_job*', // 混合拣货任务
        'SCAN_STRONG_PW*', // 强密码扫描
        'exchange', // 汇率
        //'*-waiting*', // 异步服务等待处理
        //'SEQUENCE_*', // 序列
        //'laravel:*', // laravel 日志
        //'queues:*', // 队列
        //'horizon:*', // horizon
        //'supervisor:*', // supervisor
    ];

    public static string $revertPattern = Helper::REDIS_KEY_PREFIX . '*';
    /**
     * @return void
     */
    public function handle(): void
    {
        // 生产环境时会进行确认询问
        if (! $this->confirmToProceed()) {
            return;
        }

        if ($this->option('revert')) {
            $this->revert();
            return;
        }

        $this->writeLog('start');

        $redis = Redis::connection();

        foreach (self::$keysPattern as $pattern) {
            $this->writeLog('search key: ' . $pattern);
            $cursor = '0';
            while (true) {
                $results = $redis->scan($cursor, ['MATCH' => $pattern,'COUNT' => 100]);
                $cursor = $results[0]; // 新的游标位置
                $keys = $results[1];   // 匹配的键数组
                foreach ($keys as $key) {/** @phpstan-ignore-line */
                    $this->writeLog('key: ' . $key);
                    $newKey = Helper::REDIS_KEY_PREFIX . $key;
                    try {
                        if (! $this->option('dry-run')) {
                            $redis->rename($key, $newKey);
                        }
                        $log = "renamed key: $key to $newKey (dry-run=" . ($this->option('dry-run') ? 'true' : 'false') . ")";
                        $this->writeLog($log);
                    } catch (\Exception $e) {
                        $this->error("Failed to rename key: $key. Error: " . $e->getMessage());
                    }
                }

                if ($cursor === '0') {
                    break;
                }
            }
        }
        $this->writeLog('end');
    }

    public function revert()
    {
        $this->writeLog('start revert');
        $this->writeLog('search key: ' . self::$revertPattern);

        $redis = Redis::connection();
        $cursor = '0';
        while (true) {
            $results = $redis->scan($cursor, ['MATCH' => self::$revertPattern,'COUNT' => 100]);
            $cursor = $results[0]; // 新的游标位置
            $keys = $results[1];   // 匹配的键数组
            foreach ($keys as $key) {/** @phpstan-ignore-line */
                $newKey = str_replace(Helper::REDIS_KEY_PREFIX, '', $key);
                try {
                    if (! $this->option('dry-run')) {
                        $redis->renamenx($key, $newKey);
                    }
                    $log = "renamed key: $key to $newKey (dry-run=" . ($this->option('dry-run') ? 'true' : 'false') . ")";
                    $this->writeLog($log);
                } catch (\Exception $e) {
                    $this->error("Failed to rename key: $key. Error: " . $e->getMessage());
                }
            }
            if ($cursor === '0') {
                break;
            }
        }
        $this->writeLog('end revert');
    }


    public function writeLog($log)
    {
        $file = 'temp';
        $prefix = '[addPrefixToRedisKey] ';
        $log = $prefix . $log;
        Helper::writeLog($file, $log);
        $this->info($log);
    }
}
