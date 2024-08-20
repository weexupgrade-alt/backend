<?php

namespace App\Http\Controllers\Temu;

use App\Helper;
use App\Http\Controllers\Controller;
use App\Models\TemuSkuMap;
use App\Services\SnowflakeService;
use App\Services\Temu\Tools\TemuTools;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class AuthorizationController extends Controller
{
    /**
     * @desc 至美通授权建联接口
     * frontend 访问该接口给用户授权
     * @param Request $request
     * @return array
     */
    public function tokenInfoPush(Request $request)
    {
        $this->saveOriginRequest($request);
        $userId = auth()->id();
        $ticket = $request->json('ticket');

        try {
            $this->validate($request, [
                'ticket' => 'required',
            ]);

            // 判断用户是否以及建联过
            $temuSkuMap = TemuSkuMap::where('user_id', $userId)->first();

            if ($temuSkuMap) {
                $response = [
                    'success' => true,
                    'message' => 'success'
                ];
                $this->saveOriginResponse($request, $response);
                return $response;
            }
            DB::beginTransaction();
            // 生成货主token
            $cwAccessToken = $this->generateCwAccessToken($userId);

            // 保存货主信息
            TemuSkuMap::create([
                'user_id' => $userId,
                'cw_custom_code' => $userId,
                'cw_access_token' => $cwAccessToken
            ]);

            $push = $this->pushUserToken($cwAccessToken, $userId, $ticket);

            if (!$push['success']) {
                throw new \Exception($push['message']);
            }

            DB::commit();
            $this->saveOriginResponse($request, $push);
            return $push;
        } catch (\Exception $e) {
            DB::rollBack();
            $response = [
                'success' => false,
                'message' => $e->getMessage()
            ];
            $this->saveOriginResponse($request, $response);
            return $response;
        }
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
        // 前端对接先不推送
        return ['success' => true, 'message' => 'success'];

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

        // 发送请求
        try {
            $response = Http::timeout(3)
                ->withHeaders(['Content-Type' => 'application/json'])
                ->post($host, $request)
                ->throw();

            // 如果请求失败 会抛出异常 不会执行下面的代码
            $this->saveSuccessLog($request, [
                'status' => $response->status(),
                'body' => $response->body()
            ], [
                'user_id' => $cwCustomCode
            ], 'warehouse_token_info_push', $host);
            return ['success' => true, 'message' => 'success'];
        } catch (\Illuminate\Http\Client\RequestException $e) {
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
        return TemuTools::makeToken($uerId);
    }

    /**
     * @desc 保存推送成功日志
     * @param array $request
     * @param array $response
     * @param array $append
     * @param string $pushType
     * @param string $host
     */
    private function saveSuccessLog(array $request, array $response, array $append, string $pushType, string $host): void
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
        ], 'error');
    }

    /**
     * 保存原始请求日志
     * @param Request $request
     * @return void
     */
    private function saveOriginRequest(Request $request): void
    {
        Helper::writeLog('temu-request-response', [
            'append' => [
                'request_id' => SnowflakeService::getInstance()->getRequestId(),
                'url' => $request->getUri(),
                'user_id' => auth()->id() ?? 0
            ],
            'request' => $request->all()
        ]);

    }

    /**
     * 保存原始响应日志
     * @param Request $request
     * @param array $response
     * @return void
     */
    private function saveOriginResponse(Request $request, array $response): void
    {
        Helper::writeLog('temu-request-response', [
            'append' => [
                'request_id' => SnowflakeService::getInstance()->getRequestId(),
                'url' => $request->getUri(),
                'user_id' => auth()->id() ?? 0
            ],
            'response' => $response
        ]);
    }
}
