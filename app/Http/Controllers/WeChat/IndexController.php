<?php

/**
 * Created by PhpStorm.
 * User: lihao
 * Date: 2018/5/14
 * Time: 上午11:52.
 */

namespace App\Http\Controllers\WeChat;

use Auth;
use App\Helper;
use App\Http\Controllers\Controller;
use App\Services\WeChatService;
use App\WxUser;
use App\User;
use Carbon\Carbon;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use EasyWeChat;
use Vinkla\Hashids\Facades\Hashids;

class IndexController extends Controller
{
    private $wechatService;

    public function __construct()
    {
        $this->wechatService = new WeChatService();
    }

    public function serve()
    {
        $app = EasyWeChat::officialAccount();

        $app->server->push(function ($message) use ($app) {
            \Log::info($message);

            if ($message['MsgType'] == 'event' && $message['EventKey']) {
                parse_str($message['EventKey'], $params);
                if (
                    (isset($params['event']) && $params['event'] == 'bind_account')
                    || (isset($params['qrscene_event']) && $params['qrscene_event'] == 'bind_account')
                ) {
                    $user_id = Hashids::decode($params['user_id'])[0] ?? null;
                    $openid = $message['FromUserName'];

                    $wxUser = WxUser::where('openid', $openid)->first();

                    if ($wxUser) {
                        return '已经绑定过了';
                    } else {
                        $offical_user_data = $app->user->get($openid);
                        \Log::info($offical_user_data);
                        $wxuser = WxUser::firstOrCreate([
                            'openid' => $openid,
                            'user_id' => $user_id,
                        ], [
                            'avatar' => $offical_user_data['headimgurl'] ?? '',
                            'nickname' => $offical_user_data['nickname'] ?? '',
                        ]);

                        \Log::info($wxuser);

                        $rs = $app->template_message->send([
                            'touser' => $openid,
                            'template_id' => '-htQHkAppW5vgLJXRwbpDuO43dlUswq1z5lRr920Cz0',
                            'url' => 'https://www.zipto.cn/',
                            'data' => [
                                'first' => ['value' => '你已成功绑定。'],
                                'keyword1' => ['value' => $wxuser->user->email],
                                'keyword2' => ['value' => now()->toDateTimeString()],
                                'keyword3' => ['value' => '如需解绑，请到访问桌面版进行操作'],
                            ],
                        ]);
                    }
                }
            }
        });

        return $app->server->serve();
    }

    //主入口
    public function index(Request $request)
    {
        if ($request->isMethod('get')) {
            $nonce = $_GET['nonce'];
            $token = config('weixin.token');
            $timestamp = $_GET['timestamp'];
            $echostr = $_GET['echostr'];
            $signature = $_GET['signature'];
            $array = [
                $nonce,
                $timestamp,
                $token,
            ];
            sort($array);
            $str = sha1(implode($array));
            if ($str == $signature && $echostr) {
                echo $echostr;
                exit;
            }
        } else {
            self::responseMsg();
        }
    }

    public function autoLogin()
    {
        $app = EasyWeChat::officialAccount();
        $auth_url = url('/weixin/redirect');
        $url = $app->oauth->scopes(['snsapi_userinfo'])->redirect($auth_url);

        return redirect()->to($url);
    }

    public function redirect()
    {
        $app = EasyWeChat::officialAccount();
        $code = request()->input('code', '');
        if (!$code) {
            return $this->response([], 'code 不能为空', 400);
        }

        $wechatUser = $app->oauth->userFromCode($code);
        if (!$wechatUser) {
            return $this->response([], '获取微信认证信息失败', 400);
        }

        /** @psalm-suppress NoInterfaceProperties */
        $wxUser = WxUser::where('openid', $wechatUser->id)->first();

        if ($wxUser) {
            $token = auth()->login($wxUser->user);
            $url = config('app.frontend_url') . '/api/client/wechat-auth?' . http_build_query([
                'user_id' => $wxUser->user_id,
                'token' => $token,
            ]);
        } else {
            $url = config('app.frontend_url');
        }

        return redirect($url);
    }

    public function menu()
    {
        $accessToken = $this->wechatService->getAccessToken();
        $url = 'https://api.weixin.qq.com/cgi-bin/menu/create?access_token=' . $accessToken;
        $buttons = ' {
                 "button":[
                 {
                      "type":"view",
                      "name":"授权",
                      "url":"https://staging.zipto.cn/weixin/authorize"
                  }]
             }';
        $res = Helper::curl($url, $buttons, 1);
        print_r($res);
    }

    public function wxAuthorize()
    {
        //获取用户openid
        $appId = config('weixin.app_id');
        $REDIRECT_URI = url('/weixin/bind');
        $url = 'https://open.weixin.qq.com/connect/oauth2/authorize?appid=' .
            $appId .
            '&redirect_uri=' .
            $REDIRECT_URI .
            '&response_type=code&scope=snsapi_userinfo&state=STATE#wechat_redirect';

        return redirect()->to($url);
    }

    public function bind(Request $request)
    {
        $code = $request->get('code', '');
        $appId = config('weixin.app_id');
        $secret = config('weixin.appsecret');

        $url = 'https://api.weixin.qq.com/sns/oauth2/access_token?appid=' .
            $appId .
            '&secret=' .
            $secret .
            '&code=' .
            $code .
            '&grant_type=authorization_code';
        $res = file_get_contents($url);
        $res = json_decode($res);
        $openid = $res->openid;

        $url = 'https://api.weixin.qq.com/sns/userinfo?access_token=' . $res->access_token . '&openid=' . $openid . '&lang=zh_CN';
        $userInfo = file_get_contents($url);
        $userInfo = json_decode($userInfo);
        $wxUser = WxUser::where('openid', $openid)->first();
        if ($wxUser) {
            $wxUser->nickname = $userInfo->nickname;
            $wxUser->avatar = $userInfo->headimgurl;
            $wxUser->save();
            Auth::loginUsingId($wxUser->user_id);

            return redirect()->route('weixin.search.index');
        } else {
            return redirect()->route('weixin.bindform', ['openid' => $openid, 'nickname' => $userInfo->nickname, 'avatar' => $userInfo->headimgurl]);
        }
    }

    public function bindform(Request $request)
    {
        $openid = $request->get('openid');
        $avatar = $request->get('avatar');
        $nickname = $request->get('nickname');

        return view('wechat.bind', compact('openid', 'nickname', 'avatar'));
    }

    public function check(Request $request)
    {
        $res = Auth::guard()->attempt($this->credentials($request), $request->has('remember'));

        if ($res) {
            WxUser::firstOrCreate([
                'openid' => $request->get('openid'),
                'user_id' => Auth::user()->id,
                'avatar' => $request->get('avatar'),
                'nickname' => $request->get('nickname'),
            ]);

            return redirect()->route('weixin.search.index');
        } else {
            $errors = ['username' => trans('auth.failed')];

            if ($request->expectsJson()) {
                return response()->json($errors, 422);
            }

            return redirect()->back()->withInput($request->only('username', 'password'))->withErrors($errors);
        }
    }

    protected function credentials(Request $request)
    {
        return $request->only('username', 'password');
    }

    public function sendTpl()
    {
        $tokenArr = $this->getAccessToken();
        $url = 'https://api.weixin.qq.com/cgi-bin/message/template/send?access_token=' . $tokenArr->access_token;
        $templateId = config('weixin.template_id');
        $params = [
            'touser' => 'oRXWrswwIeJVIcvvIISOzO7kuS1E',
            'template_id' => $templateId,
            'data' => [
                'first' => [
                    'value' => '系统信息通知',
                    'color' => '#173177',
                ],
                'keyword1' => [
                    'value' => '测试信息',
                    'color' => '#173177',
                ],
                'keyword2' => [
                    'value' => Carbon::today(),
                    'color' => '#173177',
                ],
                'remark' => [
                    'value' => '测试备注信息',
                    'color' => '#173177',
                ],
            ],
        ];

        Helper::curl($url, json_encode($params), 1);
    }

    public function accounts(Request $request)
    {
        $userId = Auth::user()->id;
        $accounts = WxUser::where('user_id', $userId)->get();

        return $this->response($accounts);
    }

    public function deleteAccounts($id)
    {
        $user = WxUser::find($id);
        if ($user) {
            $user->delete();
        }

        return $this->response();
    }

    public function bindQrCode()
    {
        $userId = Auth::user()->id;

        $app = EasyWeChat::officialAccount();

        $params = [
            'event' => 'bind_account',
            'user_id' => Hashids::encode($userId),
        ];

        //二维码 24 小时有效期
        $result = $app->qrcode->temporary(http_build_query($params), 24 * 3600);

        $url = $app->qrcode->url($result['ticket']);

        return $this->response([
            'qr_code_url' => $url,
        ]);
    }
}
