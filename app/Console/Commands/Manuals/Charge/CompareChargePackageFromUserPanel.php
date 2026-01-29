<?php

namespace App\Console\Commands\Manuals\Charge;

use App\InboundOrder;
use App\OutboundOrder;
use App\ReturnOrder;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryError;
use Illuminate\Console\Command;

class CompareChargePackageFromUserPanel extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:charge:compare-charge-package  {--type=""} {--typeId=""}  {--limit=""} ';

    //sample: php artisan manuals:charge:compare-charge-package --type='inbound_order' --typeId=xxx --limit=100

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'compare charge package between backend-app and user-panel';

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
     * @return mixed
     */
    public function handle()
    {
        $type = $this->option('type');
        $typeId = $this->option('typeId');
        $limit = max(intval($this->option('limit')), 1);

        $modelClass = $this->getTypeMap($type);
        $query = $modelClass::query()->where('id', '>=', $typeId);
        if ($limit > 1) {
            // 批量比较时，限定订单的状态，一般已完成的订单价格表是完成不会改变的
            $state = $this->getStateMap($type);
            $query->where('state', $state);
        }
        $models = $query->limit($limit)->orderBy('id')->get();
        foreach ($models as $model) {
            $this->comparePriceTable($model);
        }
    }

    public function getTypeMap($type)
    {
        $map = [
            'inbound_order' => InboundOrder::class,
            'outbound_order' => OutboundOrder::class,
            'return_plan' => ReturnPlanEntryBox::class,
            'return_plan_error' => ReturnPlanEntryError::class,
            'return_order' => ReturnOrder::class
        ];
        return $map[$type];
    }

    public function getStateMap($type)
    {
        $map = [
            'inbound_order' => InboundOrder::STATE_ON_SHELVES,
            'outbound_order' => OutboundOrder::STATE_FINISHED,
            'return_plan' => ReturnPlanEntryBox::STATE_CHECKED,
            'return_plan_error' => ReturnPlanEntryError::STATE_DISCARDED,
            'return_order' => ReturnOrder::STATE_FINISHED
        ];
        return $map[$type];
    }

    public function comparePriceTable($model)
    {
        if (get_class($model) == InboundOrder::class) {
            $model->setChargeType(InboundOrder::CHARGE_UNLOADING);
        }

        $manager = $model->getChargeManager();
        $manager->setMeta(['warehouse_id' => $model->warehouse_id]);
        $msg = $manager->comparePriceTables() ?? "";
        $this->line($msg);
    }
}
