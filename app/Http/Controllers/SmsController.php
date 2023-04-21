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
use App\Exceptions\LogicException;
use App\Http\Controllers\Traits\ResponseJSON;
use App\Helper;
use App\SmsCode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class SmsController
{
    use ResponseJSON;

    public function __construct()
    {
        $accessKeyId = config('sms.accesskey_id');
        $accessSecret = config('sms.access_key_secret');
        AlibabaCloud::accessKeyClient($accessKeyId, $accessSecret)
            ->regionId('cn-hangzhou')
            ->asDefaultClient();
    }

    public function sendSms(Request $request)
    {
        $phone = $request->input('phone');
        $countryCode = $request->input('countryCode');
        $type = $request->input('type', 'register_code');

        try {
            if (empty($phone) || empty($countryCode)) {
                throw new \Exception('param error');
            }
            $templatesConf = config('sms.templates');
            switch ($type) {
                case "register_code":
                case "info_change_code":
                case "pwd_change_code":
                    $templateType = $type;
                    break;
                default:
                    throw new \Exception('No such type defined:' . $type);
            }

            // 频率限制
            $key = $countryCode . $phone;

            // 是否过了60s
            if (Cache::get($key)) {
                throw new LogicException('请求过于频繁请稍后再试');
            }

            // 当天次数是否已用完
            $todayCount = SmsCode::query()
                ->where('phone', $phone)
                ->where('mobile_country_code', $countryCode)
                ->whereBetween('created_at', [\now()->startOfDay(), \now()])
                ->count();
            if ($todayCount >= 15) {
                throw new LogicException('您当天发送短信的次数已用完！');
            }

            $code = rand(100000, 999999);

            $templateParam = ['code' => $code, 'product' => '至美通'];
            $templateCode = $templatesConf[$templateType]['template_code'];

            // 国家号非中国则发送国际短信
            $fullPhone = $phone;
            if ($countryCode != 86) {
                $fullPhone = $countryCode . $phone;
                $templateParam = ['code' => $code, 'product' => 'Zipto'];
                $templateCode = $templatesConf[$templateType]['international_template_code'];
            }

            $result = AlibabaCloud::rpc()
                ->product('Dysmsapi')
                ->version('2017-05-25')
                ->action('SendSms')
                ->method('POST')
                ->host('dysmsapi.aliyuncs.com')
                ->options([
                    'query' => [
                        'RegionId' => "cn-hangzhou",
                        'PhoneNumbers' => $fullPhone,
                        'SignName' => config('sms.sign_name'),
                        'TemplateCode' => $templateCode,
                        'TemplateParam' => json_encode($templateParam),
                    ],
                ])
                ->request();
            \Log::info(json_encode($result));

            SmsCode::where('phone', $phone)
                ->where('mobile_country_code', $countryCode)
                ->update(['status' => 1]);
            SmsCode::create([
                'code' => $code,
                'mobile_country_code' => $countryCode,
                'phone' => $phone,
                'status' => 0,
                'expire_time' => time() + 900,
            ]);

            // 60s 开始计时
            Cache::put($key, ['phone' => $phone], now()->addSeconds(60));

            return $this->response(['status' => 1]);
        } catch (ClientException $e) {
            Helper::WriteLog('send_sms', $e->getErrorMessage());
            return $this->response(['status' => 0], $e->getErrorMessage());
        } catch (ServerException $e) {
            Helper::WriteLog('send_sms', $e->getErrorMessage());
            return $this->response(['status' => 0], $e->getErrorMessage());
        }
    }

    /*public function checkCode($mobileCountryCode, $phone, $code)
    {
        //验证码短信验证码
        $checkResult = SmsCode::checkCode($mobileCountryCode, $phone, $code);
        if (true === $checkResult) {
            return $this->response(['status' => 1]);
        }
        return $this->response(['status' => 0], $checkResult['errMsg']);
    }*/
}
