<?php

namespace App\Console\Commands\Ones\Fixtures;

use App\Helper;
use App\ReturnOrder;
use App\WarehouseEntry;
use App\WarehousesStorageCommodity;
use Illuminate\Console\Command;

class RestoreSourceIdToWarehouseStorageCommodities extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:fixtures:restore-source-id-to-warehouse-storage-commodities  {--limit=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'RestoreSourceIdToWarehouseStorageCommodities。';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     * @return void
     * @throws
     */
    public function handle()
    {
        $limit = $this->option('limit');

        if (!Helper::isIntNum($limit) || $limit <= 0) {
            throw new \Exception('wrong parameters for offset or limit.');
        }
        if ($limit > 1000) {
            throw new \Exception('limit number is too big.');
        }

        $c = WarehousesStorageCommodity::query()
            ->whereNotNull('remark')
            ->whereNull('source_id')
            ->whereIn('source', ['warehouse-entry', 'return-order'])
            //->offset($offset)
            ->limit($limit)
            ->orderBy('created_at', 'desc')
            ->get();
        foreach ($c as $model) {
            $this->comment('DO WITH ID:' . $model->id);
            $_id = is_object($model) ? $model->id : null;
            try {
                switch ($model->source) {
                    case 'warehouse-entry':
                        $this->doByEntry($model);
                        break;
                    case 'return-order':
                        $this->doByReturnOrder($model);
                        break;
                    case 'return-claim':
                        // $this->doByReturnClaim($model);
                        break;
                    default:
                        $this->comment('JUMPED:' . $model->id);
                        Helper::writeLog('debug', 'RestoreSourceIdToWarehouseStorageCommodities JUMPED:' . $_id . '|' . $model->source);
                        break;
                }
            } catch (\Exception $e) {
                $errMsg = Helper::exceptionSimpleMsg($e);
                $this->comment('ERROR:' . $errMsg);
                Helper::writeLog('debug', 'RestoreSourceIdToWarehouseStorageCommodities ERROR:' . $_id . '|' . $errMsg);
            }
        }
    }

    protected function doByEntry(WarehousesStorageCommodity $model)
    {
        $sourceQuery = WarehouseEntry::withTrashed()->where('entryId', $model->remark);
        if ($sourceQuery->count() !== 1) {
            throw new \Exception('warehouse Entry count not equal 1:' . $model->remark);
        }
        $sourceModel = $sourceQuery->first();

        $model->source_id = $sourceModel->id;
        $model->save();
    }

    protected function doByReturnOrder(WarehousesStorageCommodity $model)
    {
        $sourceQuery = ReturnOrder::withTrashed()->where('orderId', $model->remark);
        if ($sourceQuery->count() !== 1) {
            throw new \Exception('return Order count not equal 1:' . $model->remark);
        }
        $sourceModel = $sourceQuery->first();

        $model->source_id = $sourceModel->id;
        $model->save();
    }

    /*protected function doByReturnClaim(WarehousesStorageCommodity $model) {
        //这里好像一部分是OutboundOrder 一部分是ReturnOrder？
        $sourceQuery = OutboundOrder::query()->where('orderId', $model->remark);
        if ($sourceQuery->count() !== 1) throw new \Exception('return Claim count not equal 1:'.$model->remark);
        $sourceModel = $sourceQuery->first();

        $model->source_id = $sourceModel->id;
        $model->save();
    }*/
}
