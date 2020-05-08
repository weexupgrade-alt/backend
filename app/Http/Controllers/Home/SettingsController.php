<?php

namespace App\Http\Controllers\Home;

use App\Helper;
use App\MwsAccount;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;

class SettingsController extends BaseController
{
    public function index()
    {
        return view('home.settings.index', ['user' => \Auth::user()]);
    }

    public function store(Request $request)
    {
        $balance_lower_than       = $request->input('balance_lower_than');
        $user                     = \Auth::user();
        $user->balance_lower_than = $balance_lower_than;
        $user->save();

        Helper::flashMessage('保存成功');
        return back();
    }


    public function mwsAccounts()
    {
        return view('home.settings.mws-accounts', ['accounts' => MwsAccount::where('user_id', \Auth::user()->id)
            ->orderBy('id', 'desc')
            ->get()]);
    }

    public function createMwsAccounts()
    {
        $account = new MwsAccount();
        return view('home.settings.mws-accounts-form', compact('account'));
    }

    public function editMwsAccounts($id)
    {
        $account = MwsAccount::find($id);
        if (!$account) {
            Helper::flashMessage('请选择正确的账号');
            return back();
        }
        return view('home.settings.mws-accounts-form', compact('account'));
    }


    public function changeMwsAccountStatus($id)
    {
        $account = MwsAccount::find($id);
        if (!$account) {
            Helper::flashMessage('请选择正确的账号');
            return back();
        }
        $status = $account->status == 1 ? 0 : 1;
        if ($status == 1) {
            MwsAccount::where('user_id', $account->user_id)->update(['status' => 0]);
        }

        $account->status = $status;
        $account->save();


        Helper::flashMessage('修改成功');
        return back();
    }


    public function storeMwsAccounts(Request $request)
    {
        $aws_access_key_id     = $request->input('aws_access_key_id');
        $aws_secret_access_key = $request->input('aws_secret_access_key');
        $merchant_id           = $request->input('merchant_id');
        $account_name          = $request->input('account_name');
        $user                  = \Auth::user();
        $model                 = new MwsAccount();
        //$status                = $model->hasStatus($user->id);
        $model->account_name     = $account_name;
        $model->aws_access_key_id     = $aws_access_key_id;
        $model->aws_secret_access_key = $aws_secret_access_key;
        $model->merchant_id           = $merchant_id;
        $model->user_id               = $user->id;
        $model->status                = 0;
        $model->save();


        Helper::flashMessage('保存成功');
        return redirect()->route('home.settings.mws—accounts');
    }

    public function updateMwsAccount(Request $request, $id)
    {
        $aws_access_key_id     = $request->input('aws_access_key_id');
        $aws_secret_access_key = $request->input('aws_secret_access_key');
        $merchant_id           = $request->input('merchant_id');
        $account_name          = $request->input('account_name');

        $model = MwsAccount::find($id);
        if (!$model) {
            Helper::flashMessage('请选择正确的账号');
            return back();
        }

        $model->account_name     = $account_name;
        $model->aws_access_key_id     = $aws_access_key_id;
        $model->aws_secret_access_key = $aws_secret_access_key;
        $model->merchant_id           = $merchant_id;
        $model->save();

        Helper::flashMessage('保存成功');
        return redirect()->route('home.settings.mws—accounts');
    }

    public function deleteMwsAccount($id)
    {
        $account = MwsAccount::find($id);

        if ($account) {
            $account->delete();
        }
        Helper::flashMessage('操作成功');
        return back();
    }

    public function selectMwsAccount(Request $request)
    {
        MwsAccount::where('user_id', \Auth::user()->id)->update(['status' => 0]);
        $account = MwsAccount::find($request->get('id', 0));

        if (!$account) {
            return response()->json(['message' => '请选择正确的亚马逊账号']);
        }

        $account->status = 1;
        $account->save();
        return response()->json(['message' => '切换成功']);
    }
}
