<?php

namespace App\Console\Commands\Ones\Warehouse3;

use App\Exceptions\LogicException;
use App\Helper;
use App\Warehouse;
use App\WarehousesStorage;
use Godruoyi\Snowflake\LaravelSequenceResolver;
use Godruoyi\Snowflake\Snowflake;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class AddStackStorage1 extends Command
{
    protected $signature = 'ones:warehouse3:add-stack-storage1 {--start=0} {--end=0} {--warehouse=null} {--save=0}';

    protected $description = '储位3.0上线后，仓库新增密集区脚本';

    public $batchDataNum = 2000;

    /**
     * @return void
     * @throws LogicException
     */
    public function handle()
    {
        $start = $this->option('start');
        $end = $this->option('end');
        $warehouseId = $this->option('warehouse');
        $save = intval($this->option('save'));

        if (empty($start)) {
            throw new LogicException('开始储位编号不能为空或者0');
        }
        if (empty($end)) {
            throw new LogicException('结束储位编号不能为空或者0');
        }
        if ($start >= $end) {
            throw new LogicException('开始储位编号不能大于或者等于结束储位编号');
        }
        $start = intval($start);
        $end = intval($end);

        // 查看现在的储位有没有本次新增占用的
        $exists = WarehousesStorage::query()
            ->whereRaw("CAST(container_id as bigint) > $start")
            ->whereRaw("CAST(container_id as bigint) < $end")
            ->where('storage_area', Warehouse::AREA_STACK)
            ->exists();
        if ($exists) {
            throw new LogicException('本次新增储位已经在系统内存在！');
        }

        // 采用每个单独创建的形式，方便审计表保存创建记录，如果后续在灰度测试创建速度太慢，那么可以考虑采用批量的形式来创建
        if ($warehouseId !== null) {
            $warehouseId = intval($warehouseId);
            /** @var mixed|null|Warehouse $warehouse */
            $warehouse = Warehouse::query()
                ->where('id', $warehouseId)
                ->get();
            /** @psalm-suppress UndefinedMagicMethod */
            if ($warehouse->count() <= 0) {
                throw new LogicException('单独选择的仓库：' . $warehouseId . '；没有查到仓库数据');
            }
        } else {
            /** @var mixed|null|Warehouse $warehouse */
            $warehouse = Warehouse::all();
        }

        $this->info('开始新增密集区储位');
        /** @psalm-suppress UndefinedMagicMethod */
        $this->info('仓库数量：' . $warehouse->count());
        Helper::writeLog('warehouse-3-add-stack-storage', '开始新增密集区储位');
        /** @psalm-suppress UndefinedMagicMethod */
        Helper::writeLog('warehouse-3-add-stack-storage', '仓库数量：' . $warehouse->count());

        foreach ($warehouse as $item) {
            $this->info('开始创建仓库：' . $item->id . '；的密集区储位');
            $this->info('预计插入数量：' . ($end - $start));
            $bar = $this->output->createProgressBar($end - $start);
            $tempData = [];
            for ($i = $start; $i <= $end; $i++) {
                $snowflake = new Snowflake(config('snowflake.datacenter_id'), config('snowflake.worker_id'));
                $snowflake->setSequenceResolver(new LaravelSequenceResolver(Cache::store('redis')));

                $tempData[] = [
                    'id' => $snowflake->id(),
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $i,
                    'is_full' => false,
                    'warehouse_id' => $item->id,
                    'container_type' => Warehouse::CONTAINER_AREA_TYPE_DEFAULT,
                    'allow_type' => 'all',
                    'is_transport' => false,
                    'data_type' => 'commodity',
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
                if ($i % $this->batchDataNum == 0) {
                    if ($save === 1) {
                        WarehousesStorage::insert($tempData);
                    }
                    // 步进批量插入数据数量
                    $bar->advance(count($tempData));
                    // 重置数据
                    $tempData = [];
                }
            }
            if (count($tempData) > 0) {
                if ($save === 1) {
                    WarehousesStorage::insert($tempData);
                }
                $bar->advance(count($tempData));
            }
            $bar->finish();
            echo PHP_EOL;
            $this->info('仓库id：' . $item->id . '；' . $start . ' - ' . $end . ' 密集区储位创建完毕');
            Helper::writeLog('warehouse-3-add-stack-storage', '仓库id：' . $item->id . '；' . $start . ' - ' . $end . ' 密集区储位创建完毕');
        }
    }
}
