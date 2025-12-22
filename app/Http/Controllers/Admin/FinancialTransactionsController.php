<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\LogicException;
use App\Models\FinancialTransaction;
use App\Http\Requests\Admin\FinancialTransactionsController\StoreRefundRequest;
use App\Http\Requests\Admin\FinancialTransactionsController\StoreSurchargeRequest;
use App\Http\Requests\Admin\FinancialTransactionsController\StoreVirtualRechargeRequest;
use App\Http\Requests\Admin\FinancialTransactionsController\UpdateRequest;
use Illuminate\Support\Facades\DB;
use App\Helper;
use Exception;
use Illuminate\Http\Request;
use App\Http\Requests\Admin\FinancialTransactionsController\RejectRequest;
use App\Http\Requests\Admin\FinancialTransactionsController\IndexRequest;
use App\Services\Business\AsyncTask\ExcelReader\Service\Host\FinancialTransaction\SpecialRefundReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Host\FinancialTransaction\StatementRefundReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Host\FinancialTransaction\SurchargeReader;
use App\Services\Business\AsyncTask\ExcelWriter\Manager\Host\Financial\FinancialTransactionsExcelWriter;
use App\Services\Business\AsyncTask\ExcelWriter\Service\Financial\FinancialTransactionWriter;
use App\Services\Business\AsyncTask\AsyncTaskService;
use App\Services\Global\SnowflakeService;
use App\Services\Internal\Notify\Feishu;
use Carbon\Carbon;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Auth;
use App\AdminUser;

class FinancialTransactionsController extends BaseController
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    /**
     * @throws LogicException
     */
    public function index(IndexRequest $request)
    {
        $queryTransactionId = $request->input('queryTransactionId');
        $queryUserId = $request->input('queryUserId');
        $queryType = $request->input('queryType');
        $queryState = $request->input('queryState');
        $queryCurrency = $request->input('currency');
        $statementId = $request->input('statementId');
        $queryDateRange = $request->input('queryDateRange');
        $chargeDateRange = $request->input('chargeDateRange');
        $reviewDateRange = $request->input('reviewDateRange');
        $queryReviewer = $request->input('reviewer');
        $queryCreator = $request->input('creator');
        $queryReviewAmount = $request->input('reviewAmount');
        $exportExcel = $request->input('exportExcel', false);

        // 精准查询移除时间限制
        $removeTime = false;

        $orders_query = FinancialTransaction::query()->with(['user:id,name', 'adminUser:id,username,default_warehouse', 'reviewAdminUser:id,username,default_warehouse'])->withTrashed()
            ->orderBy('deleted_at', 'desc')
            ->orderBy('id', 'desc');

        if ($queryTransactionId) {
            $queryOrderIds = explode(',', $queryTransactionId);

            if (count($queryOrderIds) > 1) {
                $orders_query->where(function ($query) use ($queryOrderIds) {
                    $query->whereIn('transactionId', $queryOrderIds);
                });
            } else {
                $qOrderId = array_pop($queryOrderIds);
                $orders_query->where(function ($query) use ($qOrderId) {
                    $query->where('transactionId', $qOrderId);
                });
            }
            // 根据订单查找，属于精确查找，不用限制时间了
            $removeTime = true;
        }

        if ($queryUserId) {
            $orders_query->where('user_id', $queryUserId);
            // 根据用户id查找，属于精确查找，不用限制时间了
            $removeTime = true;
        }

        if ($queryCreator) {
            /** @phpstan-ignore-next-line */
            $orders_query->whereHas('adminUser', function ($q) use ($queryCreator) {
                $q->where('username', 'like', "%{$queryCreator}%");
            });
            $removeTime = true;
        }

        if ($queryReviewAmount != null) {
            $reviewAmountConfig = config('financial')['filters']['review_amount'] ?? [];
            if (isset($reviewAmountConfig[$queryReviewAmount])) {
                $amountRange = $reviewAmountConfig[$queryReviewAmount];
                $orders_query->whereBetween('amount', [$amountRange['gt'], $amountRange['lte']]);
                $removeTime = true;
            }
        }

        if ($queryType) {
            if (Str::endsWith($queryType, '_refund')) {
                // 返款类型特殊处理
                $orders_query->where('type', FinancialTransaction::TYPE_REFUND)->where('refund_type', $queryType);
            } else {
                $orders_query->where('type', $queryType);
            }
            // 根据用户id查找，属于精确查找，不用限制时间了
            $removeTime = true;
        }

        if ($statementId) {
            $orders_query->where('statementId', $statementId);
            // 根据用户id查找，属于精确查找，不用限制时间了
            $removeTime = true;
        }

        if ($queryCurrency) {
            $orders_query->where('currency', $queryCurrency);
            // 根据货币查找，属于精确查找，不用限制时间了
            $removeTime = true;
        }

        if ($queryState) {
            switch ($queryState) {
                case 'deleted': // 已删除
                    $orders_query->whereNotNull('deleted_at');
                    break;
                default: // 正常查询
                    $orders_query->where('state', $queryState)
                        ->whereNull('deleted_at');
                    break;
            }
        }

        if ($queryDateRange) {
            [$startDate, $endDate] = explode(' - ', $queryDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();
            $orders_query->whereBetween('created_at', [$from, $to]);
            $removeTime = true;
        }

        if ($chargeDateRange) {
            [$startDate, $endDate] = explode(' - ', $chargeDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();
            $orders_query->whereBetween('charged_at', [$from, $to]);
            $removeTime = true;
        }

        if ($reviewDateRange) {
            [$startDate, $endDate] = explode(' - ', $reviewDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();
            $orders_query->whereBetween('reviewed_at', [$from, $to]);
            $removeTime = true;
        }

        if ($queryReviewer) {
            // 财务 按角色查询
            // 徐易 和 张昊铱 按用户查询
            $reviewers = config('financial')['review_rule'];
            foreach ($reviewers as $type) {
                foreach ($type as $rule) {
                    if ($rule['name'] == $queryReviewer) {
                        if ($rule['type'] == 'user') {
                            // 如果是用户直接查询
                            $orders_query->whereJsonContains('reviewer_users', $rule['user_id']);
                        } else {
                            $orders_query->whereJsonContains('reviewer_roles', $rule['role_id']);
                        }
                        $removeTime = true;
                        break 2;
                    }
                }
            }
        }

        if ($exportExcel) {
            $startTime = date('Y-m-d H:i:s', time());
            //创建任务
            /** @var AdminUser $user */
            $user = Auth::guard('admin')->user();
            $fileName = FinancialTransactionsExcelWriter::getExcelName($queryUserId ?: $user->id);
            try {
                $dataRedis['list'] = (new FinancialTransactionWriter(
                    $orders_query->get(),
                    $fileName
                ))->toDataArray();
                $makeData = FinancialTransactionsExcelWriter::makeNew(
                    [SnowflakeService::getInstance()->snowflake->id()],
                    $user,
                    [
                        'taskHash' => [
                            'queryTransactionId'     => $queryTransactionId,
                            'queryUserId'      => $queryUserId,
                            'queryType' => $queryType,
                            'queryState'   => $queryState,
                            'queryCurrency'    => $queryCurrency,
                            'statementId'     => $statementId,
                            'queryDateRange' => $queryDateRange,
                            'chargeDateRange' => $chargeDateRange,
                            'reviewDateRange' => $reviewDateRange,
                            'queryReviewer' => $queryReviewer,
                            'queryCreator' => $queryCreator,
                            'queryReviewAmount' => $queryReviewAmount,
                        ],
                        'concurrency' => FinancialTransactionsExcelWriter::$concurrency,
                    ],
                    $startTime
                );
                $dataRedis['id'] = $makeData->getModelId();
                $dataRedis['exportName'] = $fileName;
                $res = (new AsyncTaskService())
                    ->redisLPush(FinancialTransactionsExcelWriter::TYPE, $dataRedis);
                return $this->response([
                    'res' => $res,
                    'taskName' => $dataRedis['exportName'],
                    'id' => $makeData->getModelId()]);
            } catch (LogicException | Exception $e) {
                $message = $e->getMessage();
                $traceText = $e->getTraceAsString();
                Feishu::sendNotifyText(
                    FinancialTransactionsExcelWriter::$name . "异常信息 {$message}，trace：" . str_limit($traceText, 1000),
                    Feishu::LEVEL_WARN
                );
                Helper::writeLog('async_excel_writer_log', $message);
                throw new LogicException(Helper::trans('exceptions.common.message', ['message' => $e->getMessage()]));
            }
        }

        $orders = $orders_query->paginate(request('perPage', 20));

        return $this->response($orders);
    }

    /**
     * 虚拟充值
     *
     * @return \Illuminate\Http\Response
     */
    public function storeVirtualRecharge(StoreVirtualRechargeRequest $request)
    {
        DB::transaction(function () use ($request) {
            $transaction = new FinancialTransaction(
                $request->only(
                    'user_id',
                    'currency',
                    'amount',
                    'remark',
                    'charged_at',
                )
            );
            $transaction->type = FinancialTransaction::TYPE_VIRTUAL_RECHARGE;
            $transaction->admin_id = \auth('admin')->id();
            $transaction->save();
            // 立即提交
            if ($request->input('confirm')) {
                if ($transaction->canSubmit()) {
                    $transaction->runEvent('submit');
                }
            }
        });
        return $this->response();
    }

    /**
     * 返款
     *
     * @param  StoreRefundRequest  $request
     * @return \Illuminate\Http\Response
     */
    public function storeRefund(StoreRefundRequest $request)
    {
        DB::transaction(function () use ($request) {
            $transaction = new FinancialTransaction(
                $request->only(
                    'user_id',
                    'refund_type',
                    'currency',
                    'amount',
                    'remark',
                    'statements',
                    'attachments',
                    'images',
                    'refund_dimension',
                    'refund_warehouse_id',
                    'refund_inbound_orders'
                )
            );
            $transaction->type = FinancialTransaction::TYPE_REFUND;
            $transaction->admin_id = \auth('admin')->id();
            $transaction->save();

            if ($request->input('refund_type') === FinancialTransaction::REFUND_TYPE_STATEMENT) {
                // 更新流水已返款金额
                $transaction->validateStatements();
            }
            // 立即提交
            if ($request->input('confirm')) {
                if ($transaction->canSubmit()) {
                    $transaction->runEvent('submit');
                }
            }
        });
        return $this->response();
    }

    public function batchStoreRefunds(Request $request)
    {
        if (!$request->hasFile('file')) {
            throw new LogicException(Helper::trans('outbound-orders.batch-store.file-upload-error'), 422);
        }

        $refundType = $request->post('type');
        $RefundReader = match ($refundType) {
            FinancialTransaction::REFUND_TYPE_SPECIAL => new SpecialRefundReader(),# 特殊返款
            FinancialTransaction::REFUND_TYPE_STATEMENT => new StatementRefundReader(), // 流水返款
            default => throw new LogicException(Helper::trans('financial-transactions.import-type.unkown'), 422),
        };
        try {
            $response = $RefundReader->pushAsyncTask($request->file('file'));
            return $this->response($response);
        } catch (LogicException $e) {
            $message = $e->getMessage();
            throw new LogicException(Helper::trans('outbound-orders.async-excel-reader.error-message', ['message' => $message]));
        } catch (Exception $e) {
            $message = $e->getMessage();
            $traceText = $e->getTraceAsString();
            Helper::writeLog('async_excel_reader_log', [$message, $traceText]);
            throw new LogicException(Helper::trans('outbound-orders.async-excel-reader.error-message', ['message' => $e->getMessage()]));
        }
    }

    /**
     * 额外扣费
     *
     * @param  StoreSurchargeRequest  $request
     * @return \Illuminate\Http\Response
     */
    public function storeSurcharge(StoreSurchargeRequest $request)
    {
        DB::transaction(function () use ($request) {
            $transaction = new FinancialTransaction(
                $request->only(
                    'user_id',
                    'currency',
                    'amount',
                    'remark',
                    'charge_items',
                )
            );
            $transaction->type = FinancialTransaction::TYPE_SURCHARGE;
            $transaction->admin_id = \auth('admin')->id();
            $transaction->save();

            // 立即确认
            if ($request->input('confirm')) {
                if ($transaction->canSubmit()) {
                    $transaction->runEvent('submit');
                }
            }
        });
        return $this->response();
    }

    public function batchStoreSurcharges(Request $request)
    {
        if (!$request->hasFile('file')) {
            throw new LogicException(Helper::trans('outbound-orders.batch-store.file-upload-error'), 422);
        }
        $SurchargeReader = new SurchargeReader();
        try {
            $response = $SurchargeReader->pushAsyncTask($request->file('file'));
            return $this->response($response);
        } catch (LogicException $e) {
            $message = $e->getMessage();
            throw new LogicException(Helper::trans('outbound-orders.async-excel-reader.error-message', ['message' => $message]));
        } catch (Exception $e) {
            $message = $e->getMessage();
            $traceText = $e->getTraceAsString();
            Helper::writeLog('async_excel_reader_log', [$message, $traceText]);
            throw new LogicException(Helper::trans('outbound-orders.async-excel-reader.error-message', ['message' => $e->getMessage()]));
        }
    }

    public function show($id)
    {
        $transaction = FinancialTransaction::query()->with(['user:id,name', 'adminUser:id,username,default_warehouse', 'reviewAdminUser:id,username,default_warehouse'])->find($id);
        if (!$transaction) {
            throw new LogicException(Helper::trans("financial-transactions.id-not-found"));
        }
        return $this->response($transaction);
    }

    /**
     * 撤回草稿
     */
    public function revert($id)
    {
        /** @var FinancialTransaction|null $transaction */
        $transaction = FinancialTransaction::query()->find($id);
        if (!$transaction) {
            throw new LogicException(Helper::trans("financial-transactions.id-not-found"));
        }

        if ($transaction->admin_id != Auth::id()) {
            throw new LogicException(Helper::trans("financial-transactions.only-creator-can-revert"));
        }

        if ($transaction->canRunEvent('revert')) {
            $transaction->runEvent('revert');
        } else {
            throw new LogicException(Helper::trans("financial-transactions.wrong-state"));
        }

        return $this->response();
    }

    /**
     * 通过审核
     */
    public function confirm($id)
    {
        $transaction = FinancialTransaction::query()->find($id);
        if (!$transaction) {
            throw new LogicException(Helper::trans("financial-transactions.id-not-found"));
        }

        if (!$transaction->canConfirm()) {
            throw new LogicException(Helper::trans("financial-transactions.wrong-state"));
        }

        if ($transaction->canRunEvent('confirm')) {
            DB::transaction(function () use ($transaction) {
                $transaction->runEvent('confirm');
            });
        }

        return $this->response();
    }

    /**
     * 通过审核
     */
    public function submit($id)
    {
        $transaction = FinancialTransaction::query()->find($id);
        if (!$transaction) {
            throw new LogicException(Helper::trans("financial-transactions.id-not-found"));
        }

        if (!$transaction->canSubmit()) {
            throw new LogicException(Helper::trans("financial-transactions.wrong-state"));
        }

        if ($transaction->canRunEvent('submit')) {
            DB::transaction(function () use ($transaction) {
                $transaction->runEvent('submit');
            });
        }

        return $this->response();
    }

    /**
     * 通过审核
     */
    public function approve($id)
    {
        /** @var FinancialTransaction|null $transaction */
        $transaction = FinancialTransaction::query()->find($id);
        if (!$transaction) {
            throw new LogicException(Helper::trans("financial-transactions.id-not-found"));
        }

        if (!$transaction->canReview()) {
            throw new LogicException(Helper::trans("financial-transactions.no-review-permissions"));
        }

        if ($transaction->type == FinancialTransaction::TYPE_VIRTUAL_RECHARGE) {
            // 当前时间晚于或等于 charged_at
            $today = Carbon::now()->startOfDay();
            $chargedAt = Carbon::parse($transaction->charged_at)->startOfDay();
            if ($today->gte($chargedAt)) {
                throw new LogicException(Helper::trans('financial-transactions.review-too-late'));
            }
        }

        if ($transaction->refund_type === FinancialTransaction::REFUND_TYPE_STATEMENT) {
            // 校验流水情况
            $transaction->validateStatements(true);
        }

        if ($transaction->canRunEvent('approve')) {
            DB::transaction(function () use ($transaction) {
                $transaction->reviewed_at = now();
                $transaction->review_admin_id = \auth('admin')->id();
                $transaction->save();
                $transaction->runEvent('approve');
            });
        }

        return $this->response();
    }

    /**
     * 驳回审核
     */
    public function reject(RejectRequest $request, $id)
    {
        /** @var FinancialTransaction|null $transaction */
        $transaction = FinancialTransaction::query()->find($id);
        if (!$transaction) {
            throw new LogicException(Helper::trans("financial-transactions.id-not-found"));
        }

        if (!$transaction->canReview()) {
            throw new LogicException(Helper::trans("financial-transactions.no-review-permissions"));
        }

        if ($transaction->canRunEvent('reject')) {
            DB::transaction(function () use ($transaction, $request) {
                $transaction->review_reason = $request->review_reason;
                $transaction->reviewed_at = now();
                $transaction->review_admin_id = \auth('admin')->id();
                $transaction->save();
                $transaction->runEvent('reject');
            });
        }

        return $this->response();
    }

    /**
     * 查询费用名目列表
     *
     */
    public function chargeItems()
    {
        $service = app('user_panel');
        $chargeItems = $service->getSurchargeNames();
        return $this->response($chargeItems);
    }

    /**
     * 查询审核者规则
     *
     */
    public function reviewer()
    {
        $config = config('financial');
        return $this->response($config);
    }

    public function edit($id)
    {
        $transaction = FinancialTransaction::query()->with(['user:id,name', 'adminUser:id,username,default_warehouse', 'reviewAdminUser:id,username,default_warehouse'])->find($id);
        if (!$transaction) {
            throw new LogicException(Helper::trans("financial-transactions.id-not-found"));
        }
        return $this->response($transaction);
    }

    public function update($id, UpdateRequest $request)
    {
        /** @var FinancialTransaction|null $transaction */
        $transaction = FinancialTransaction::query()->find($id);
        if (!$transaction) {
            throw new LogicException(Helper::trans("financial-transactions.id-not-found"));
        }

        if (!$transaction->canUpdate()) {
            throw new LogicException(Helper::trans("financial-transactions.wrong-state"));
        }

        DB::transaction(function () use ($transaction, $request) {
            $transaction->update($request->only(
                'user_id',
                'currency',
                'amount',
                'refund_type',
                'remark',
                'charge_items',
                'statements',
                'charged_at',
                'attachments',
                'images',
                'refund_dimension',
                'refund_warehouse_id',
                'refund_inbound_orders'
            ));
            if ($request->input('refund_type') === FinancialTransaction::REFUND_TYPE_STATEMENT) {
                // 校验流水情况
                $transaction->validateStatements();
            }
            $transaction->updateReviewer();

            // 立即确认
            if ($request->input('confirm')) {
                if ($transaction->canSubmit()) {
                    $transaction->runEvent('submit');
                }
            }
        });
        return $this->response();
    }

    public function duplicate($id)
    {
        $transaction = FinancialTransaction::query()->find($id);
        if (!$transaction) {
            throw new LogicException(Helper::trans("financial-transactions.id-not-found"));
        }

        if (!$transaction->canDuplicate()) {
            throw new LogicException(Helper::trans("financial-transactions.wrong-state"));
        }
        DB::transaction(function () use ($transaction) {
            $newTransaction = new FinancialTransaction(
                $transaction->only(
                    [
                        'type',
                        'refund_type',
                        'user_id',
                        'currency',
                        'amount',
                        'remark',
                        'charge_items',
                        'statements',
                        'charged_at',
                        'attachments',
                        'images',
                        'refund_dimension',
                        'refund_warehouse_id',
                        'refund_inbound_orders'
                    ]
                )
            );
            $newTransaction->admin_id = \auth('admin')->id();
            $newTransaction->save();
        });
        return $this->response();
    }

    public function destroy($id)
    {
        $transaction = FinancialTransaction::find($id);

        if (!$transaction) {
            throw new LogicException(Helper::trans("financial-transactions.id-not-found"));
        }

        if ($transaction->canDelete()) {
            $transaction->delete();
        }

        return $this->response();
    }
}
