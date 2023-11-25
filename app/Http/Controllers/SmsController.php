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
use AlibabaCloud\SDK\Dysmsapi\V20180501\Dysmsapi;
use AlibabaCloud\SDK\Dysmsapi\V20180501\Models\SendMessageToGlobeRequest;
use AlibabaCloud\Tea\Utils\Utils\RuntimeOptions;
use App\Exceptions\LogicException;
use App\Http\Controllers\Traits\ResponseJSON;
use App\Helper;
use App\SmsCode;
use Darabonba\OpenApi\Models\Config;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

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
            if (Cache::get($key) && \config('app.env') != 'testing') {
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

            // 国家号非中国则发送国际短信
            if ($countryCode != 86) {
                $result = $this->sendToGlobal($templateType, $code, $countryCode . $phone);
            } else {
                $result = $this->sendToCn($templateType, $code, $phone);
            }

            Log::info(json_encode($result));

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
        } catch (Exception $e) {
            Helper::WriteLog('send_sms', $e->getMessage());
            return $this->response(['status' => 0], $e->getMessage());
        }
    }

    public function sendToCn(string $templateType, int $code, $phone)
    {
        $accessKeyId = config('sms.accesskey_id');
        $accessSecret = config('sms.access_key_secret');
        AlibabaCloud::accessKeyClient($accessKeyId, $accessSecret)
            ->regionId('cn-hangzhou')
            ->asDefaultClient();

        $templatesConf = config('sms.templates');
        $templateParam = ['code' => $code, 'product' => '至美通'];
        $templateCode = $templatesConf[$templateType]['template_code'];

        $result = AlibabaCloud::rpc()
            ->product('Dysmsapi')
            ->version('2017-05-25')
            ->action('SendSms')
            ->method('POST')
            ->host('dysmsapi.aliyuncs.com')
            ->options([
                'query' => [
                    'RegionId' => "cn-hangzhou",
                    'PhoneNumbers' => $phone,
                    'SignName' => config('sms.sign_name'),
                    'TemplateCode' => $templateCode,
                    'TemplateParam' => json_encode($templateParam),
                ],
            ]);

        if (\config('app.env') != 'testing') {
            $result = $result->request();
            if ('OK' != $result->all()['Code']) {
                throw new Exception($result->all()['Message']);
            }
        }

        return $result;
    }

    public function sendToGlobal(string $templateType, int $code, $phone)
    {
        $accessKeyId = config('sms.international_accesskey_id');
        $accessSecret = config('sms.international_access_key_secret');
        $singName = config('sms.international_sign_name');

        $message = '';
        switch ($templateType) {
            case 'register_code':
                $message = '【' . $singName . '】Verification code ' . $code . ', you are registering to become a ZIPTO user, thank you for your support!';
                break;
            case 'info_change_code':
                $message = '【' . $singName . '】Verification code ' . $code . ', you are trying to change the important information of ZIPTO, please keep your account information properly.';
                break;
            case 'pwd_change_code':
                $message = '【' . $singName . '】Verification code ' . $code . ', You are trying to modify the password ZIPTO, please keep your account information properly.';
                break;
        }

        $config = new Config([
            "accessKeyId" => $accessKeyId,
            "accessKeySecret" => $accessSecret
        ]);
        $config->endpoint = "dysmsapi.ap-southeast-1.aliyuncs.com";
        $client = new Dysmsapi($config);

        $sendMessageToGlobeRequest = new SendMessageToGlobeRequest([
            'to' => $phone,
            'message' => $message,
        ]);
        $runtime = new RuntimeOptions([]);

        $result = [];
        if (\config('app.env') != 'testing') {
            $result = $client->sendMessageToGlobeWithOptions($sendMessageToGlobeRequest, $runtime);
            if ('OK' != $result->body->responseCode) {
                throw new Exception($result->body->responseDescription);
            }
        }

        return $result;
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
