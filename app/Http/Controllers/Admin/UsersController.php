<?php

namespace App\Http\Controllers\Admin;

use App\Helper;
use App\AdminUser;
use App\Http\Requests\Admin\Users\ConfirmDiscountsTransferRequest;
use App\Http\Requests\Admin\Users\SaveDiscountsTransferRequest;
use App\Http\Requests\Admin\Users\SaveProductsTransferRequest;
use App\Http\Requests\Admin\Users\SaveVendorsTransferRequest;
use App\Http\Requests\Admin\Users\TakeDiscountsTransferRequest;
use App\Http\Requests\Admin\Users\TakeProductsTransferRequest;
use App\Http\Requests\Admin\Users\TakeVendorsTransferRequest;
use App\Services\UserPanel\UserPanelService;
use App\User;
use Carbon\Carbon;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Auth;
use App\Exceptions\LogicException;

class UsersController extends BaseController
{
    public function index(Request $request)
    {
        $this->validate($request, [
            'userId' => 'integer',
        ]);
        $username = $request->input('username');
        $userId = $request->input('userId');
        $phone = $request->input('phone');
        $state = $request->input('state');
        $queryDateRange = $request->input('queryDateRange');
        $usersQuery = User::orderBy('id', 'desc');

        if ($username) {
            $usersQuery = $usersQuery->where('username', 'like', '%' . $username . '%');
        }

        if ($phone) {
            $usersQuery = $usersQuery->where('phone', 'like', '%' . $phone . '%');
        }

        if ($userId) {
            $user_id = is_numeric($userId) ? $userId : 0;
            $usersQuery = $usersQuery->where('id', $user_id);
        }

        if ($state) {
            $usersQuery = $usersQuery->where('state', $state);
        }

        if ($queryDateRange) {
            [$startDate, $endDate] = explode(' - ', $queryDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();
            $usersQuery->whereBetween('created_at', [$from, $to]);
        }


        $users = $usersQuery->paginate(request('perPage', 20));

        $userIds = $users->getCollection()->pluck('id')->all();
        $panel = app('user_panel');
        $panelUsers = $panel->getUsers($userIds);

        $collect = $users->getCollection()->transform(function ($value) use ($panelUsers) {
            $currentKey = array_search($value->id, array_column($panelUsers, 'id'));
            if ($currentKey !== false) {
                $current = $panelUsers[$currentKey];
                $value->status = $current['status'];
                $value->balance = $current['balance'];
                $value->credit = $current['credit'];
                if ($current['status'] == 'disabled') {
                    $value->state = 'disabled';
                }
                if ($current['status'] == 'limited') {
                    $value->state = 'limited';
                    // 2023-01-02 余额非负时，显示状态为正常
                    if ($current['balance'] >= 0) {
                        $value->state = 'active';
                    }
                }
            }
            return $value;
        });
        $users->setCollection($collect);

        return $this->response($users);
    }

    public function showChangeState($id)
    {
        $user = User::find($id);

        return $this->response($user);
    }

    public function changeState(Request $request, $id)
    {
        $user = User::query()->find($id);
        $stateComment = $request->input('state_comment');
        $state = $request->input('state');

        if (in_array($state, $user->changeableUserStates())) {
            $user->state = $state;
            $user->state_comment = $stateComment;
            $user->save();
        }

        return $this->response();
    }

    /**
     * 拿取用户折扣-转发前端请求
     * @param TakeDiscountsTransferRequest $request
     * @param int $id 用户id
     * @return JsonResponse
     * @throws GuzzleException
     */
    public function takeDiscountsTransfer(TakeDiscountsTransferRequest $request, int $id) : JsonResponse
    {
        /** @var UserPanelService $userPanel */
        $userPanel = app('user_panel');
        $retData = $userPanel->getOneDiscountForTransfer($id, $request->validated());

        return $this->response($retData['data'], $retData['message'], $retData['code']);
    }

    /**
     * 保存用户折扣-转发前端请求
     * @param SaveDiscountsTransferRequest $request
     * @param int $id 用户id
     * @return JsonResponse
     * @throws GuzzleException
     */
    public function saveDiscountsTransfer(SaveDiscountsTransferRequest $request, int $id)
    {
        /** @var UserPanelService $userPanel */
        $userPanel = app('user_panel');
        $retDat = $userPanel->postDiscountSaveForTransfer($id, $request->validated());

        return $this->response($retDat['data'], $retDat['message'], $retDat['code']);
    }

    /**
     * 确认用户折扣-转发前端请求
     * @param ConfirmDiscountsTransferRequest $request
     * @return JsonResponse
     * @throws GuzzleException
     */
    public function confirmDiscountsTransfer(ConfirmDiscountsTransferRequest $request)
    {
        /** @var UserPanelService $userPanel */
        $userPanel = app('user_panel');
        $retData = $userPanel->postDiscountConfirmForTransfer($request->validated());

        return $this->response($retData['data'], $retData['message'], $retData['code']);
    }

    /**
     * 获取用户渠道配置数据-转发前端请求
     * @param TakeVendorsTransferRequest $request
     * @param int $id 用户id
     * @return JsonResponse
     * @throws GuzzleException
     */
    public function takeVendorsTransfer(TakeVendorsTransferRequest $request, int $id)
    {
        /** @var UserPanelService $userPanel */
        $userPanel = app('user_panel');
        $retData = $userPanel->getVendorsForTransfer($id, $request->validated());

        return $this->response($retData['data'], $retData['message'], $retData['code']);
    }

    /**
     * 保存用户渠道配置数据-转发前端请求
     * @param SaveVendorsTransferRequest $request
     * @param int $id
     * @return JsonResponse
     * @throws GuzzleException
     */
    public function saveVendorsTransfer(SaveVendorsTransferRequest $request, int $id)
    {
        /** @var UserPanelService $userPanel */
        $userPanel = app('user_panel');
        $retData = $userPanel->postVendorsSaveForTransfer($id, $request->validated());

        return $this->response($retData['data'], $retData['message'], $retData['code']);
    }

    /**
     * 获取用户产品配置数据-转发前端请求
     * @param TakeProductsTransferRequest $request
     * @param int $id
     * @return JsonResponse
     * @throws GuzzleException
     */
    public function takeProductsTransfer(TakeProductsTransferRequest $request, int $id)
    {
        /** @var UserPanelService $userPanel */
        $userPanel = app('user_panel');
        $retData = $userPanel->getProductsForTransfer($id, $request->validated());

        return $this->response($retData['data'], $retData['message'], $retData['code']);
    }

    /**
     * 保存用户产品配置数据-转发前端请求
     * @param SaveProductsTransferRequest $request
     * @param int $id
     * @return JsonResponse
     * @throws GuzzleException
     */
    public function saveProductsTransfer(SaveProductsTransferRequest $request, int $id)
    {
        /** @var UserPanelService $userPanel */
        $userPanel = app('user_panel');
        $retData = $userPanel->postProductsSaveForTransfer($id, $request->validated());

        return $this->response($retData['data'], $retData['message'], $retData['code']);
    }

    public function confirmDiscountTestsTransfer()
    {

    }

    public function showDiscounts($id)
    {
        $user = User::find($id);
        $discount = [];
        if ($user->discounts_review_state == 'in_review') {
            $discount = $user->in_review_discounts;
        } else {
            $discount = $user->discounts;
        }

        $weightZone = Helper::readCsv(config_path('shipping/zipto_weight.csv'));

        return $this->response(compact('user', 'discount', 'weightZone'));
    }

    public function reviewDiscounts($id)
    {
        $user = User::query()->find($id);
        $discount = $user->in_review_discounts;
        $weightZone = Helper::readCsv(config_path('shipping/zipto_weight.csv'));

        return $this->response(compact('user', 'discount', 'weightZone'));
    }

    public function submitReviewDiscounts(Request $request, $id)
    {
        $user = User::query()->find($id);
        $user->reviewDiscount(Auth::guard('admin')->user()->id);

        return $this->response();
    }

    public function saveDiscounts($id, Request $request)
    {
        $user = User::query()->find($id);
        $discounts = $request->input('discounts');

        $user->updateDiscount($discounts, Auth::guard('admin')->user()->id);

        return $this->response();
    }

    public function show(User $user)
    {
        return $this->response($user);
    }

    public function update(User $user, Request $request)
    {
        $this->validate($request, [
            'credit' => 'numeric'
        ]);

        $credit = $request->input('credit');
        $state = $request->input('state');

        if (AdminUser::isSpecialAdmin() && $credit) {
            $user->credit = $credit;
        }

        $canUseBulkService = $request->input('can_use_bulk_service', false);
        $user->can_use_bulk_service = $canUseBulkService ?? false;
        $user->can_use_direct_order = $request->input('can_use_direct_order', false) ?? false;
        $user->can_use_return_plan = $request->input('can_use_return_plan', false) ?? false;
        $user->can_use_check_repair = $request->input('can_use_check_repair', false) ?? false;
        $user->can_use_truck_service = $request->input('can_use_truck_service', false) ?? false;
        $user->can_claim = $request->input('can_claim', false) ?? false;
        $user->shipping_insurance = $request->input('shipping_insurance', false) ?? false;
        $user->support_tickets = $request->input('support_tickets', false) ?? false;
        if ($state) {
            $user->state = $state;
        }
        $user->save();

        return $this->response();
    }
}
