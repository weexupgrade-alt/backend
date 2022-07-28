<?php

namespace App\Console\Commands\Manuals\MountedCount;

use App\BulkCommodity;
use App\BulkCommodityWarehouse;
use App\BulkWarehouseBox;
use App\BulkWarehousesPutStorageBatch;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\Exceptions\InventoryException;
use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
use App\Helper;
use App\InventoryLog;
use App\ModelLog;
use App\User;
use App\Warehouse;
use App\WarehousesStorage;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Validator;

class SpecNewContainerScatPutAway extends Command
{

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'mounted:SpecNewContainerScatPutAway {--userId=0} {--commodityId=0} {--warehouseId=0} {--addCount=0} {--isTruck=0} {--logDetails=""}';
    //sample: php artisan mounted:SpecNewContainerScatPutAway --userId=0 --commodityId=0 --warehouseId=0 --addCount=0 --isTruck=0 --logDetails=""

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '大宗新分储位后特殊零星上架';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    public static function log($msg) {
        Helper::writeLog('mounted_count', $msg);
    }

    public function handle()
    {
        $userId = (int)$this->option('userId');
        $commodityId = $this->option('commodityId');
        $warehouseId = $this->option('warehouseId');
        $addCount = $this->option('addCount');
        $isTruck = $this->option('isTruck') === 1 ? true :  false;
        $logDetails = (string)$this->option('logDetails');
        $logMeta = [
            'action' => 'special_scatter_outbound',
            'details' => $logDetails,
        ];
        static::deal($userId, $commodityId, $warehouseId,  $addCount,  $isTruck,  $logMeta);
    }

    /**
     * Execute the console command.
     * @return void
     * @throws
     */
    public static function deal($userId, $commodityId, $warehouseId, int $addCount, bool $isTruck, array $logMeta)
    {
        //TODO 任何时候调用本脚本，都需要重新确认是否还适应最新的逻辑。比如：现在是需要处理storage_count还是total_mounted_count还是都不需要

        static::log('START '.__class__);

        // app/Http/Controllers/Admin/BulkScatteredPutAwayController.php
        // app/BulkWarehouseEntry.php->runCharge()
        // app/Services/Inventory/Manager/BulkWarehouseEntryManager.php
        // app/Services/Inventory/BulkWarehouseManager.php
        // app/BulkWarehouseStorage.php

        try {
            $commodity = BulkCommodity::findOrFail($commodityId);
            if ($commodity->user_id !== $userId) throw new \Exception('c not user ：c='.$commodity->user_id.' | u='.$userId);
            $warehouse = Warehouse::findOrFail($warehouseId);
            if (!is_int($addCount) || $addCount < 1) throw new \Exception('addCount param failed.'.$addCount);

            \DB::transaction(function () use ($commodity, $warehouse, $addCount, $isTruck, $logMeta) {
                // #503 计费时间就不用追溯原始的头程订单的上架时间了，就按处理完之后重新零星上架的时间开始计就可以了
                $putOnAt = Carbon::now();
                $before_count = $commodity->warehouseMountedCountRealTime($warehouse->id);

                $bulkWarehouseBox = BulkWarehouseBox::putAwayBuild(
                    [
                        'commodity' => $commodity,
                        'count' => $addCount
                    ],
                    $warehouse->id,
                    BulkWarehouseStorage::SOURCE_SCATTERED_PUT_AWAY,
                    null,
                    $isTruck,
                    false
                );

                //创建上架批次记录
                $storageBatch = new BulkWarehousesPutStorageBatch();
                $storageBatch->user_id = $bulkWarehouseBox->userId();
                $storageBatch->warehouse_id = $bulkWarehouseBox->warehouseId();
                $storageBatch->source = $bulkWarehouseBox->sourceFrom();
                $storageBatch->source_id = null;
                $storageBatch->put_at = $putOnAt;
                $storageBatch->save();

                $bulkWarehouseBox->setMeta('storageBatch', $storageBatch);

                // 储位变更
                // 大宗/退仓 储位/Box/BoxItems的占用
                $container = BulkWarehouseStorage::putAway($bulkWarehouseBox);

                // log记录
                $logString = "特殊上架 | 储位:{$container->id},类型:{$container->type},来源:{$container->source},商品:{$commodity->id},上架到大批次:{$storageBatch->id},数量{$addCount}";
                Helper::writeLog('bulk-scatter', $logString);

                $logMeta['storageBatch'] = $storageBatch->id;
                $params = [
                    'meta' => $logMeta,
                    'event' => InventoryLog::EVENT_BULK_SCATTERED_CHANGE,
                    'warehouse_id' => $warehouse->id,
                    'change_method' => InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY,
                    'add_quantity' => $addCount,
                    'deduce_quantity' => 0,
                    'before_quantity' => $before_count,
                    'after_quantity' => $before_count + $addCount,
                    'commodity_id' => $commodity->id,
                    'commodity_name' => $commodity->declareChineseName,
                    'commodity_barcode' => $commodity->barCode,
                    'user_id' => $commodity->user_id,
                    'container_id' => $container->id,
                    'container' => $container->container_id,
                ];
                static::log('SpecNewContainerScatPutAway ONE | '.json_encode($params));
                $modelLog = $commodity->logs()->save(
                    ModelLog::build($params)
                );

                //加上 storage_count
                $commodity_warehouse = BulkCommodityWarehouse::where([
                    'commodity_id' => $commodity->id,
                    'warehouse_id' => $container->warehouse_id
                ])->first();
                $commodity_warehouse->storage_count += $addCount;
                $commodity_warehouse->save();
            });

        }catch (\Exception $e) {
            static::log('ERROR:'.Helper::exceptionSimpleMsg($e));
            throw $e;
        }

        static::log('END '.__class__);
    }
 }
