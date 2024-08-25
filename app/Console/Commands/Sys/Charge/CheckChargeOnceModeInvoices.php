<?php

namespace App\Console\Commands\Sys\Charge;

use App\BulkOutboundOrder;
use App\BulkWarehouseEntry;
use App\ChargeDetail;
use App\Exceptions\LogicException;
use App\Helper;
use App\OutboundOrder;
use App\ReturnOrder;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryError;
use App\Services\Notify\Feishu;
use App\Services\UserPanel\UserPanelService;
use App\WarehouseEntry;
use Carbon\Carbon;
use GuzzleHttp\Exception\GuzzleException;

class CheckChargeOnceModeInvoices extends \Illuminate\Console\Command
{
    /**
     * The name and signature of the console command.
     * @example
     * php artisan sys:check-charge-once-mode-invoices --identifier_type=App\\BulkOutboundOrder --identifier=649913011737333760
     * php artisan sys:check-charge-once-mode-invoices --symbol=2024-06-05
     *
     *
     * @var string
     */
    protected $signature = 'sys:check-charge-once-mode-invoices {--symbol=} {--sendType=print} {--identifier=} {--identifier_type=}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '检测每个单次once扣费名目对应的流水是否存在有多次扣费。';

    private string $symbol = '';
    private string $startAt;
    private string $endAt;
    private string $startUtcAt;
    private string $endUtcAt;

    private array $identifiers = [];
    private string $identifierType = '';

    // 每次拿取的数据条数
    private int $dataLimitNum = 1000;

    private string $createdAtWhereGe = '2024-01-01 00:00:00';

    private array $errorsMsg = [];
    private array $errorsAll = [];

    /*
    private array $onceCheckChargeable = [
        //出库单
        BulkOutboundOrder::class,
        OutboundOrder::class,

        //头程单
        WarehouseEntry::class,
        BulkWarehouseEntry::class,

        //退件
        ReturnOrder::class,
        //退仓
        ReturnPlanEntryBox::class,

        //异常货物
        ReturnPlanEntryError::class
    ];
    */

    public function handle(): void
    {
        //根据配置切换到主从DB，读自动到从库，写自动到主库
        Helper::switchReadDatabase(true);

        //参数设置
        $symbol = $this->option('symbol') ?? Carbon::now()->format('Y-m-d');
        $this->symbol = $symbol;
        $symbol = Carbon::parse($symbol)->setTime(0, 0, 0);
        $lastSymbol = Carbon::parse($symbol)->addDays(-1);
        $this->startAt = $lastSymbol->format('Y-m-d H:i:s');
        $this->endAt = $symbol->format('Y-m-d H:i:s');
        $this->startUtcAt = $lastSymbol->setTimezone('UTC')->format('Y-m-d H:i:s');
        $this->endUtcAt = $symbol->setTimezone('UTC')->format('Y-m-d H:i:s');

        //支持 identifier_type= App\\BulkOutboundOrder identifier=123,456 方式运行
        $identifiers = $this->option('identifier');
        $identifierType = $this->option('identifier_type');
        if ($identifiers && $identifierType) {
            /** @psalm-suppress InvalidScalarArgument */
            $this->identifiers = explode(',', $identifiers);
            $this->identifierType = $identifierType;
        }

        //出库单
        $this->checkOutboundOrder(new OutboundOrder());
        $this->checkOutboundOrder(new BulkOutboundOrder());

        //头程
        $this->checkChargeDetail(WarehouseEntry::class);
        $this->checkChargeDetail(BulkWarehouseEntry::class);

        //退件
        $this->checkChargeDetail(ReturnOrder::class);

        //退仓
        $this->checkChargeDetail(ReturnPlanEntryBox::class);

        //异常货物
        $this->checkChargeDetail(ReturnPlanEntryError::class);

        //发送告警消息
        $this->sendErrorMessage();
    }

    /**
     * 出库单检查
     * @param OutboundOrder|BulkOutboundOrder $modelClass
     * @return void
     */
    private function checkOutboundOrder(OutboundOrder|BulkOutboundOrder $modelClass)
    {
        if ($this->identifierType && $this->identifiers) {
            $modelQueryBuilder = $modelClass::query()
                ->where('state', $modelClass::STATE_FINISHED)
                ->where('created_at', '>=', $this->createdAtWhereGe);
            if ($this->identifierType == get_class($modelClass)) {
                $modelQueryBuilder->whereIn('id', $this->identifiers);
                $this->runOrderInvoicesCheck($modelClass, $modelQueryBuilder);
            }
        } else {
            $modelQueryBuilder = $modelClass::query()
                ->whereBetween('updated_at', [$this->startAt, $this->endAt])
                ->where('state', $modelClass::STATE_FINISHED)
                ->where('created_at', '>=', $this->createdAtWhereGe);
            $this->runOrderInvoicesCheck($modelClass, $modelQueryBuilder);
        }
    }

    /**
     * 头程单/退件/退仓/异常货物 检查
     * @param string $modelClass
     * @return void
     */
    private function checkChargeDetail(string $modelClass)
    {

        if ($this->identifierType && $this->identifiers) {
            $modelQueryBuilder = ChargeDetail::query()
                ->where('chargeable_type', $modelClass);
            if ($this->identifierType == $modelClass) {
                $modelQueryBuilder->whereIn('chargeable_id', $this->identifiers);
                $this->runChargeDetailInvoicesCheck($modelClass, $modelQueryBuilder);
            }
        } else {
            $modelQueryBuilder = ChargeDetail::query()
                ->whereBetween('paid_at', [$this->startAt, $this->endAt])
                ->where('chargeable_type', $modelClass);
            $this->runChargeDetailInvoicesCheck($modelClass, $modelQueryBuilder);
        }
    }

    private function runOrderInvoicesCheck($modelClass, $modelQueryBuilder)
    {
        $modelQueryBuilder->chunkById($this->dataLimitNum, function ($rows) use ($modelClass) {
            $modelClassName = get_class($modelClass);
            $orderIds = [];
            foreach ($rows as $row) {
                $priceTable = $row->price_table;
                if (!empty($priceTable['sum']) && $priceTable['sum'] > 0) {
                    $orderIds[] = $row->id;
                }
            }
            if (count($orderIds) > 0) {
                // 去用户面板批量拿取数据
                $queryData = [
                    'identifiers' => $orderIds,
                    'identifier_type' => $modelClassName,
                ];
                $responseData = $this->getUserPanelInvoicesData($queryData);
                $totalError = [];
                foreach ($rows as $row) {
                    if (isset($responseData[$row->id])) {
                        $error = $this->checkInvoicesOnceMode($row, $responseData[$row->id], $modelClassName);
                        if (!empty($error)) {
                            $totalError = array_merge($totalError, $error);
                        }
                    }
                }
            }
            $message = "检查：{$modelClassName} 流水记录是否正常，开始id：{$rows[0]->id}，检查总记录数：" . count($rows);
            if (!empty($totalError)) {
                $message .= "，存在有多笔流水记录异常（" . count($totalError) . "）";
            } else {
                $message .= "，正常";
            }
            \Helper::writeLog('check-charge-once-mode-invoices', $message);
        });
    }

    private function runChargeDetailInvoicesCheck($modelClass, $modelQueryBuilder)
    {
        $modelQueryBuilder->chunkById($this->dataLimitNum, function ($rows) use ($modelClass) {
            $orderIds = $rows->pluck('chargeable_id')->toArray();
            // 去用户面板批量拿取数据
            $queryData = [
                'identifiers' => $orderIds,
                'identifier_type' => $modelClass,
                'charged_start' => $this->startUtcAt,
                'charged_end' => $this->endUtcAt
            ];
            if ($this->identifiers && $this->identifierType) {
                unset($queryData['charged_start'], $queryData['charged_end']);
            }
            $responseData = $this->getUserPanelInvoicesData($queryData);
            $totalError = [];
            foreach ($rows as $row) {
                if (isset($responseData[$row->chargeable_id])) {
                    $error = $this->checkInvoicesOnceMode($row, $responseData[$row->chargeable_id], $modelClass);
                    if (!empty($error)) {
                        $totalError = array_merge($totalError, $error);
                    }
                }
            }
            $message = "检查：{$modelClass} 流水记录是否正常，开始chargeable_id：{$rows[0]->chargeable_id}，检查总记录数：" . count($rows);
            if (!empty($totalError)) {
                $message .= "，存在有多笔流水记录异常（" . count($totalError) . "）";
            } else {
                $message .= "，正常";
            }
            \Helper::writeLog('check-charge-once-mode-invoices', $message);
        });
    }

    private function checkInvoicesOnceMode($modelData, $invoicesData, $modelClass)
    {
        $invoicesData = collect($invoicesData);
        $invoiceOnce = $invoicesData->filter(function ($value, $key) {
            return $value['mode'] == 'once';
        });
        $invoiceOnceGroupByName = $invoiceOnce->groupBy('name');
        $returnError = [];
        foreach ($invoiceOnceGroupByName as $invoice) {
            if (count($invoice) > 1) {
                $message = "检查：{$modelClass} 存在有异常，排查是否有流水分拆情况";
                //存在一种特殊情况：余额不够时，会拆成余额+信用的模式。这样流水就会拆分成多条。多条流水的['meta']['parent_invoice_id']为同一个值
                $parentInvoiceIds = [];
                foreach ($invoice as $v) {
                    if (isset($v['meta']['parent_invoice_id'])) {
                        $parentInvoiceIds[] = $v['meta']['parent_invoice_id'];
                    }
                }
                $parentInvoiceIds = array_unique(array_filter($parentInvoiceIds));
                $message .= "，parent_invoice_id存在值的个数：" . count($parentInvoiceIds) . ',parent_invoice_id:' . var_export($parentInvoiceIds, true);
                if (count($parentInvoiceIds) != 1) {
                    $invoiceData = $invoice[0];
                    $error = '订单类型：' . $invoiceData['identifier_type'] . '；ID：' . $invoiceData['identifier'];
                    $error .= '；name：' . $invoiceData['name'];
                    $error .= '；mode：' . $invoiceData['mode'];
                    $error .= ' 存在多笔流水记录(' . count($invoice) . ')，请检查！';
                    $checkKey = $invoiceData['identifier_type'] . '-' . $invoiceData['identifier'] . '-' . $invoiceData['name'];
                    if (!in_array($checkKey, $this->errorsAll)) {
                        $returnError[] = $error;
                        $this->errorsAll[] = $checkKey;
                    }
                    $message .= "，{$error}";
                } else {
                    $message .= "，正常";
                }
                \Helper::writeLog('check-charge-once-mode-invoices', $message);
            }
        }
        if (!empty($returnError)) {
            $this->errorsMsg = array_merge($this->errorsMsg, $returnError);
        }
        return $returnError;
    }

    /**
     * 请求用户面板，拿取数据，并且记录异常错误信息
     * @param $queryData
     * @return array|null
     */
    public function getUserPanelInvoicesData($queryData)
    {
        /** @var UserPanelService $userPanel */
        $userPanel = app('user_panel');
        // 转化为string 类型
        foreach ($queryData['identifiers'] as &$data) {
            $data = strval($data);
        }
        try {
            $response = $userPanel->postInvoicesListsForTransfer($queryData);
            if ($response['code'] != 200) {
                // 请求出错，记录错误，停止运行
                $this->errorsMsg[] = '订单类型：' . $queryData['identifier_type'] . '，请求用户面板出错，错误信息：' . json_encode($response['data']);
                return null;
            }

            // 整理下数据进行返回
            $collection = collect($response['data']);
            return $collection->groupBy('identifier')->toArray();
        } catch (LogicException | GuzzleException $e) {
            $this->errorsMsg[] = '订单类型：' . $queryData['identifier_type'] . '，请求用户面板出错，错误信息：' . $e->getMessage();
            return null;
        }
    }

    /**
     * 根据命令行参数，推送错误到控制台，或者飞书
     * @return void
     */
    public function sendErrorMessage(): void
    {
        $message = '[' . $this->symbol . ']' . PHP_EOL;
        if ($this->option('sendType') == 'print') {
            // 打印到屏幕上
            $message .= '检测系统once扣费对应流水是否有异常，检测结果：' . PHP_EOL;
            $message .= '---------------------------' . PHP_EOL;
            if (count($this->errorsMsg) == 0) {
                $message .= '正常';
            } else {
                $message .= implode(PHP_EOL, $this->errorsMsg);
            }
            $message .= PHP_EOL;
            print_r($message);
        } else {
            // 推送飞书
            $msg = '正常';
            $level = Feishu::LEVEL_INFO;
            if (count($this->errorsMsg) > 0) {
                $msg = implode("\n", $this->errorsMsg);
                $level = Feishu::LEVEL_CRITICAL;
            }
            $title = "检测系统once扣费对应流水是否有异常，检测结果：" . "\n";
            $title .= "---------------------------" . "\n";
            $msg = $title . $msg;
            Feishu::sendNotifyText($msg, $level, [
                Feishu::TAG_CHARGE,
            ]);
            $message .= $msg;
        }
        $this->errorsMsg = [];
        \Helper::writeLog('check-charge-once-mode-invoices', $message);
    }
}
