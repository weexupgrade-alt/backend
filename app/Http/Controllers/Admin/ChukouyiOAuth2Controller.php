<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Http\Request;
use App\Services\Logistics\Chukouyi\FedEx;

class ChukouyiOAuth2Controller extends BaseController
{
    protected $client;

    public function index()
    {
        $fedexAccessToken = FedEx::getAccessToken();
        return $this->response(compact('fedexAccessToken'));
    }

    public function fedexStart()
    {
        $params = [
            'client_id' => config('services.fedex.client_id'),
            'response_type' => 'code',
            'scope' => config('services.fedex.scope'),
            'redirect_uri' => url('/') . config('services.fedex.redirect_uri'),
        ];

        $authUrl = 'https://openapi.chukou1.cn/oauth2/authorization?' . http_build_query($params);

        return $this->response(['redirect' => $authUrl]);
    }

    public function fedexToken(Request $request)
    {
        $code = $request->input('code', '');

        FedEx::setToken('code', $code, 'authorization_code');

        return $this->response(['redirect' => '/admin/chukouyi-oauth2']);
    }
}
