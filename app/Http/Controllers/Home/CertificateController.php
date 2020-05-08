<?php

namespace App\Http\Controllers\Home;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;

class CertificateController extends Controller
{
    public function index()
    {
        $user = Auth::user();
        return view('home.certificate.index', compact('user'));
    }

    public function update(Request $request)
    {
        $rules = [
            'user_type' =>  'required',
            'name' => 'required',
            'phone' => 'required',
            'certificate_no' => 'required',
        ];

        $user = Auth::user();

        if (is_null($user->certificate_image)) {
            $rules['certificate_image'] = 'required';
        }

        $this->validate($request, $rules);

        $user->phone = $request->input('phone');
        $user->certificate_no = $request->input('certificate_no');
        $user->name = $request->input('name');
        $user->user_type = $request->input('user_type');

        if ($request->hasFile('certificate_image')) {
            $user->certificate_image = $request->certificate_image->store('images', 'qiniu');
        }

        $user->state = 'unreviewd';
        $user->save();

        $request->session()->flash('message', '已成功上传认证信息');
        return back();
    }
}
