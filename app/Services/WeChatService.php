<?php

/**
 * Created by PhpStorm.
 * User: lihao
 * Date: 2018/5/18
 * Time: 下午4:05
 */

namespace App\Services;

use App\Helper;
use Carbon\Carbon;

/**
 * note: 如果这里要清除，则相关的调用逻辑也可以清理掉
 */
class WeChatService
{
    public function getAccessToken()
    {
        Helper::deprecatedLog('wechat-service');
        $appId  = config('weixin.app_id');
        $secret = config('weixin.appsecret');

        $url = 'https://api.weixin.qq.com/cgi-bin/token?grant_type=client_credential&appid=' .
               $appId .
               '&secret=' .
               $secret;
        $res = file_get_contents($url);
        $res = json_decode($res);
        return empty($res->access_token) ? '' : $res->access_token;
    }


    public function sendTpl($templateId, $params, $openId)
    {
        Helper::deprecatedLog('wechat-service');
        $token  = $this->getAccessToken();
        $url    = 'https://api.weixin.qq.com/cgi-bin/message/template/send?access_token=' . $token;
        $params = ["touser" => $openId,
                   "template_id" => $templateId,
                   "data" => $params];

        Helper::curl($url, json_encode($params), 1);
    }
}
