<?php

namespace App\Jobs\Temu\Http;

use Illuminate\Support\Facades\Http;

trait TemuHttp
{

    /**
     * @desc 发起推送请求
     * @param string $url
     * @param string $uri
     * @param array $request
     * @param array $logAppend
     * @param string $pushType
     * @return void
     */
    public function sendRequest(string $url, string $uri, array $request, array $logAppend, string $pushType): void
    {
        try {
            $host = $url . '/' . $uri;
            $response = Http::timeout(3)
                ->retry(3, 100)
                ->withHeaders(['Content-Type' => 'application/json'])
                ->post($host, $request);

            // 如果请求失败 会抛出异常 不会执行下面的代码
            $logResponse = [
                'status' => $response->status(),
                'body' => $response->body()
            ];
            // 记录下成功推送日志
            $this->saveSuccessLog($request, $logResponse, $logAppend, $pushType, $host);
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            // 响应超时或者链接失败
            // TODO: 飞书通知链接失败人工处理

        } catch (\Illuminate\Http\Client\HttpClientException $e) {
            // 4xx 或 5xx 响应码 重试也失败
            // TODO: 飞书通知链接失败人工处理
            $logResponse = [
                'status' => $e->response->status(),
                'body' => $e->response->body()
            ];
            $this->saveFailLog($request, $logResponse, $logAppend, $pushType, $host);
        } catch (\Exception $e) {
            // 其他错误 curl error
            // TODO: 飞书通知链接失败人工处理
        }
    }

}
