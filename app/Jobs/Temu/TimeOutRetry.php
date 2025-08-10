<?php

namespace App\Jobs\Temu;

use App\Jobs\Temu\Http\TemuHttp;
use App\Jobs\Temu\Log\LogService;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\Models\Temu\TemuQueryPushErrorLog;
use App\Services\Business\Notify\TemuNotify;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;

class TimeOutRetry implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use TemuHttp;
    use LogService;

    // 目前所有的推送类型
    public const ALL_PUSH_TYPE = [
        'bulk.outbound.order.rollback.status.change.push',     // 大宗出库单状态回滚推送
        'bulk.confirm.fail.outbound.order.status.change.push', // 大宗出库单状态确认失败推送
        'bulk.outbound.order.admin.delete.change.push',        // 大宗出库单管理员删除状态推送
        'bulk.bg.certified.warehouse.order.status.change',     // 大宗出库单状态变更推送
        'bg.certified.warehouse.delivery.fee.calc.push',       // 小包出库单运费计算推送
        'outbound.order.rollback.status.change.push',          // 小包出库单状态回滚推送'             // 线上暂时未触发过
        'confirm.fail.outbound.order.status.change.push',      // 小包出库单状态确认失败推送
        'outbound.order.admin.delete.change.push',             // 小包出库单管理员删除状态推送
        'bg.certified.warehouse.order.shippingInfo.push',      // 小包出库单发运信息推送
        'bg.certified.warehouse.order.status.change',          // 小包出库单状态变更推送
        'bg.certified.warehouse.outbound.order.info.push',     // 小包出库单信息推送
        'bg.certified.warehouse.sku.info.change.push',         // 商品信息变更推送
        'bg.certified.warehouse.inventory.change.push',        // 库存变更推送
        'bg.certified.warehouse.token.info.push',              // 建联信息推送
        'temu.certified.warehouse.waybill.scan.form.apply',    // 扫描表单申请推送
        'temu.certified.warehouse.waybill.scan.form.query',    // 扫描表单查询推送
    ];

    // 需要重试的推送类型
    public const NEED_RETRY = [
        'bulk.outbound.order.rollback.status.change.push',     // 大宗出库单状态回滚推送
        'bulk.confirm.fail.outbound.order.status.change.push', // 大宗出库单状态确认失败推送
        'bulk.outbound.order.admin.delete.change.push',        // 大宗出库单管理员删除状态推送
        'outbound.order.rollback.status.change.push',          // 小包出库单状态回滚推送'             // 线上暂时未触发过
        'confirm.fail.outbound.order.status.change.push',      // 小包出库单状态确认失败推送
        'outbound.order.admin.delete.change.push',             // 小包出库单管理员删除状态推送
        'bg.certified.warehouse.order.shippingInfo.push',      // 小包出库单发运信息推送
        'bg.certified.warehouse.order.status.change',          // 小包出库单状态变更推送
        'bulk.bg.certified.warehouse.order.status.change',     // 大宗出库单状态变更推送
    ];

    // 不需要重试的推送类型
    public const NO_NEED_RETRY = [
        'bg.certified.warehouse.delivery.fee.calc.push',       // 小包出库单运费计算推送
        'bg.certified.warehouse.outbound.order.info.push',     // 小包出库单信息推送
        'bg.certified.warehouse.sku.info.change.push',         // 商品信息变更推送
        'bg.certified.warehouse.inventory.change.push',        // 库存变更推送
        'bg.certified.warehouse.token.info.push',              // 建联信息推送
        'temu.certified.warehouse.waybill.scan.form.apply',    // 扫描表单申请推送
        'temu.certified.warehouse.waybill.scan.form.query',    // 扫描表单查询推送
    ];

    private string $pushId;
    private string $pushType;

    /**
     * Create a new job instance.
     *
     * @param  string  $pushId
     * @param  string  $pushType
     */
    public function __construct(string $pushId, string $pushType)
    {
        $this->pushId = $pushId;
        $this->pushType = $pushType;
    }


    /**
     * 重试超时的推送任务
     *
     * @return void
     */
    public function handle(): void
    {
        // 查询对应的推送错误日志
        $temuQueryPushErrorLog = TemuQueryPushErrorLog::query()
            ->where('push_id', $this->pushId)
            ->where('push_type', $this->pushType)
            ->first();
        // 没有找到对应的记录,不执行 || 重试次数达到配置次数,不执行
        if (!$temuQueryPushErrorLog || $temuQueryPushErrorLog->retry_times >= config('temu.time_out_retry_times')) {
            return;
        }
        switch ($this->pushType) {
            case 'bulk.outbound.order.rollback.status.change.push':
            case 'bulk.confirm.fail.outbound.order.status.change.push':
            case 'bulk.outbound.order.admin.delete.change.push':
            case 'outbound.order.rollback.status.change.push':
            case 'confirm.fail.outbound.order.status.change.push':
            case 'outbound.order.admin.delete.change.push':
                $this->retryDeleteStatusChange($temuQueryPushErrorLog, $this->pushId);
                break;
            case 'bg.certified.warehouse.order.shippingInfo.push':
                $this->retryShippingInfoPush($temuQueryPushErrorLog, $this->pushId);
                break;
            case 'bg.certified.warehouse.order.status.change':
            case 'bulk.bg.certified.warehouse.order.status.change':
                // 大宗订单状态变更推送和小包订单状态变更推送
                $this->retryOrderStatusChange($temuQueryPushErrorLog, $this->pushId);
                break;
            default:
                return;
        }
    }


    /**
     * @desc 重试删除状态变更 99 异常状态
     *
     * @param  TemuQueryPushErrorLog  $temuQueryPushErrorLog
     * @param  string                 $pushId
     *
     * @return void
     */
    private function retryDeleteStatusChange(TemuQueryPushErrorLog $temuQueryPushErrorLog, string $pushId): void
    {
        // 这里不需要判断订单状态
        $retryTimes = $this->addRetryTimes($temuQueryPushErrorLog);
        $request = $this->recalculateSign(($temuQueryPushErrorLog));
        // 重新推送
        $this->sendRequest($request, $temuQueryPushErrorLog->append, $temuQueryPushErrorLog->push_type, $pushId, $retryTimes);
    }


    /**
     * @desc 重试发运信息推送
     *
     * @param  TemuQueryPushErrorLog  $temuQueryPushErrorLog
     * @param  string                 $pushId
     *
     * @return void
     */
    private function retryShippingInfoPush(TemuQueryPushErrorLog $temuQueryPushErrorLog, string $pushId): void
    {
        $temuQueryOrderListsId = $temuQueryPushErrorLog->append['temu_query_order_lists_id'] ?? null;
        if (!$temuQueryOrderListsId) {
            return;
        }
        // 查询下当前订单抽象层的状态
        $temuQueryBatchOrderList = TemuQueryBatchOrderList::where('id', $temuQueryOrderListsId)
            ->where('state', '!=', TemuQueryBatchOrderList::STATE_SHIPPED)
            ->first();

        if (!$temuQueryBatchOrderList) {
            // 可能被删除了
            // 已发货状态不太可能，因为发货完成的前必须有成功推送发运信息
            return;
        }
        $retryTimes = $this->addRetryTimes($temuQueryPushErrorLog);
        $request = $this->recalculateSign(($temuQueryPushErrorLog));
        // 重新推送
        $this->sendRequest($request, $temuQueryPushErrorLog->append, $temuQueryPushErrorLog->push_type, $pushId, $retryTimes);
    }


    /**
     * @desc 重试订单状态变更推送
     *       只重试发货完成状态 50
     *
     * @param  TemuQueryPushErrorLog  $temuQueryPushErrorLog
     * @param  string                 $pushId
     *
     * @return void
     */
    private function retryOrderStatusChange(TemuQueryPushErrorLog $temuQueryPushErrorLog, string $pushId): void
    {
        // 只重试 50 发货完成状态
        $request = $temuQueryPushErrorLog->request;
        $orderStatus = $request['orderStatus'] ?? null;
        if ($orderStatus != 50) {
            // 不是发货完成状态 不重试
            return;
        }
        $retryTimes = $this->addRetryTimes($temuQueryPushErrorLog);
        $request = $this->recalculateSign(($temuQueryPushErrorLog));
        // 重新推送
        $this->sendRequest($request, $temuQueryPushErrorLog->append, $temuQueryPushErrorLog->push_type, $pushId, $retryTimes);
    }


    /**
     * @desc 增加重试次数
     *
     * @param  TemuQueryPushErrorLog  $temuQueryPushErrorLog
     *
     * @return int
     */
    private function addRetryTimes(TemuQueryPushErrorLog $temuQueryPushErrorLog): int
    {
        $temuQueryPushErrorLog->retry_times += 1;
        $temuQueryPushErrorLog->save();
        return $temuQueryPushErrorLog->retry_times;
    }


    /**
     * @desc 重新计算签名
     *
     * @param  TemuQueryPushErrorLog  $temuQueryPushErrorLog
     *
     * @return array
     */
    private function recalculateSign(TemuQueryPushErrorLog $temuQueryPushErrorLog): array
    {
        // 处理一下签名和时间戳
        $request = $temuQueryPushErrorLog->request;
        unset($request['sign']);
        $request['timestamp'] = time();
        $request['sign'] = TemuTools::makeSign($request);
        return $request;
    }


    /**
     * @desc 发起推送请求
     *
     * @param  array   $request
     * @param  array   $logAppend
     * @param  string  $pushType
     * @param  string  $pushId
     * @param  int     $retryTimes
     *
     * @return array|null
     */
    private function sendRequest(array $request, array $logAppend, string $pushType, string $pushId, int $retryTimes): ?array
    {
        $hostArr = $this->getHost();
        $host = $hostArr['host'];
        $temuHost = $hostArr['temu_host'];

        try {
            $response = Http::timeout(20)
                ->retry(3, 1000)
                ->withHeaders(['Content-Type' => 'application/json'])
                ->post($host, $request);

            $res = $response->json();

            if (in_array($pushType, $this->getEmptyResultArr()) && $res['success']) {
                $this->logSuccess($response, $request, $logAppend, $pushType, $host, $temuHost);
                // 针对扫描表单申请和查询接口的特殊处理
                if (in_array($pushType, $this->getScanFormArr())) {
                    return ['success' => true, 'message' => 'success', 'data' => $res];
                }
                return ['success' => true, 'message' => 'success'];
            } elseif ($res['success'] && $res['result']['success']) {
                $this->logSuccess($response, $request, $logAppend, $pushType, $host, $temuHost);
            } else {
                return $this->handleLogicError($res, $request, $logAppend, $pushType, $host, $temuHost);
            }
        } catch (ConnectionException $e) {
            return $this->handleConnectionError($e, $request, $logAppend, $pushType, $host, $temuHost, $pushId, $retryTimes);
        } catch (RequestException $e) {
            return $this->handleRequestError($e, $request, $logAppend, $pushType, $host, $temuHost);
        } catch (Exception $e) {
            return $this->handleGeneralError($e, $request, $logAppend, $pushType, $host, $temuHost);
        }

        return null;
    }

    /**
     * @desc 处理链接错误
     * @override
     *
     * @param          $e
     * @param          $request
     * @param          $logAppend
     * @param          $pushType
     * @param          $host
     * @param          $temuHost
     * @param  string  $pushId
     * @param  int     $retryTimes
     *
     * @return array|null
     */
    private function handleConnectionError($e, $request, $logAppend, $pushType, $host, $temuHost, string $pushId, int $retryTimes): ?array
    {
        // @codingStandardsIgnoreStart
        $message = [
            'push_type'   => $pushType,
            'host'        => $host,
            'origin_host' => $temuHost,
            'append'      => $logAppend,
            'request'     => $request,
            'response'    => ['error' => 'http链接错误: ' . $e->getMessage()],
            'push_id'     => $pushId,
            'retry_times' => '已重试' . $retryTimes . '次'
        ];
        TemuNotify::pushError(json_encode($message, JSON_UNESCAPED_UNICODE), $e, $this->getSendLevel($pushType, $request));
        // $this->saveErrorLog($message); 这里不需要记录错误日志，因为是重试任务
        if ($pushType === config('temu.common_uri.token-info-push')) {
            return ['success' => false, 'message' => $e->getMessage()];
        }

        // 针对扫描表单申请和查询接口的特殊处理
        if (in_array($pushType, $this->getScanFormArr())) {
            return ['success' => false, 'message' => $e->getMessage(), 'data' => $message['response']];
        }

        // 检查重试次数是否超过配置次数
        if ($retryTimes < config('temu.time_out_retry_times')) {
            TimeOutRetry::dispatch($pushId, $pushType)->onQueue('temu:time-out-retry')->afterCommit()->delay(Carbon::now()->addMinutes(30));
        }

        return null;
    }
}
