<?php

namespace App\Console\Commands\Manuals\MountedCount;

use App\BulkCommodity;
use App\BulkStorageBox;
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
use App\Services\Inventory\Logger\BulkScatteredPutAwayLogBuilder;
use App\Services\Inventory\Logger\BulkWarehouseInventoryLogger;
use App\User;
use App\Warehouse;
use App\WarehousesStorage;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Validator;

class SpecEmptyBulkCommodityStorage extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:mounted-count:spec-empty-bulk-commodity-storage';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'xx';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    public static function log($msg)
    {
        Helper::writeLog('mounted_count', $msg);
    }

    public function handle()
    {
    }


    /**
     * @param $userId
     * @param $box
     * @param $logMeta
     * @return void
     * @throws InventoryException
     * @throws LogicException
     */
    public static function emptyBox($userId, $box, $logMeta)
    {
        //TODO 任何时候调用本脚本，都需要重新确认是否还适应最新的逻辑。比如：现在是需要处理storage_count还是total_mounted_count还是都不需要

        static::log('START '.__class__);

        try {
            \DB::transaction(
                function () use ($userId, $box, $logMeta) {
                    //如果已被头程箱子关联，且client已经选择了该头程箱子来创建发货订单，那么就不能被删除
                    if (!is_null($box->occupiedByOrder())) {
                        throw new LogicException('The storage box is occupied by an order. ID:' . $box->id);
                    }

                    /**
                     * @var BulkWarehouseStorage $container
                     */
                    $container = $box->container;
                    $warehouseId = $container->warehouse_id;

                    $builder = new BulkScatteredPutAwayLogBuilder();
                    foreach ($box->items as $item) {
                        $commodity = BulkCommodity::findOrFail($item->commodity_id);
                        $beforeCount = $commodity->warehouseMountedCountRealTime($warehouseId);
                        $deduceCount = 0;

                        if ($commodity->user_id !== $userId) {
                            throw new \Exception('c not user');
                        }
                        if ($item->commodity_id !== $commodity->id) {
                            throw new \Exception('item commodity wrong.'.$item->id);
                        }

                        $deduceCount += $item->mounted_count;
                        $item->mounted_count = 0;
                        $item->save();

                        // {{{{ log记录
                        $logMeta['box_id'] = $box->id;
                        $logMeta['box_item_id'] = $item->id;
                        $params = [
                            'change_method' => InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY,
                            'meta' => $logMeta,
                            'event' => InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE,
                            'warehouse_id' => $warehouseId,
                            'container_id' => $container->id,
                            'container'   =>  $container->container_id,
                            'commodity_id' => $commodity->id,
                            'commodity_name' => $commodity->declareChineseName,
                            'commodity_barcode' => $commodity->barCode,
                            'deduce_quantity' => $deduceCount,
                            'before_quantity' =>  $beforeCount,
                            'after_quantity' => $beforeCount - $deduceCount,
                            'user_id' =>  $commodity->user_id,
                        ];
                        //                    $commodity->logs()->save(ModelLog::build($params));
                        static::log('SpecEmptyBulkCommodityStorage EmptyBoxItem | '.json_encode($params));
                        // }}}

                        $logger = new BulkWarehouseInventoryLogger();
                        $logger->setMeta($logMeta);
                        $logger->setBulkCommodity($commodity);
                        $logger->setBeforeQuantity($beforeCount);
                        $logger->setDeduceQuantity($deduceCount);
                        $logger->setContainerId($container->id);
                        $logger->setContainers($container->container_id);
                        $logger->setWarehouseId($warehouseId);
                        $builder->setChangedLog($logger);
                        $builder->setOldLog($params);
                    }
                    $builder->setEvent(InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE);
                    $builder->saveLog();
                    //#209 退仓计划删除的储位如果来源于大宗转运头程，在删除时要同时标记对应头程内的箱子为弃用
                    $box->disableChainedEntryBoxes();

                    $box->tryRelease();
                    $container->tryRelease();
                }
            );

        } catch (\Exception $e) {
            static::log('ERROR:'.Helper::exceptionSimpleMsg($e));
            throw $e;
        }

        static::log('END '.__class__);
    }
}
