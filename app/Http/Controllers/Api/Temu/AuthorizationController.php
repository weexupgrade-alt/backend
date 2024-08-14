<?php

namespace App\Http\Controllers\Api\Temu;

use App\Helper;
use App\Models\TemuSkuMap;
use App\Services\Temu\Tools\TemuTools;
use Firebase\JWT\JWT;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class AuthorizationController extends TemuController
{
    /**
     * @desc 至美通授权建联接口
     * @param Request $request
     * @return array
     */
    public function tokenInfoPush(Request $request)
    {
        $uerId = $request->json('user_id');
        $ticket = $request->json('ticket');

        try {
            $this->validate($request, [
                'user_id' => 'required|integer|exists:users,id',
                'ticket' => 'required',
            ]);

            // 判断用户是否以及建联过
            $temuSkuMap = TemuSkuMap::where('user_id', $uerId)->first();

            if ($temuSkuMap) {
                return [
                    'success' => true,
                    'message' => 'success'
                ];
            }
            DB::beginTransaction();
            // 生成货主token
            $cwAccessToken = $this->generateCwAccessToken($uerId);

            // 保存货主信息
            TemuSkuMap::create([
                'user_id' => $uerId,
                'cw_custom_code' => $uerId,
                'cw_access_token' => $cwAccessToken
            ]);

            $push = $this->pushUserToken($cwAccessToken, $uerId, $ticket);

            if (!$push['success']) {
                throw new \Exception($push['message']);
            }

            DB::commit();
            return $push;
        } catch (\Exception $e) {
            DB::rollBack();
            return [
                'success' => false,
                'message' => $e->getMessage()           // TODO: 优化错误信息??
            ];
        }
    }


    /**
     * @desc 1.2 授权信息检测接口
     * bg.certified.warehouse.token.verify
     * @return array
     */
    public function tokenVerify()
    {
        // 到这一步经过中间件 验证签名 验证token 通过
        return [
          'success' => true,
            'serverTime' => time(),
            'errorCode' => 0,
            'errorMsg' => '',
            'result' => [
                'valid' => true
            ]
        ];
    }

    /**
     * @desc 1.1 授权信息推送接口
     * bg.certified.warehouse.token.info.push
     * @param string $cwAccessToken
     * @param string $cwCustomCode
     * @param string $ticket
     * @return array
     */
    private function pushUserToken(string $cwAccessToken, string $cwCustomCode, string $ticket): array
    {
        // TODO: 测试代码
        //        return [
        //            'success' => true,
        //            'message' => 'success'
        //        ];

        $url = config('temu.test.us.url');
        $uri = config('temu.common_uri.token-info-push');
        $host = $url . '/' . $uri;

        $data = [
            'cwProviderName' => config('temu.cw_provider_name'),
            'cwProviderCode' => config('temu.cw_provider_code'),
            'cwAccessToken' => $cwAccessToken,
            'cwCustomCode' => $cwCustomCode,
            'ticket' => $ticket
        ];

        $request = TemuTools::addRequestCommonParams($data, $uri);

        try {
            $response = Http::timeout(3)
                ->withHeaders(['Content-Type' => 'application/json'])
                ->post($host, $request)->throw();

            // 如果请求失败 会抛出异常 不会执行下面的代码
            $this->saveSuccessLog($request, [
                'status' => $response->status(),
                'body' => $response->body()
            ], [
                'user_id' => $cwCustomCode
            ], 'warehouse_token_info_push', $host);
            return ['success' => true, 'message' => 'success'];
        } catch (\Illuminate\Http\Client\HttpClientException $e) {
            $this->saveFailLog($request, [
                'status' => $e->response->status(),
                'body' => $e->response->body()
            ], [
                'user_id' => $cwCustomCode
            ], 'warehouse_token_info_push', $host);
            return ['success' => false, 'message' => $e->getMessage()];
        } catch (\Exception $e) {
            $this->saveErrorLog($request, [
                'status' => $e->getCode(),
                'body' => $e->getMessage()
            ], [
                'user_id' => $cwCustomCode
            ], 'warehouse_token_info_push', $host);
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * 生成货主token
     * @param string $uerId
     * @return string
     */
    private function generateCwAccessToken(string $uerId): string
    {
        $key = config('temu.auth_key');

        $payload = [
            'iss' => request()->getHost(),
            'aud' => request()->getHost(),
            'iat' => time(),
            'nbf' => time(),
            'exp' => time() + 3600 * 24 * 365 * 100,
            'data' => [
                'user_id' => $uerId
            ]
        ];

        return JWT::encode($payload, $key, 'HS256');
    }

    /**
     * @desc 保存推送成功日志
     * @param array $request
     * @param array $response
     * @param array $append
     * @param string $pushType
     * @param string $host
     */
    private function saveSuccessLog(array $request, array $response, $append, string $pushType, string $host): void
    {
        // 记录下成功推送日志
        Helper::writeLog('zipto_token_info_push_success', [
            'push_type' => $pushType,
            'host' => $host,
            'append' => $append,
            'request' => $request,
            'response' => $response
        ]);
    }

    /**
     * @desc 保存推送失败日志
     * @param array $request
     * @param array $response
     * @param array $append
     * @param string $pushType
     * @param string $host
     */
    private function saveFailLog(array $request, array $response, array $append, string $pushType, string $host): void
    {
        Helper::writeLog('zipto_token_info_push_fail', [
            'push_type' => $pushType,
            'host' => $host,
            'append' => $append,
            'request' => $request,
            'response' => $response
        ], 'error');
    }

    /**
     * @desc 保存推送错误日志
     * @param array $request
     * @param array $response
     * @param array $append
     * @param string $pushType
     * @param string $host
     */
    private function saveErrorLog(array $request, array $response, array $append, string $pushType, string $host)
    {
        Helper::writeLog('zipto_token_info_push_error', [
            'push_type' => $pushType,
            'host' => $host,
            'append' => $append,
            'request' => $request,
            'response' => $response
        ], 'debug');
    }
}
