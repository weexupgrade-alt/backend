<?php

namespace App\Jobs\Temu;

use App\Helper;
use App\Jobs\Temu\Http\TemuHttp;
use App\Jobs\Temu\Log\LogService;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\Models\Temu\TemuQueryCustomerLabelBatchOrderList;
use App\Models\Temu\TemuQueryCustomerLabelScanForm;
use App\Services\Business\Notify\TemuNotify;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use App\Services\Internal\Notify\Feishu;
use App\Warehouse;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

// @codingStandardsIgnoreStart
class ScanFormApply implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use TemuHttp;
    use LogService;

    public array $orderState = [
        // TemuQueryBatchOrderList::STATE_ACCEPTED,         // 10 接单成功
        TemuQueryBatchOrderList::STATE_SORTED,              // 30 拣货完成
        TemuQueryBatchOrderList::STATE_SHIPPED,             // 50 已发货
    ];

    // 每次处理的订单数
    public int $chunkSize = 1000;

    public int $queryChunkSize = 100;

    // 查询时间范围
    public array $timeRange = [
        'start' => '',
        'end'   => '',
    ];

    // 承运商名称列表
    public array $carrierNames = [
        'USPS'
    ];

    // 仓库列表
    public array $warehouseCodes = [
        'IL1',
        'CA1',
        'NC1',
        'TX1',
    ];

    protected ?array $batchUuidAndUsers;
    protected string $warehouseCode;


    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(string $warehouseCode, ?array $batchUuidAndUsers = null)
    {
        $this->warehouseCode = $warehouseCode;
        $this->batchUuidAndUsers = $batchUuidAndUsers;
    }

    /**
     * Execute the job.
     *
     * @return void
     * @throws Throwable
     * 4.8 申请创建平台面单ScanForm文件
     * temu.certified.warehouse.waybill.scan.form.apply
     */
    public function handle(): void
    {
        // 重新设置请求当时的uuid和用户，方便串联异步队列脚本
        if ($this->batchUuidAndUsers) {
            Helper::setCurrentRequestUUidAndUserAndRoleName($this->batchUuidAndUsers, true);
        }

        // 不在Temu支持仓库范围内的仓库不执行
        $warehouseCode = $this->warehouseCode;
        if (!in_array($warehouseCode, $this->warehouseCodes)) {
            return;
        }
        // 这里定义一下查询的时间范围
        $this->calculateTimeRange($warehouseCode);
        Helper::WriteLog(
            'zipto_sales',
            '[Temu] ScanFormApply 开始 仓库: ' . $warehouseCode . ' ' . json_encode([
                'timeRange'     => $this->timeRange,
                'carrierNames'  => $this->carrierNames,
                'orderState'    => $this->orderState,
                'warehouseCode' => $warehouseCode,
            ])
        );

        $pushType = config('temu.common_uri.scan-form-apply');
        try {
            DB::beginTransaction();
            // 请求的批次不存在（被删单）  批次对应面单承运商不支持（不支持）  请求的批次状态异常（取消）
            $temuQueryBulkBatchOrderLists = $this->getQueryBulkBatchOrderLists($warehouseCode);
            if ($temuQueryBulkBatchOrderLists->isEmpty()) {
                Helper::WriteLog('zipto_sales', '[Temu] ScanFormApply 仓库: ' . $warehouseCode . ' 没有符合条件的批次订单');
            }
            // 没有数据这里不会执行
            $temuQueryBulkBatchOrderLists
                ->chunk($this->chunkSize)
                ->each(function (Collection $orders) use ($pushType, $warehouseCode) {
                    $batchOrderNos = $orders->pluck('batch_order_no')->toArray();
                    $businessData = [
                        'batchList'      => $batchOrderNos,
                        'cwProviderCode' => config('temu.cw_provider_code'),
                        'cwProviderName' => config('temu.cw_provider_name'),
                    ];
                    $request = TemuTools::addRequestCommonParams($businessData, $pushType);
                    $res = $this->sendRequest($request, [
                        'batchList' => $batchOrderNos,
                        'state'     => $this->orderState,
                        'start'     => $this->timeRange['start'],
                        'end'       => $this->timeRange['end'],
                    ], $pushType);

                    // 这里可能会存在部分失败的情况 - 如果是请求失败飞书会推送对应的请求失败
                    if ($res['success'] && !empty($res['data']['result']['scanFormRequestSuccess'])) {
                        $scanFormRequestSuccess = $res['data']['result']['scanFormRequestSuccess'];
                        foreach ($scanFormRequestSuccess as $item) {
                            // 这里一天可能会多次触发，存在相同订单 依据 scanFormSn 来创建或更新数据
                            TemuQueryCustomerLabelScanForm::updateOrCreate(
                                [
                                    'scan_form_sn' => $item['scanFormSn'],
                                ],
                                [
                                    'scan_form_sn'   => $item['scanFormSn'],
                                    'batch_list'     => $item['batchList'],
                                    'warehouse_code' => $warehouseCode,
                                ]
                            );
                            $successBatchOrderNo = collect($item['batchList'])->pluck('batchOrderNo')->toArray();
                            // 更新批次列表的状态 这里只有更新成功的 失败的不用处理 会在下次触发时重新处理
                            // 如果是一直失败就不管了 可能是订单被temu单方删除
                            // 会随着时间 被自动过滤掉
                            TemuQueryCustomerLabelBatchOrderList::whereIn('batch_order_no', $successBatchOrderNo)
                                ->get()
                                ->each(function ($order) {
                                    // 强行走审计记录
                                    $order->update(['has_apply_scan_form' => true]);
                                });
                        }
                    }
                });
            DB::commit();
            // 这里开始分发下载任务
            Helper::writeLog('zipto_sales', '[Temu] ScanFormQuery 分发 ScanFormQuery 任务 开始 仓库: ' . $warehouseCode);
            TemuQueryCustomerLabelScanForm::where('state', TemuQueryCustomerLabelScanForm::STATE_CREATING)
                ->chunk($this->queryChunkSize, function (Collection $scanForms) use ($warehouseCode) {
                    // 这里分发任务去下载 ScanForm 文件
                    ScanFormQuery::dispatch($warehouseCode, $scanForms, $this->batchUuidAndUsers)
                        ->onQueue('temu:scan-form-query')
                        ->delay(now()->addMinutes(5))
                        ->afterCommit();
                });
            Helper::writeLog('zipto_sales', '[Temu] ScanFormQuery 分发 ScanFormQuery 任务 结束 仓库: ' . $warehouseCode);
        } catch (Throwable $th) {
            DB::rollBack();
            // 飞书通知一下
            TemuNotify::temuScanFormApplyWarn(json_encode([
                'timeRange'     => $this->timeRange,
                'warehouseCode' => $warehouseCode,
                'carrierNames'  => $this->carrierNames,
                'orderState'    => $this->orderState
            ], JSON_UNESCAPED_UNICODE), $th, $pushType, Feishu::LEVEL_CRITICAL);
        }
    }

    /**
     * 计算查询时间范围 按照仓库的时区来计算
     *
     * @param  string  $warehouseCode  仓库代码
     */
    public function calculateTimeRange(string $warehouseCode): void
    {
        //查询仓库对应的时区
        $timeZone = Warehouse::where('code', $warehouseCode)->first()?->gmt_offset ?? 'Etc/GMT+6';
        // 00:00:00-17:59:59UTC-6（夏令时）  时间段A  在时间段A里面的订单  必须在当天（2025-08-05）的 0-23.59.59 内获取
        // 18:00:00-23:59:59UTC-6（夏令时）  时间段B  在时间段B里面的订单  可以在当天 （2025-08-05）18:00:00-23:59:59 以及  2025-08-06 0-23.59.59 获取
        // 定义查询时间范围,当前仓库所在地区
        $start = Carbon::now($timeZone)->subDay()->setTime(18, 0, 0); // 昨天 18:00:00
        $end = Carbon::now($timeZone)->setTime(23, 59, 59);           // 今天 23:59:59

        // 转换为北京时间（UTC+8）数据库时间
        $this->timeRange = [
            'start' => $start->timezone('Asia/Shanghai')->toDateTimeString(),
            'end'   => $end->timezone('Asia/Shanghai')->toDateTimeString(),
        ];
    }

    /**
     * 获取符合条件的批次订单列表, 按照仓库
     *
     * @param  string  $warehouseCode
     *
     * @return Collection
     */
    public function getQueryBulkBatchOrderLists(string $warehouseCode): Collection
    {
        return TemuQueryCustomerLabelBatchOrderList::whereIn('state', $this->orderState)
            ->whereBetween('created_at', $this->timeRange)
            ->whereHas('bulkBatchOrder', fn($query) => $query->whereIn('carrier_name', $this->carrierNames)->where('cw_warehouse_code', $warehouseCode))
            ->whereHas('bulkOutboundOrder', fn($query) => $query->where('scan_order_at', '<=', $this->timeRange['end']))
            ->where('has_apply_scan_form', false)
            ->get();
    }
}
// @codingStandardsIgnoreEnd
