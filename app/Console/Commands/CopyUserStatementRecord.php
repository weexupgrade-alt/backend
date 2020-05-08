<?php

namespace App\Console\Commands;

use App\OutboundOrder;
use App\UserStatement;
use App\UserStatementRecord;
use App\WarehouseStorageRake;
use Carbon\Carbon;
use Illuminate\Console\Command;

class CopyUserStatementRecord extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'copy:user-statement-record';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '复制用户流水记录的副本';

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
     *
     * @return mixed
     */
    public function handle()
    {
        $statment  = UserStatementRecord::orderBy('id', 'desc')->first();
        if ($statment) {
            $statment =  UserStatement::where('statementId', $statment->statementId)->first();
        }
        $lastId  = 0;
        if (isset($statment->statementId)) {
            $lastId = $statment->id;
        }

        $res = UserStatement::where('id', '>', $lastId)->get();
        foreach ($res as $val) {
            // TODO 费用名称不标准，执行转换，如已存在订单全部统一费用名称，可删除本段代码
            if ($val->getDetailPrice('基础运费')) {
                $basic_shipping_amount =  $val->getDetailPrice('基础运费') +  $val->getDetailPrice('服务费');
            } else {
                $basic_shipping_amount =  $val->getDetailPrice('运费') +  $val->getDetailPrice('服务费');
            }

            if ($val->getDetailPrice('包装费')) {
                $packing_charge =  $val->getDetailPrice('包装费');
            } else {
                $packing_charge =  $val->getDetailPrice('包材费');
            }

            $fuel_charge = $val->getDetailPrice('燃油费');
            $rocessing_charge = $val->getDetailPrice('处理费');

            $weight = '';
            if ($val->order) {
                $order = $val->order;
                $shipTo = $order->shipTo;
                $weight = isset($order->actual_weight) ? $order->actual_weight : '';
            } else {
                $shipTo = $val->shipTo;
            }

            $tracking_no = isset($val->order->tracking_no) ? $val->order->tracking_no : '';
            $data = [
                'statementId' => $val->statementId,
                'beforeAmount' => $val->beforeAmount,
                'afterAmount' => $val->afterAmount,
                'in' => $val->in,
                'out' => $val->out,
                'remark' => $val->remark,
                'user_id' => $val->user_id,
                'order_id' => $val->order_id,
                'tracking_no' => $tracking_no,
                'basic_shipping_amount' => $basic_shipping_amount,
                'fuel_charge' => $fuel_charge,
                'processing_charge' => $rocessing_charge,
                'packing_charge' => $packing_charge,
                'contact_name' => isset($shipTo->contact_name) ? $shipTo->contact_name : '',
                'state' => isset($shipTo->state) ? $shipTo->state : '',
                'city' => isset($shipTo->city) ? $shipTo->city : '',
                'postal_code' => isset($shipTo->postal_code) ? $shipTo->postal_code : '',
                'street1' => isset($shipTo->street1) ? $shipTo->street1 : '',
                'street2' => isset($shipTo->street2) ? $shipTo->street2 : '',
                'phone' => isset($shipTo->phone) ? $shipTo->phone : '',
                'weight' => $weight,
                'created_at' => $val->created_at
            ];

            \App\UserStatementRecord::firstOrCreate($data);
        }

        return 'success';
    }
}
