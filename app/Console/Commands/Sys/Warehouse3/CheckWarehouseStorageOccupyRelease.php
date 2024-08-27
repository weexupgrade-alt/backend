<?php

namespace App\Console\Commands\Sys\Warehouse3;

use App\BulkStorageBoxItem;
use App\Commodity;
use App\Helper;
use App\Services\DataType\Scopes\DataTypeScope;
use App\Services\Notify\Feishu;
use App\Warehouse;
use App\WarehouseCommoditiesArea;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Illuminate\Console\Command;

class CheckWarehouseStorageOccupyRelease extends Command
{
    protected $signature = 'manuals:warehouse3:check-warehouses-storage-occupy-release {--sendType=print}';

    protected $description = '储位3.0相关检测脚本，从两个方面来检测数据准确性，1. 从批次去反查储位，查看数据是否准确，2. 从储位去反查批次数据是否准确';

    public $chunkNum = 1000;
    public $log = [];

    public function handle()
    {
        //根据配置切换到主从DB，读自动到从库，写自动到主库
        Helper::switchReadDatabase(true);

        $this->info('开始进行检测. . .');
        // 从批次来查
        $this->checkWarehouseStorageCommodity();
        // 从储位来查
        $this->checkWarehouseStorage();

        $sendType = $this->option('sendType');
        if ($sendType == 'feiShu') {
            // 推送数据到飞书
            if (count($this->log) > 0) {
                $msg = implode("\n", $this->log);
                $title = "检测储位、批次数据时发现以下问题，请及时处理：" . "\n";
                $title .= "---------------------------" . "\n";
                $msg = $title . $msg;
                Feishu::sendNotifyText($msg, Feishu::LEVEL_CRITICAL, [
                    Feishu::TAG_STORAGE
                ]);
            }
        }
        $this->info('检测完毕');
    }

    /**
     * 从拥有数量的批次去查询储位表的数据是否正常，这种检测主要是为了检测，储位释放了， 但是批次数据中依然有商品
     * @return void
     */
    public function checkWarehouseStorageCommodity()
    {
        WarehousesStorageCommodity::query()
            ->withoutGlobalScope(DataTypeScope::class)
            ->where('mounted_count', '>', 0)
            ->groupBy(['commodity_id', 'warehouse_id', 'id'])
            ->chunkById($this->chunkNum, function ($rows) {
                // 去查询对应的储位是否绑定的有此商品
                foreach ($rows as $row) {
                    $exist = WarehousesStorage::query()
                        ->withoutGlobalScope(DataTypeScope::class)
                        ->where('warehouse_id', $row->warehouse_id)
                        ->where('commodity_id', $row->commodity_id)
                        ->where('container_id', $row->container_id)
                        ->exists();
                    if (!$exist) {
                        // 要判断下，如果是大宗转运储位，因为没有批次里面填充 container_id / warehouse_id 等字段，前面读不到储位是正常的，跳过
                        if ($row->data_type == 'bulk_commodity') {
                            /** @var BulkStorageBoxItem $item */
                            $item = BulkStorageBoxItem::find($row->id);
                            if ($item && $item->box && $item->box->container && $item->box->container->is_transport) { /** @phpstan-ignore-line */
                                continue;
                            }
                        }
                        /** @var Commodity $commodity */
                        $commodity = Commodity::query()->withoutGlobalScope(DataTypeScope::class)->find($row->commodity_id);
                        if ($commodity->state === 'disabled') {
                            continue;
                        }
                        // 如果不存在则报错
                        $msg = "商品ID：" . $row->commodity_id . '；在批次表中有库存数据，批次id：' . $row->id . '；但是没有占据储位！请检查';
                        $this->log[] = $msg;
                        $this->error($msg);
                    }
                }
            });
    }

    // 检查储位表中如果有数据，去查看批次表是否正常， 这种检测主要为了检测，商品已经下架空了， 但是储位还被占据的情况
    public function checkWarehouseStorage()
    {
        WarehousesStorage::query()
            ->withoutGlobalScope(DataTypeScope::class) // 这样不管大宗还是小包储位，都能查到
            ->whereNotNull('commodity_id')
            ->chunkById($this->chunkNum, function ($rows) {
                foreach ($rows as $row) {
                    // 去反查批次
                    $exist = WarehousesStorageCommodity::query()
                        ->withoutGlobalScope(DataTypeScope::class) // 这样不管大宗还是小包批次，都能查到
                        ->where('mounted_count', '>', 0)
                        ->where('warehouse_id', $row->warehouse_id)
                        ->where('container_id', $row->container_id)
                        ->exists();

                    if (!$exist) {
                        //检查是否还有密集区，有就跳过这种情况。因为：流通区发货商品，如果还有密集区库存，即使流通区空了，也不能释放流通区储位。
                        if ($row->storage_area == Warehouse::AREA_RACK) {
                            $stackExists = WarehousesStorage::query()
                                ->withoutGlobalScope(DataTypeScope::class)
                                ->where('warehouse_id', $row->warehouse_id)
                                ->where('storage_area', Warehouse::AREA_STACK)
                                ->where('commodity_id', $row->commodity_id)
                                ->exists();
                            $areaCheck = WarehouseCommoditiesArea::query()
                                ->where('warehouse_id', $row->warehouse_id)
                                ->where('commodity_id', $row->commodity_id)
                                ->where('storage_area', Warehouse::AREA_RACK)
                                ->exists();
                            if ($stackExists && $areaCheck) {
                                continue;
                            }

                            // 走到这一步 肯定要报错了, 记录下查询到的数据
                            $helpMsg = "原始错误：商品ID：" . $row->commodity_id . '；在储位：' . $row->id . '；中占据了储位，但是没有查询的还有库存的批次数据！请检查 | ';
                            $helpMsg .= "密集区是否存在：" . ($stackExists ? '是' : '否') . ' | ';
                            $helpMsg .= "流通区发货是否存在：" . ($areaCheck ? '是' : '否') . ' | ';
                            $data = WarehousesStorage::query()
                                ->withoutGlobalScope(DataTypeScope::class)
                                ->where('warehouse_id', $row->warehouse_id)
                                ->where('storage_area', Warehouse::AREA_STACK)
                                ->where('commodity_id', $row->commodity_id)
                                ->first()
                                ->toArray();
                            $helpMsg .= "密集区数据：" . ($data ? json_encode($data) : '无') . ' | ';
                            $data = WarehouseCommoditiesArea::query()
                                ->where('warehouse_id', $row->warehouse_id)
                                ->where('commodity_id', $row->commodity_id)
                                ->where('storage_area', Warehouse::AREA_RACK)
                                ->first()->toArray();
                            $helpMsg .= "流通区发货数据：" . ($data ? json_encode($data) : '无') . ' | ';
                            Helper::writeLog('warehouse_3_0_error_info', $helpMsg);
                        }

                        $msg = "商品ID：" . $row->commodity_id . '；在储位：' . $row->id . '；中占据了储位，但是没有查询的还有库存的批次数据！请检查';
                        $this->log[] = $msg;
                        $this->error($msg);
                    }
                }
            });
    }
}
