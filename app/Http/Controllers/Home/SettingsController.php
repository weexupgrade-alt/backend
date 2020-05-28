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
        $balanceLowerThan = $request->input('balance_lower_than');
        $user = \Auth::user();
        $user->balance_lower_than = $balanceLowerThan;
        $user->save();

        return $this->response();
    }

    public function mwsAccounts()
    {
        return $this->response([
            'accounts' => MwsAccount::where('user_id', \Auth::user()->id)
                ->orderBy('id', 'desc')
                ->get()
        ]);
    }

    public function createMwsAccounts()
    {
        $account = new MwsAccount();
        return $this->response(compact('account'));
    }

    public function editMwsAccounts($id)
    {
        $account = MwsAccount::find($id);
        
        if (!$account) {
            return $this->response([], '请选择正确的账号', 404);
        }

        return $this->response(compact('account'));
    }


    public function changeMwsAccountStatus($id)
    {
        $account = MwsAccount::find($id);
        if (!$account) {
            return $this->response([], '请选择正确的账号', 404);
        }

        $status = $account->status == 1 ? 0 : 1;
        if ($status == 1) {
            MwsAccount::where('user_id', $account->user_id)->update(['status' => 0]);
        }
        $account->status = $status;
        $account->save();

        return $this->response();
    }


    public function storeMwsAccounts(Request $request)
    {
        $aws_access_key_id = $request->input('aws_access_key_id');
        $aws_secret_access_key = $request->input('aws_secret_access_key');
        $merchant_id = $request->input('merchant_id');
        $account_name = $request->input('account_name');

        $user = \Auth::user();
        $model = new MwsAccount();
        $model->account_name = $account_name;
        $model->aws_access_key_id = $aws_access_key_id;
        $model->aws_secret_access_key = $aws_secret_access_key;
        $model->merchant_id = $merchant_id;
        $model->user_id = $user->id;
        $model->status = 0;
        $model->save();

        return $this->response(['redirect' => url('home.settings.mws—accounts')]);
    }

    public function updateMwsAccount(Request $request, $id)
    {
        $aws_access_key_id = $request->input('aws_access_key_id');
        $aws_secret_access_key = $request->input('aws_secret_access_key');
        $merchant_id = $request->input('merchant_id');
        $account_name = $request->input('account_name');

        $model = MwsAccount::find($id);
        if (!$model) {
            return $this->response([], '请选择正确的账号', 404);
        }

        $model->account_name = $account_name;
        $model->aws_access_key_id = $aws_access_key_id;
        $model->aws_secret_access_key = $aws_secret_access_key;
        $model->merchant_id = $merchant_id;
        $model->save();

        return $this->response(['redirect' => url('home.settings.mws—accounts')]);
    }

    public function deleteMwsAccount($id)
    {
        $account = MwsAccount::find($id);

        if ($account) {
            $account->delete();
        }
        
        return $this->response();
    }

    public function selectMwsAccount(Request $request)
    {
        MwsAccount::where('user_id', \Auth::user()->id)->update(['status' => 0]);
        $account = MwsAccount::find($request->get('id', 0));

        if (!$account) {
            return $this->response([], '请选择正确的账号', 404);
        }

        $account->status = 1;
        $account->save();
        return $this->response();
    }
}
