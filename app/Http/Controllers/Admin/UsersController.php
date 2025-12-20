<?php

namespace App\Http\Controllers\Admin;

use App\AdminUser;
use App\Helper;
use App\Http\Requests\Admin\UsersController\IndexRequest;
use App\Http\Requests\Admin\UsersController\ReviewDiscountsRequest;
use App\Http\Requests\Admin\UsersController\ShowChangeStateRequest;
use App\Http\Requests\Admin\UsersController\ShowDiscountsRequest;
use App\Rules\IntegerArray;
use App\Services\Global\QueryFilter\FeatureFilter\TimeRangeFilter;
use App\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * @deprecated
 * 目前用户表同步用户面板数据，且修改走转发 app/Http/Controllers/Admin/UserPanelController.php 控制器
 */
class UsersController extends BaseController
{
    public function index(IndexRequest $request)
    {
        $request->validate([
            'userIds' => ['nullable', new IntegerArray("userIds", 80000, 90000)],
        ]);
        $username = $request->input('username');
        $queryUserIds = $request->input('userIds');

        /** @var AdminUser $adminUser */
        $adminUser = Auth::guard('admin')->user();
        $warehouseId = $adminUser->default_warehouse;

        $phone = $request->input('phone');
        $state = $request->input('state');
        $currency = $request->input('currency');
        $queryName = $request->input('queryName');
        $usersQuery = User::query()
            ->orderBy('id', 'desc');

        $userModle = new User();
        if (!$userModle->hasFullDataAccess($warehouseId)) {
            $usersQuery =  $usersQuery->whereHas('handleWarehouses', function (Builder $query) use ($warehouseId) {
                $query->where('warehouse_id', $warehouseId);
            });
        }

        if ($username) {
            $usersQuery = $usersQuery->where('username', $username);
        }

        if ($phone) {
            $usersQuery = $usersQuery->where('phone', $phone);
        }

        if ($queryUserIds) {
            $usersQuery = $usersQuery->whereIn('id', explode(',', $queryUserIds));
        }

        if ($state) {
            $usersQuery = $usersQuery->where('state', $state);
        }

        [$indexFrom, $indexTo, $exportFrom, $exportTo, $shouldApply] = app(TimeRangeFilter::class)
            ->resolve($request, ['username', 'phone', 'userIds'], []);

        if ($shouldApply && $indexFrom && $indexTo) {
            $usersQuery->whereBetween('created_at', [$indexFrom, $indexTo]);
        }

        if ($queryName) {
            $usersQuery = $usersQuery->where('name', 'like', '%' . $queryName . '%');
        }

        /** @psalm-suppress InvalidArgument */
        $users = $usersQuery->paginate(request('perPage', 20));

        /** @psalm-suppress UndefinedInterfaceMethod */
        $userIds = $users->getCollection()->pluck('id')->all();
        $panel = app('user_panel');
        // 如果手动选择的有币种参数，那么则按照选择的来
        $panelUsers = $panel->getUsers($userIds, null, $currency);

        /** @psalm-suppress UndefinedInterfaceMethod */
        $collect = $users->getCollection()->transform(function ($value) use ($panelUsers) {
            $currentKey = array_search($value->id, array_column($panelUsers, 'id'));
            if ($currentKey !== false) {
                $current = $panelUsers[$currentKey];
                $value->status = $current['status'];
                $value->balance = $current['balance'];
                $value->credit = $current['credit'];
                $value->wallets = $current['wallets'];
                if ($current['status'] == 'disabled') {
                    $value->state = 'disabled';
                }
                if ($current['status'] == 'limited') {
                    $value->state = 'limited';
                }
            }
            return $value;
        });
        /** @psalm-suppress UndefinedInterfaceMethod */
        $users->setCollection($collect);

        return $this->response($users);
    }

    public function showChangeState($id, ShowChangeStateRequest $request)
    {
        \App\Helper::deprecatedLog('UsersController::showChangeState');
        $user = User::find($id);

        return $this->response($user);
    }

    public function changeState(Request $request, $id)
    {
        \App\Helper::deprecatedLog('UsersController::changeState');
        /** @var User $user */
        $user = User::find($id);
        $stateComment = $request->input('state_comment');
        $state = $request->input('state');

        if (in_array($state, $user->changeableUserStates())) {
            $user->state = $state;
            $user->state_comment = $stateComment;
            $user->save();
        }

        return $this->response();
    }

    public function showDiscounts($id, ShowDiscountsRequest $request)
    {
        \App\Helper::deprecatedLog('UsersController::showDiscounts');
        /** @var User $user */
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

    public function reviewDiscounts($id, ReviewDiscountsRequest $request)
    {
        \App\Helper::deprecatedLog('UsersController::reviewDiscounts');
        /** @var User $user */
        $user = User::find($id);
        $discount = $user->in_review_discounts;
        $weightZone = Helper::readCsv(config_path('shipping/zipto_weight.csv'));

        return $this->response(compact('user', 'discount', 'weightZone'));
    }

    public function submitReviewDiscounts(Request $request, $id)
    {
        \App\Helper::deprecatedLog('UsersController::submitReviewDiscounts');
        /** @var AdminUser $adminUser */
        $adminUser = Auth::guard('admin')->user();
        $user = User::find($id);
        $user->reviewDiscount($adminUser->id);

        return $this->response();
    }

    public function saveDiscounts($id, Request $request)
    {
        \App\Helper::deprecatedLog('UsersController::saveDiscounts');
        $user = User::find($id);

        /** @var AdminUser $adminUser */
        $adminUser = Auth::guard('admin')->user();
        $user->updateDiscount($adminUser->id);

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
        // 校验erp_names是否在预期之内
        $this->validate($request, [
            'erp_names' => ['nullable', 'array'],
            'erp_names.*' => ['nullable', 'string', Rule::in(User::v3SupportERP())],
        ], [
            'erp_names.*.in' => trans('admin.users.erp_name_not_supported', ['erpName' => ':input']),
        ]);

        $user->erp_names = $request->input('erp_names'); // 可以是 null，也可以是 array
        if ($state) {
            $user->state = $state;
        }
        $user->save();

        return $this->response();
    }

    /**
     * v3 - ERP 列表
     *
     * @return JsonResponse
     */
    public function erpList(): JsonResponse
    {
        return $this->response(User::v3SupportERP());
    }
}
