<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Business\Recharge\OfflineRechargeManager;
use App\Services\Business\Recharge\RechargeRecordManager;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\Admin\OfflineChargeController\StoreRequest;
use App\Http\Requests\Admin\OfflineChargeController\UpdateRequest;
use Illuminate\Http\JsonResponse;
use Carbon\Carbon;
use App\AdminUser;
use App\ChargeOrder;
use Illuminate\Support\Facades\Auth;

class OfflineChargeController extends Controller
{
    protected $offlineRechargeManager;
    protected $rechargeRecordManager;

    /**
     * 构造函数
     *
     * @param OfflineRechargeManager $offlineRechargeManager
     * @param RechargeRecordManager $rechargeRecordManager
     */
    public function __construct(
        OfflineRechargeManager $offlineRechargeManager,
        RechargeRecordManager $rechargeRecordManager
    ) {
        $this->offlineRechargeManager = $offlineRechargeManager;
        $this->rechargeRecordManager = $rechargeRecordManager;
    }

    /**
     * 获取银行账户信息
     *
     * @return JsonResponse
     */
    public function getBankAccounts(): JsonResponse
    {
        try {
            $channels = $this->offlineRechargeManager->getAvailableBankChannels();
            $bankAccounts = [];

            foreach ($channels as $channel) {
                $bankAccount = $this->offlineRechargeManager->getBankAccountsByChannel($channel);
                if ($bankAccount) {
                    $bankAccounts[] = [
                        'channel_name' => $bankAccount->channel_name,
                        'account_info' => $bankAccount->account_info,
                        'supported_currencies' => $bankAccount->supported_currencies,
                    ];
                }
            }

            return $this->response([
                'bank_accounts' => $bankAccounts,
                'user' => Auth::user()
            ]);
        } catch (\Exception $e) {
            return $this->response([], $e->getMessage(), 500);
        }
    }

    /**
     * 重新提交线下充值申请（获取原申请数据）
     *
     * @param int $id 充值订单ID
     * @return JsonResponse
     */
    public function resubmit($id): JsonResponse
    {
        try {
            $chargeOrder = $this->offlineRechargeManager->getOfflineRechargeDetail($id, Auth::id());

            // 检查订单状态是否可以重新提交
            if ($chargeOrder->pay_state !== 'rejected') {
                throw new LogicException(Helper::trans('offline-recharge.order-not-resubmittable'));
            }

            // 返回原订单数据供前端预填充表单
            $originalData = [
                'amount' => $chargeOrder->amount,
                'currency' => $chargeOrder->currency,
                'remittance_date' => Carbon::parse($chargeOrder->remittance_date)->format('Y-m-d'),
                'remittance_channel' => $chargeOrder->remittance_channel,
                'remittance_currency' => $chargeOrder->remittance_currency,
                'payer_name' => $chargeOrder->payer_name,
                'payment_voucher' => $chargeOrder->payment_voucher,
            ];

            return $this->response([
                'original_data' => $originalData
            ], Helper::trans('offline-recharge.resubmit-data-loaded'));
        } catch (LogicException $e) {
            return $this->response([], $e->getMessage(), 404);
        } catch (\Exception $e) {
            return $this->response([], Helper::trans('offline-recharge.resubmit-failed'), 500);
        }
    }

    /**
     * 提交线下充值申请
     *
     * @param StoreRequest $request
     * @return JsonResponse
     */
    public function store(StoreRequest $request): JsonResponse
    {
        try {
            $data = $request->only([
                'amount', 'currency', 'remittance_date', 'remittance_channel',
                'remittance_currency', 'payer_name', 'payment_voucher','user_id'
            ]);
            $data['creator_id'] = Auth::id();
            $data['creator_type'] = AdminUser::class;
            $data['user_visible'] = false; //由管理员创建的充值记录，用户不可见

            $chargeOrder = $this->offlineRechargeManager->submitOfflineRechargeApplication($data);

            return $this->response();
        } catch (LogicException $e) {
            return $this->response([], $e->getMessage(), 400);
        } catch (\Exception $e) {
            return $this->response([], Helper::trans('offline-recharge.submit-failed'), 500);
        }
    }


    /**
     * 线下充值申请修改
     *
     * @param UpdateRequest $request
     * @return JsonResponse
     */
    public function update($id, UpdateRequest $request): JsonResponse
    {
        try {
            $data = $request->only([
                'user_id',
                'amount',
                'currency',
                'remittance_date',
                'remittance_channel',
                'remittance_currency',
                'payer_name',
                'payment_voucher'
            ]);
            $data['id'] = $id;

            $this->offlineRechargeManager->updateOfflineRechargeOrder($data);

            return $this->response();
        } catch (LogicException $e) {
            return $this->response([], $e->getMessage(), 400);
        } catch (\Exception $e) {
            return $this->response([], Helper::trans('offline-recharge.update-failed'), 500);
        }
    }
    /**
     * 确认提交
     *
     * @param int $id 充值订单ID
     * @return JsonResponse
     */
    public function confirm($id): JsonResponse
    {
        try {
            $this->rechargeRecordManager->confirmOfflineRecharge($id);
            return $this->response([]);
        } catch (LogicException $e) {
            return $this->response([], $e->getMessage(), 422);
        } catch (\Exception $e) {
            return $this->response([], Helper::trans('offline-recharge.resubmit-failed'), 500);
        }
    }

    /**
     * 撤回草稿
     *
     * @param int $id 充值订单ID
     * @return JsonResponse
     */
    public function revert($id): JsonResponse
    {
        try {
            $this->rechargeRecordManager->revertOfflineRecharge($id);
            return $this->response([]);
        } catch (LogicException $e) {
            return $this->response([], $e->getMessage(), 404);
        } catch (\Exception $e) {
            return $this->response([], Helper::trans('offline-recharge.resubmit-failed'), 500);
        }
    }

    public function destroy($id)
    {
        $chargeOrder = $this->rechargeRecordManager->getRechargeRecordDetail($id, null);
        if ($chargeOrder->pay_state != ChargeOrder::STATUS_DRAFT) {
            throw new LogicException(Helper::trans('charge-orders.order-cannot-destroy'));
        }
        if ($chargeOrder->creator_id != Auth::id()) {
            throw new LogicException(Helper::trans('charge-orders.only-order-creator-can-destroy'));
        }
        if ($chargeOrder) {
            $chargeOrder->delete();
        }
        return $this->response();
    }
}
