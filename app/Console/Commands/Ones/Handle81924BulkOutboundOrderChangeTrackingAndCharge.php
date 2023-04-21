<?php

namespace App\Console\Commands\Ones;

use App\BulkOutboundOrder;
use App\BulkOutboundOrderDeliveryBox;
use Illuminate\Console\Command;
use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
use App\Helper;

class Handle81924BulkOutboundOrderChangeTrackingAndCharge extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:handle:81924:bulk-outboundorder-change-tracking-and-charge';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '手动给81924大宗出库单更新 tracking，出库扣费';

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
        ini_set('memory_limit', '4G');

        $orders = [
            [
                'orderId' => 'B819242210210011',
                'old_tracking' => 'CS427556339',
                'new_tracking' => '1Z9Y80369088565565',
            ],
            [
                'orderId' => 'B819242210240001',
                'old_tracking' => 'CS427970615',
                'new_tracking' => '1Z9Y80369088697155',
            ],
            [
                'orderId' => 'B819242210240002',
                'old_tracking' => 'CS428005935',
                'new_tracking' => '1Z9Y80369088697208',
            ],
            [
                'orderId' => 'B819242210240003',
                'old_tracking' => 'CS427723622',
                'new_tracking' => '1Z9Y80369088697262',
            ],
            [
                'orderId' => 'B819242210240004',
                'old_tracking' => 'CS427935496',
                'new_tracking' => '1Z9Y80369088697324',
            ],
            [
                'orderId' => 'B819242210240005',
                'old_tracking' => 'CS427651058',
                'new_tracking' => '1Z9Y80369088697431',
            ],
            [
                'orderId' => 'B819242210240006',
                'old_tracking' => 'CS427880025',
                'new_tracking' => '1Z9Y80369088697502',
            ],
            [
                'orderId' => 'B819242210240007',
                'old_tracking' => 'CS427849307',
                'new_tracking' => '1Z9Y80369088699331',
            ],
            [
                'orderId' => 'B819242210240008',
                'old_tracking' => 'CS428023617',
                'new_tracking' => '1Z9Y80369088699448',
            ],
            [
                'orderId' => 'B819242210240010',
                'old_tracking' => 'CS427896223',
                'new_tracking' => '1Z9Y80361388699495',
            ],
            [
                'orderId' => 'B819242210240012',
                'old_tracking' => 'CS427874970',
                'new_tracking' => '1Z9Y80369088699617',
            ],
            [
                'orderId' => 'B819242210240013',
                'old_tracking' => 'CS427647005',
                'new_tracking' => '1Z9Y80369088699948',
            ],
            [
                'orderId' => 'B819242210240014',
                'old_tracking' => 'CS428015983',
                'new_tracking' => '1Z9Y80369088699984',
            ],
            [
                'orderId' => 'B819242210240015',
                'old_tracking' => 'CS427747599',
                'new_tracking' => '1Z9Y80369088700033',
            ],
            [
                'orderId' => 'B819242210240016',
                'old_tracking' => 'CS428033830',
                'new_tracking' => '1Z9Y80369088700131',
            ],
            [
                'orderId' => 'B819242210240017',
                'old_tracking' => 'CS427754777',
                'new_tracking' => '1Z9Y80369088700560',
            ],
            [
                'orderId' => 'B819242210240018',
                'old_tracking' => 'CS427810814',
                'new_tracking' => '1Z9Y80369088700837',
            ],
            [
                'orderId' => 'B819242210240019',
                'old_tracking' => 'CS427779381',
                'new_tracking' => '1Z9Y80369088700873',
            ],
            [
                'orderId' => 'B819242210240051',
                'old_tracking' => 'CS427916461',
                'new_tracking' => '279486076114',
            ],
            [
                'orderId' => 'B819242210240049',
                'old_tracking' => 'CS427995024',
                'new_tracking' => '279486062910',
            ],
            [
                'orderId' => 'B819242210240043',
                'old_tracking' => 'CS427755340',
                'new_tracking' => '279486008474',
            ],
            [
                'orderId' => 'B819242210240056',
                'old_tracking' => 'CS427820815',
                'new_tracking' => '1Z9Y80369088740393',
            ],
            [
                'orderId' => 'B819242210240057',
                'old_tracking' => 'CS427820815-2',
                'new_tracking' => '1Z9Y80369088740400',
            ],
            [
                'orderId' => 'B819242210240058',
                'old_tracking' => 'CS427882680',
                'new_tracking' => '1Z9Y80369088740482',
            ],
            [
                'orderId' => 'B819242210240059',
                'old_tracking' => 'CS427882680-1',
                'new_tracking' => '1Z9Y80369088740491',
            ],
            [
                'orderId' => 'B819242210240060',
                'old_tracking' => 'CS427993036',
                'new_tracking' => '1Z9Y80369088740571',
            ],
            [
                'orderId' => 'B819242210240062',
                'old_tracking' => 'CS427993036-2',
                'new_tracking' => '1Z9Y80369088740580',
            ],
            [
                'orderId' => 'B819242210240063',
                'old_tracking' => 'CS428038075-1',
                'new_tracking' => '1Z9Y80369088740606',
            ],
            [
                'orderId' => 'B819242210240064',
                'old_tracking' => 'CS428038075-2',
                'new_tracking' => '1Z9Y80369088740615',
            ],
            [
                'orderId' => 'B819242210250001',
                'old_tracking' => 'CS424273071R',
                'new_tracking' => '1Z9Y80369088839242',
            ],
            [
                'orderId' => 'B819242210250003',
                'old_tracking' => 'CS424136328R',
                'new_tracking' => '1Z9Y80369088839180',
            ],
            [
                'orderId' => 'B819242210250004',
                'old_tracking' => 'CS424136328RR',
                'new_tracking' => '1Z9Y80369088839199',
            ],
            [
                'orderId' => 'B819242210250005',
                'old_tracking' => 'CS428169808',
                'new_tracking' => '279539700594',
            ],
            [
                'orderId' => 'B819242210250006',
                'old_tracking' => 'CS428102810',
                'new_tracking' => '1Z9Y80361388839664',
            ],
            [
                'orderId' => 'B819242210250007',
                'old_tracking' => 'CS428065484',
                'new_tracking' => '1Z9Y80369088839680',
            ],
            [
                'orderId' => 'B819242210250008',
                'old_tracking' => 'CS428065484-1',
                'new_tracking' => '1Z9Y80369088839699',
            ],
            [
                'orderId' => 'B819242210250010',
                'old_tracking' => 'CS428145308',
                'new_tracking' => '1Z9Y80369088856876',
            ],
            [
                'orderId' => 'B819242210250011',
                'old_tracking' => 'CS428089935',
                'new_tracking' => '1Z9Y80369088856983',
            ],
            [
                'orderId' => 'B819242210250012',
                'old_tracking' => 'CS428176586',
                'new_tracking' => '1Z9Y80369088857071',
            ],
            [
                'orderId' => 'B819242210250013',
                'old_tracking' => 'CS428136139',
                'new_tracking' => '1Z9Y80369088857259',
            ],
            [
                'orderId' => 'B819242210250014',
                'old_tracking' => 'CS428143834',
                'new_tracking' => '1Z9Y80369088857400',
            ],
            [
                'orderId' => 'B819242210250015',
                'old_tracking' => 'CS428117670',
                'new_tracking' => '1Z9Y80369088857482',
            ],
            [
                'orderId' => 'B819242210250016',
                'old_tracking' => 'CS428103163',
                'new_tracking' => '1Z9Y80369088857884',
            ],
            [
                'orderId' => 'B819242210250017',
                'old_tracking' => 'CS428103163-2',
                'new_tracking' => '1Z9Y80369088857893',
            ],
            [
                'orderId' => 'B819242210250018',
                'old_tracking' => 'CS428091471',
                'new_tracking' => '1Z9Y80369088858034',
            ],
            [
                'orderId' => 'B819242210250019',
                'old_tracking' => 'CS428091471-2',
                'new_tracking' => '1Z9Y80369088858043',
            ],
            [
                'orderId' => 'B819242210250023',
                'old_tracking' => 'CS428111625',
                'new_tracking' => '279543202883',
            ],
            [
                'orderId' => 'B819242210250024',
                'old_tracking' => 'CS428111625-2',
                'new_tracking' => '279543202243',
            ],
            [
                'orderId' => 'B819242210250025',
                'old_tracking' => 'CS428111625-3',
                'new_tracking' => '279543202346',
            ]
        ];

        foreach ($orders as $key => $bulkOrder) {
            try {
                $this->line(json_encode($bulkOrder));

                $deliveryBox = BulkOutboundOrderDeliveryBox::query()
                ->where('created_at', '>', \now()->startOfDay()->addMonths(-6))
                ->where('tracking_no', $bulkOrder['old_tracking'])
                ->orderBy('created_at', 'desc')
                ->first();

                if (!$deliveryBox) {
                    $this->error('tracking-' . $bulkOrder['old_tracking'] . '-对应的box不存在');
                } else {
                    // 更新 tracking_no
                    $deliveryBox->tracking_no = $bulkOrder['new_tracking'];
                    $deliveryBox->save();
                }

                // 扫描出库
                $order = BulkOutboundOrder::query()->where('orderId', $bulkOrder['orderId'])->first();

                if (!$order) {
                    $this->error('orderId-' . $bulkOrder['orderId'] . '-对应的订单不存在');
                    continue;
                }

                if (!in_array($order->type, BulkOutboundOrder::typesForScan())) {
                    $this->error('orderId-' . $bulkOrder['orderId'] . '-该订单类型不能通过扫描来发货。');
                    continue;
                }

                if (!$order->isState(BulkOutboundOrder::STATE_WAITING_FOR_SHIP)) {
                    $humanState = $order->state;
                    $this->error('orderId-' . $bulkOrder['orderId'] . '-订单状态不正确，该订单状态为：' . $humanState);
                    continue;
                }

                \DB::transaction(function () use ($order, $bulkOrder) {
                    $this->info('orderId-' . $bulkOrder['orderId'] . '-Bulk: go charge after scan:' . $order->id);
                    Helper::WriteLog('debug', "Bulk: go charge after scan:" . $order->id);
                    $order->scan_order_at  = \Carbon\Carbon::now();
                    $order->save();

                    try {
                        $order->charge();
                        $this->error('orderId-' . $bulkOrder['orderId'] . '-扣费成功');
                    } catch (LogicException $e) {
                        throw new LogicException($e->getMessage());
                    } catch (UserStatementException | \Exception $e) {
                        //余额不足 进入未扣费状态
                        if ($order->canRunEvent('deduce_failed')) {
                            $order->runEvent('deduce_failed');
                            $this->error('orderId-' . $bulkOrder['orderId'] . '-扣费失败');
                        }
                        throw new UserStatementException($e->getMessage());
                    }
                });
            } catch (\Exception $exception) {
                $this->error($exception->getTraceAsString());
            }
        }
    }
}
