<?php

namespace App\Http\Controllers\Admin;

use App\Helper;
use App\AdminUser;
use App\User;
use Illuminate\Http\Request;
use Auth;

class UsersController extends BaseController
{
    public function index(Request $request)
    {
        $username = $request->input('username');
        $userId = $request->input('userId');
        $phone = $request->input('phone');
        $state = $request->input('state');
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

        $users = $usersQuery->paginate(50);
        // return view('admin.users.index', compact('users', 'username', 'userId', 'phone', 'state'));
        return response()->json($users);
    }

    public function loginAsUser($id)
    {
        \Auth::guard('user_employee')->logout();
        $user = User::find($id);
        Auth::guard('web')->login($user);
        return redirect('/home');
    }

    public function showChangeState($id)
    {
        $user = User::find($id);
        $html = view('admin.users.show-change-state', compact('user'))->render();
        return response()->json($html);
    }

    public function changeState(Request $request, $id)
    {
        $user = User::find($id);
        $stateComment = $request->input('state_comment');
        $state = $request->input('state');

        if (in_array($state, $user->changeableUserStates())) {
            $user->state = $state;
            $user->state_comment = $stateComment;
            $user->save();

            $request->session()->flash('message', '修改成功');
        }

        return back();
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

        return view('admin.users.discounts', compact('user', 'discount', 'weightZone'));
    }

    public function reviewDiscounts($id)
    {
        $user = User::find($id);
        $discount = $user->in_review_discounts;
        $weightZone = Helper::readCsv(config_path('shipping/zipto_weight.csv'));

        return view('admin.users.review-discounts', compact('user', 'discount', 'weightZone'));
    }

    public function submitReviewDiscounts(Request $request, $id)
    {
        $user = User::find($id);
        $user->reviewDiscount(Auth::guard('admin')->user()->id);
        $request->session()->flash('message', '审核通过');
        return back();
    }

    public function saveDiscounts($id, Request $request)
    {
        $user = User::find($id);
        $discounts = $request->input('discounts');

        $user->updateDiscount($discounts, Auth::guard('admin')->user()->id);
        $request->session()->flash('message', '修改成功');
        return back();
    }

    public function edit(User $user)
    {
        return view('admin.users.edit', compact('user'));
    }

    public function update(User $user, Request $request)
    {
        $this->validate($request, [
            'credit' => 'numeric'
        ]);

        $credit = $request->input('credit');
        $state = $request->input('state');

        if (AdminUser::isSpecialAdmin()) {
            $user->credit = $credit;
        }

        $canUseBulkService = $request->input('can_use_bulk_service', false);
        $user->can_use_bulk_service = $canUseBulkService ?? false;
        $user->can_use_direct_order = $request->input('can_use_direct_order', false) ?? false;
        $user->can_use_return_plan = $request->input('can_use_return_plan', false) ?? false;
        $user->can_use_check_repair = $request->input('can_use_check_repair', false) ?? false;
        $user->can_claim = $request->input('can_claim', false) ?? false;
        $user->shipping_insurance = $request->input('shipping_insurance', false) ?? false;
        $user->support_tickets = $request->input('support_tickets', false) ?? false;
        if ($state) {
            $user->state = $state;
        }
        $user->save();

        $request->session()->flash('message', '修改成功');
        return back();
    }
}
