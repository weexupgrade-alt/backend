<?php

namespace App\Console\Commands\Sys\Charge;

use App\AccountChargeOrder;
use App\Helper;
use App\Services\Notify\Feishu;
use App\Services\Payment\PaymentService;
use Carbon\Carbon;

class CheckOnlineChargeOrder extends \Illuminate\Console\Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sys:check-online-charge-order {--symbol=} {--sendType=print} {--identifier=}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '每天检测所有充值记录核对状态和金额';

    private string $symbol = '';
    private string $startAt;
    private string $endAt;

    private array $identifiers = [];

    public array $errorsMsg = [];
    public array $checkErrors = [];


    public function handle(): void
    {
        //根据配置切换到主从DB，读自动到从库，写自动到主库
        Helper::switchReadDatabase(true);

        //参数设置
        $symbol = $this->option('symbol');
        if ($symbol) {
            $this->symbol = $symbol;
            $symbol = Carbon::parse($symbol)->setTime(0, 0, 0);
            $lastSymbol = Carbon::parse($symbol)->addDays(-1);
            $this->startAt = $lastSymbol->format('Y-m-d H:i:s');
            $this->endAt = $symbol->format('Y-m-d H:i:s');
        }

        //支持 identifier=123,456 方式运行
        $identifiers = $this->option('identifier');
        if ($identifiers) {
            /** @psalm-suppress InvalidScalarArgument */
            $this->identifiers = explode(',', $identifiers);
        }

        if ($this->identifiers) {
            //指定charge_order_id查询
            $query = AccountChargeOrder::query()->whereIn('charge_order_id', $this->identifiers)->where([
                'payment' => 'joinpay',
            ])->whereNotNull('sub_payment_name');
        } else if ($this->symbol) {
            //指定时间查询
            $query = AccountChargeOrder::query()->whereBetween('created_at', [$this->startAt, $this->endAt])->where([
                'payment' => 'joinpay',
            ])->whereNotNull('sub_payment_name');
        } else {
            //所有数据时最多处理500条
            $query = AccountChargeOrder::query()->where([
                'payment' => 'joinpay',
            ])->whereNotNull('sub_payment_name')->limit(500);
        }
        $query->orderBy('created_at');
        $totalCheck = $query->count();

        $query->chunkById(500, function ($rows) {
            foreach ($rows as $row) {
                try {
                    $paymentService = new PaymentService($row->payment, $row->sub_payment_name);
                    $res = $paymentService->orderQueryStrategy($row);
                    $this->checkPaymentPayStateResponse($paymentService, $row, $res);
                    $this->checkPaymentAmountResponse($paymentService, $row, $res);
                } catch (\Throwable $e) {
                    $info = "订单号:" . $row->charge_order_id . ',用户id:' . $row->user_id . ",充值记录id:" . $row->id . ',创建时间：' . $row->created_at;
                    $errors = $info . "【程序异常：" . $e->getMessage() . "】";
                    $this->errorsMsg[] = $errors;
                    $this->checkErrors[] = [
                        'type' => 'try',
                        'db_data' => $row->toArray(),
                        'payment_data' => [],
                        'title' => '程序异常：' . $e->getMessage(),
                    ];
                    $this->error($errors);
                    Helper::writeLog("payment", "console-CheckOnlineChargeOrder exception " . $errors . ',trace:' . $e->getTraceAsString());
                }
            }
        });

        //超10天未支付记录且状态为未支付，强制标识为支付失败状态
        $this->updateOldUnpaidToPaidFailed();

        //发送告警消息
        $this->sendErrorMessage($totalCheck);
    }

    /**
     * 检查充值记录的充值金额是否正常
     * @param PaymentService $paymentService
     * @param AccountChargeOrder $accountChargeOrder
     * @param array $paymentRes
     * @return void
     */
    public function checkPaymentAmountResponse(PaymentService $paymentService, AccountChargeOrder $accountChargeOrder, array $paymentRes): void
    {
        //只有支付平台API返回正常才继续
        if (!$paymentRes['state']) {
            return;
        }

        //只有支付平台API接口有返回金额才继续
        if (!isset($paymentRes['data']['amount_exist']) || $paymentRes['data']['amount_exist'] !== true) {
            return;
        }

        //只有支付成功才去对比金额
        if ($accountChargeOrder->pay_state != PaymentService::PAY_STATE_PAID) {
            return;
        }

        $errors = [];
        $info = "订单号:" . $accountChargeOrder->charge_order_id . ',用户id:' . $accountChargeOrder->user_id . ",充值记录id:" . $accountChargeOrder->id . ',创建时间：' . $accountChargeOrder->created_at;
        //支付金额不相等
        if ($accountChargeOrder->req_payment_amount != $paymentRes['data']['amount']) {
            $errors[] = $info . ",本地req_payment_amount:" . $accountChargeOrder->req_payment_amount . ",支付平台amount：" . $paymentRes['data']['amount'] . "【支付金额不相等】";
            $this->checkErrors[] = [
                'type' => 'amount',
                'db_data' => $accountChargeOrder->toArray(),
                'payment_data' => $paymentRes['data'],
                'title' => '支付金额不相等',
            ];
        }
        if (!empty($errors)) {
            $this->errorsMsg = array_merge($this->errorsMsg, $errors);
            foreach ($errors as $error) {
                $log = $error . ",payment_res:" . json_encode($paymentRes);
                //$this->error($log);
                Helper::writeLog("payment", "console-CheckOnlineChargeOrder amount error " . $log);
            }
        } else {
            $log = $info . ",payment_res:" . json_encode($paymentRes) . "【金额正常】";
            //$this->info($log);
            Helper::writeLog("payment", "console-CheckOnlineChargeOrder amount info " . $log);
        }
    }

    /**
     *  检查充值记录的状态是否正常
     * @param PaymentService $paymentService
     * @param AccountChargeOrder $accountChargeOrder
     * @param array $paymentRes
     * @return void
     * @throws \Throwable
     */
    public function checkPaymentPayStateResponse(PaymentService $paymentService, AccountChargeOrder $accountChargeOrder, array $paymentRes): void
    {
        $errors = [];
        $info = "订单号:" . $accountChargeOrder->charge_order_id . ',用户id:' . $accountChargeOrder->user_id . ",充值记录id:" . $accountChargeOrder->id . ',创建时间：' . $accountChargeOrder->created_at;
        if (!$paymentRes['state']) {
            //请求失败
            $errors[] = $info . "【订单查询失败：" . $paymentRes['msg'] . "】";
            $this->checkErrors[] = [
                'type' => 'api_error',
                'db_data' => $accountChargeOrder->toArray(),
                'payment_data' => $paymentRes,
                'title' => '订单查询失败：' . $paymentRes['msg'],
            ];
        } else {
            //检查状态是否正常
            $accountChargeOrder->refresh();
            switch ($accountChargeOrder->pay_state) {
                case PaymentService::PAY_STATE_UNPAID:
                    if ($paymentRes['data']['pay_state'] == PaymentService::PAY_STATE_PAID_FAILED) {
                        //支付平台返回支付失败，则把充值记录标识失败
                        $meta = $paymentRes['data']['payment_data'];
                        $paymentService->callbackChargeFailed($accountChargeOrder->charge_order_id, "", $meta);

                        $log = $info . ",payment_res:" . json_encode($paymentRes) . "【状态变更成paid_failed】";
                        Helper::writeLog("payment", "console-CheckOnlineChargeOrder update-paid_failed" . $log);
                    } elseif ($paymentRes['data']['pay_state'] == PaymentService::PAY_STATE_PAID) {
                        //超2小时检查到支付平台是已支付状态，则要告警
                        if (Carbon::now()->diffInHours($accountChargeOrder->created_at) > 2) {
                            //记录异常，状态不正常
                            $errors[] = $info . ",本地pay_state:" . $accountChargeOrder->pay_state . ",支付平台状态：" . $paymentRes['data']['payment_order_status'] . '|' . $paymentRes['data']['pay_state'] . "【未支付状态不正常】";
                            $this->checkErrors[] = [
                                'type' => 'state',
                                'db_data' => $accountChargeOrder->toArray(),
                                'payment_data' => $paymentRes['data'],
                                'title' => '未支付状态不正常',
                            ];
                        }
                    } elseif ($paymentRes['data']['pay_state'] == PaymentService::PAY_STATE_UNPAID) {
                        //超10天检查到支付平台还是未支付状态，则直接改为支付失败
                        if (Carbon::now()->diffInDays($accountChargeOrder->created_at) > 10) {
                            $meta = [
                                'console' => true,
                                'payment' => $paymentRes
                            ];
                            $paymentService = new PaymentService($accountChargeOrder->payment, $accountChargeOrder->sub_payment_name);
                            $paymentService->callbackChargeFailed($accountChargeOrder->charge_order_id, "", $meta);

                            $log = $info . "【超10天unpaid状态变更成paid_failed】";
                            Helper::writeLog("payment", "console-CheckOnlineChargeOrder timeout-update-paid_failed" . $log);
                        }
                    }
                    break;
                case PaymentService::PAY_STATE_PAID:
                    if ($paymentRes['data']['pay_state'] != $accountChargeOrder->pay_state) {
                        //记录异常，状态不正常
                        $errors[] = $info . ",本地pay_state:" . $accountChargeOrder->pay_state . ",支付平台状态：" . $paymentRes['data']['payment_order_status'] . '|' . $paymentRes['data']['pay_state'] . "【已支付状态不正常】";
                        $this->checkErrors[] = [
                            'type' => 'state',
                            'db_data' => $accountChargeOrder->toArray(),
                            'payment_data' => $paymentRes['data'],
                            'title' => '已支付状态不正常',
                        ];
                    }
                    break;
                case PaymentService::PAY_STATE_PAID_FAILED:
                    if ($paymentRes['data']['pay_state'] != $accountChargeOrder->pay_state) {
                        //小于10天状态不正常，则记录异常
                        if (Carbon::now()->diffInDays($accountChargeOrder->created_at) <= 10) {
                            //记录异常，状态不正常
                            $errors[] = $info . ",本地pay_state:" . $accountChargeOrder->pay_state . ",支付平台状态：" . $paymentRes['data']['payment_order_status'] . '|' . $paymentRes['data']['pay_state'] . "【支付失败状态不正常】";
                            $this->checkErrors[] = [
                                'type' => 'state',
                                'db_data' => $accountChargeOrder->toArray(),
                                'payment_data' => $paymentRes['data'],
                                'title' => '支付失败状态不正常',
                            ];
                        }
                    }
                    break;
                /*default:
                    //状态不正常
                    $errors[] = $info . ",本地pay_state:" . $accountChargeOrder->pay_state . "【pay_state状态不正常】";
                    break;*/
            }
        }
        if (!empty($errors)) {
            $this->errorsMsg = array_merge($this->errorsMsg, $errors);
            foreach ($errors as $error) {
                $log = $error . ",payment_res:" . json_encode($paymentRes);
                //$this->error($log);
                Helper::writeLog("payment", "console-CheckOnlineChargeOrder pay_statue error " . $log);
            }
        } else {
            $log = $info . ",payment_res:" . json_encode($paymentRes) . "【状态正常】";
            //$this->info($log);
            Helper::writeLog("payment", "console-CheckOnlineChargeOrder pay_statue info " . $log);
        }
    }

    /**
     *  超10天未支付记录，强制标识为支付失败状态
     * @return void
     */
    public function updateOldUnpaidToPaidFailed()
    {
        //10天前的未支付记录直接再次检查，且支付平台还为充值中的也改为充值失败
        $query = AccountChargeOrder::query()->where([
            'payment' => 'joinpay',
            'pay_state' => PaymentService::PAY_STATE_UNPAID,
        ])->where('created_at', '<', Carbon::now()->subDays(10));
        $query->chunkById(500, function ($rows) {
            foreach ($rows as $row) {
                try {
                    $paymentService = new PaymentService($row->payment, $row->sub_payment_name);
                    $res = $paymentService->orderQueryStrategy($row);
                    $this->checkPaymentPayStateResponse($paymentService, $row, $res);
                } catch (\Throwable $e) {
                    $info = "订单号:" . $row->charge_order_id . ',用户id:' . $row->user_id . ",充值记录id:" . $row->id . ',创建时间：' . $row->created_at;
                    $errors = $info . "【程序异常：" . $e->getMessage() . "】";
                    $this->errorsMsg[] = $errors;
                    $this->checkErrors[] = [
                        'type' => 'try',
                        'db_data' => $row->toArray(),
                        'payment_data' => [],
                        'title' => '程序异常：' . $e->getMessage(),
                    ];
                    $this->error($errors);
                    Helper::writeLog("payment", "console-CheckOnlineChargeOrder exception " . $errors . ',trace:' . $e->getTraceAsString());
                }
            }
        });
    }

    /**
     * 根据命令行参数，推送错误到控制台，或者飞书
     * @return void
     */
    public function sendErrorMessage($count): void
    {
        $checkMessage = '【' . $this->symbol . ' - 检测在线充值记录状态（' . $count . '）】' . PHP_EOL;
        $message = $checkMessage;
        if (empty($this->checkErrors)) {
            $checkMessage .= '---------------------------' . PHP_EOL;
            $checkMessage .= '检测结果：正常' . PHP_EOL;
        } else {
            $checkMessage .= '---------------------------' . PHP_EOL;
            $checkMessage .= '检测结果：异常（' . count($this->checkErrors) . '）' . PHP_EOL;
            foreach ($this->checkErrors as $error) {
                $checkMessage .= '===> ' . $error["title"] . "，charge_order_id：" . $error['db_data']['charge_order_id'];
                $checkMessage .= PHP_EOL;
                if ($error['type'] == 'state') {
                    $checkMessage .= "db状态：" . $error['db_data']['pay_state'] . PHP_EOL;
                    $checkMessage .= "支付平台状态：" . $error['payment_data']['pay_state'] . PHP_EOL;
                } else if ($error['type'] == 'amount') {
                    $checkMessage .= "db支付金额：" . $error['db_data']['req_payment_amount'] . PHP_EOL;
                    $checkMessage .= "支付平台金额：" . $error['payment_data']['amount'] . PHP_EOL;
                }
            }
        }

        if ($this->option('sendType') == 'print') {
            // 打印到屏幕上
            $message .= '检测在线充值记录状态（' . $count . '），检测结果：' . PHP_EOL;
            $message .= '---------------------------' . PHP_EOL;
            if (count($this->errorsMsg) == 0) {
                $message .= '正常';
            } else {
                $message .= implode(PHP_EOL, $this->errorsMsg);
            }
            $message .= PHP_EOL;
            print_r($message);
            echo PHP_EOL;
            echo $checkMessage;
        } else {
            // 推送飞书
            $msg = '正常';
            $level = Feishu::LEVEL_INFO;
            if (count($this->errorsMsg) > 0) {
                $msg = implode("\n", $this->errorsMsg);
                $level = Feishu::LEVEL_CRITICAL;
            }
            $title = "检测在线充值记录状态（'.$count.'），检测结果：" . "\n";
            $title .= "---------------------------" . "\n";
            $msg = $title . $msg;
            Feishu::sendNotifyText($checkMessage, $level, [
                Feishu::TAG_CHARGE,
            ]);
            $message .= $msg;
        }
        $this->errorsMsg = [];
        Helper::writeLog("payment", "console-CheckOnlineChargeOrder notifty message" . $message);
    }
}
