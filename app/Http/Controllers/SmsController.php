<?php
/**
 * Created by PhpStorm.
 * User: lihao
 * Date: 2019/1/20
 * Time: 9:53 AM
 */

namespace App\Http\Controllers;

use AlibabaCloud\Client\AlibabaCloud;
use AlibabaCloud\Client\Exception\ClientException;
use AlibabaCloud\Client\Exception\ServerException;
use App\Helper;
use App\SmsCode;
use Illuminate\Support\Facades\DB;

class SmsController
{
    public function __construct()
    {
        $accessKeyId = config('sms.accesskey_id');
        $accessSecret = config('sms.access_key_secret');
        AlibabaCloud::accessKeyClient($accessKeyId, $accessSecret)
            ->regionId('cn-hangzhou') // replace regionId as you need
            ->asGlobalClient();
    }

    protected function response($data = [], $msg = '操作成功', $code = 200)
    {
        if (method_exists($data, 'toArray')) {
            $data = $data->toArray();
        }

        return response()->json([
            'data' => empty($data) ? [] : $data,
            'message' => $msg,
            'code' => $code,
        ], $code, [], JSON_UNESCAPED_UNICODE);
    }

    public function sendSms($phone, $country)
    {
        try {
            $code = rand(100000, 999999);

            SmsCode::where('phone', $phone)->update(['status' => 1]);

            DB::table('sms_codes')->insert([
                'code' => $code,
                'phone' => $phone,
                'status' => 0,
                'expire_time' => time() + 300,
            ]);

            $templateParam = ['code' => $code, 'product' => '至美通'];
            $templateCode = config('sms.template_code');

            // 国家号非中国则发送国际短信
            if ($country != 86) {
                $phone = $country . $phone;
                $templateParam = ['code' => $code, 'product' => 'Zipto'];
                $templateCode = config('sms.international_template_code');
            }

            $result = AlibabaCloud::rpcRequest()
                ->product('Dysmsapi')
                ->version('2017-05-25')
                ->action('SendSms')
                ->method('POST')
                ->options([
                    'query' => [
                        'PhoneNumbers' => $phone,
                        'SignName' => config('sms.sign_name'),
                        'TemplateCode' => $templateCode,
                        'TemplateParam' => json_encode($templateParam),
                    ],
                ])
                ->request();

            return $this->response(['status' => 1]);
        } catch (ClientException $e) {
            Helper::custom_logs('send_sms', $e->getErrorMessage());
            return $this->response(['status' => 0], $e->getErrorMessage());
        } catch (ServerException $e) {
            Helper::custom_logs('send_sms', $e->getErrorMessage());
            return $this->response(['status' => 0], $e->getErrorMessage());
        }
    }

    public function checkCode($phone, $code)
    {
        //验证码短信验证码
        $res = SmsCode::where(['phone'=>$phone, 'code' => $code])->first();
        if (!$res) {
            return $this->response(['status' =>0], '验证码错误');
        }

        if ($res->status == 1) {
            return $this->response(['status' =>0], '验证码已使用，请获取新验证码');
        }

        //判断时间
        if (time() - $res->expire_time > 300) {
            return $this->response(['status' =>0], '验证码已失效，请获取新验证码');
        }

        $res->status = 1;
        $res->save();
        
        return $this->response(['status' =>1]);
    }
}
