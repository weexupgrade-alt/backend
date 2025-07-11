<?php

namespace App\Http\Controllers\Temu;

use App\Helper;
use App\Http\Controllers\Api\Temu\TemuController;
use App\Http\Controllers\Controller;
use App\Jobs\Temu\Http\TemuHttp;
use App\Jobs\Temu\Log\LogService;
use App\Models\TemuSkuMap;
use App\Services\Business\Notify\TemuNotify;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use App\Services\Global\SnowflakeService;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class AuthorizationController extends Controller
{
    use TemuHttp;
    use LogService;


    /**
     * @desc 至美通授权建联接口
     * frontend 访问该接口给用户授权
     *
     * @param  Request  $request
     *
     * @return array
     * @throws Throwable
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
                // 如果已经建联过，直接推送货主token
                $secondPush = $this->pushUserToken($temuSkuMap->cw_access_token, $userId, $ticket);
                if (!$secondPush['success']) {
                    throw new \Exception(TemuController::SECOND_SEND_TOKEN_TO_TEMU_ERROR['msg'] . $secondPush['message']);
                }
                $response = [
                    'success' => true,
                    'message' => 'once more push success'
                ];
                $this->saveOriginResponse($request, $response);
                return $response;
            }
            // 生成货主token
            $cwAccessToken = $this->generateCwAccessToken($userId);
            $push = $this->pushUserToken($cwAccessToken, $userId, $ticket);
            if (!$push['success']) {
                throw new \Exception(TemuController::SECOND_SEND_TOKEN_TO_TEMU_ERROR['msg'] . $push['message']);
            }

            DB::beginTransaction();
            // 推送成功以后再保存货主token
            TemuSkuMap::create([
                'user_id' => $userId,
                'cw_custom_code' => $userId,
                'cw_access_token' => $cwAccessToken
            ]);
            DB::commit();
            $this->saveOriginResponse($request, $push);
            return $push;
        } catch (Throwable $e) {
            DB::rollBack();
            $message = $e->getMessage();
            // 飞书通知
            TemuNotify::responseError(TemuController::SEND_TOKEN_TO_TEMU_ERROR['msg'] . $message, $e, Feishu::LEVEL_WARN);
            $response = [
                'success' => false,
                'message' => $message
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

        $uri = config('temu.common_uri.token-info-push');
        $data = [
            'cwProviderName' => config('temu.cw_provider_name'),
            'cwProviderCode' => config('temu.cw_provider_code'),
            'cwAccessToken' => $cwAccessToken,
            'cwCustomCode' => $cwCustomCode,
            'ticket' => $ticket
        ];
        $request = TemuTools::addRequestCommonParams($data, $uri);
        // 发送请求
        return $this->sendRequest($request, [
            'user_id' => $cwCustomCode,
            'cw_access_token' => $cwAccessToken,
            'ticket' => $ticket
        ], $uri);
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
