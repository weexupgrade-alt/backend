<?php

namespace App\Console\Commands\Ones\Warehouse3;

use App\Exceptions\LogicException;
use App\Helper;
use App\Warehouse;
use App\WarehouseStorage;
use Godruoyi\Snowflake\LaravelSequenceResolver;
use Godruoyi\Snowflake\Snowflake;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

// @codingStandardsIgnoreStart
class AddStackStorage1 extends Command
{
    protected $signature = 'ones:warehouse3:add-stack-storage1 {--start=0} {--end=0} {--warehouse=null} {--area=null} {--save=0} {--layer=1}';

    protected $description = '储位3.0上线后，仓库新增储位脚本';

    public $batchDataNum = 2000;

    public $storageArea = '';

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
        $storageArea = $this->option('area');
        $layer = $this->option('layer', 1);

        if ($storageArea == 'stack') {
            $this->storageArea = Warehouse::AREA_STACK;
        } elseif ($storageArea == 'rack') {
            $this->storageArea = Warehouse::AREA_RACK;
        }

        if (empty($this->storageArea)) {
            throw new LogicException(Helper::trans('warehouse3.add-stack-storage1.storage-type-required'));
        }

        if (empty($start)) {
            throw new LogicException(Helper::trans('warehouse3.add-stack-storage1.start-number-required'));
        }
        if (empty($end)) {
            throw new LogicException(Helper::trans('warehouse3.add-stack-storage1.end-number-required'));
        }
        if ($start >= $end) {
            throw new LogicException(Helper::trans('warehouse3.add-stack-storage1.start-gt-end'));
        }
        $start = intval($start);
        $end = intval($end);

        // 查看现在的储位有没有本次新增占用的
        $exists = WarehouseStorage::query()
            ->whereRaw("CAST(container_id as bigint) >= $start")
            ->whereRaw("CAST(container_id as bigint) <= $end")
            ->where('storage_area', $this->storageArea)
            ->where('warehouse_id', $warehouseId)
            ->exists();
        if ($exists) {
            throw new LogicException(Helper::trans('warehouse3.add-stack-storage1.storage-exists', ['warehouseId' => $warehouseId]));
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
                throw new LogicException(Helper::trans('warehouse3.add-stack-storage1.warehouse-not-found', ['warehouseId' => $warehouseId]));
            }
        } else {
            /** @var mixed|null|Warehouse $warehouse */
            $warehouse = Warehouse::all();
        }

        $this->info('开始新增' . $this->storageArea . '区储位');
        /** @psalm-suppress UndefinedMagicMethod */
        $this->info('仓库数量：' . $warehouse->count());
        Helper::writeLog('warehouse-3-add-stack-storage', '开始新增' . $this->storageArea . '区储位');
        /** @psalm-suppress UndefinedMagicMethod */
        Helper::writeLog('warehouse-3-add-stack-storage', '仓库数量：' . $warehouse->count());

        foreach ($warehouse as $item) {
            $this->info('开始创建仓库：' . $item->id . '；的' . $this->storageArea . '区储位');
            $this->info('预计插入数量：' . ($end - $start));
            $bar = $this->output->createProgressBar($end - $start);
            $tempData = [];
            for ($i = $start; $i <= $end; $i++) {
                $snowflake = new Snowflake(config('snowflake.datacenter_id'), config('snowflake.worker_id'));
                $snowflake->setSequenceResolver(new LaravelSequenceResolver(Cache::store('redis')));

                $tempData[] = [
                    'id' => $snowflake->id(),
                    'storage_area' => $this->storageArea,
                    'container_id' => $i,
                    'is_full' => false,
                    'warehouse_id' => $item->id,
                    'container_type' => Warehouse::CONTAINER_AREA_TYPE_DEFAULT,
                    'allow_type' => 'all',
                    'is_transport' => false,
                    'layer' => $layer,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
                if ($i % $this->batchDataNum == 0) {
                    if ($save === 1) {
                        WarehouseStorage::insert($tempData);
                    }
                    // 步进批量插入数据数量
                    $bar->advance(count($tempData));
                    // 重置数据
                    $tempData = [];
                }
            }
            if (count($tempData) > 0) {
                if ($save === 1) {
                    WarehouseStorage::insert($tempData);
                }
                $bar->advance(count($tempData));
            }
            $bar->finish();
            echo PHP_EOL;
            $log = '仓库id：' . $item->id . '；' . $start . ' - ' . $end . ' ' . $this->storageArea . '区储位创建完毕';
            $this->info($log);
            Helper::writeLog('warehouse-3-add-stack-storage', $log);
        }
    }
}
// @codingStandardsIgnoreEnd
