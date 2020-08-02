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
        return $this->response($user);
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

        $certificateImage = $request->input('certificate_image');

        if ($certificateImage && !starts_with($certificateImage, '/images/')) {
            return $this->response([], 'Certificate image url must starts with /images/', 422);
        }

        $user->certificate_image = $certificateImage;
        $user->state = 'unreviewd';
        $user->save();

        return $this->response();
    }
}
