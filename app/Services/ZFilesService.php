<?php

namespace App\Services;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;

class ZFilesService
{
    public function __construct()
    {
        $this->client = new Client([
            'base_uri' => config('services.zfiles.server_uri')
        ]);
    }

    /*
    * markPDF 标记PDF
    * @param mark 水印图片
    * @param input_url 源PDF文件URL地址
    * @param input 源PDF文件
    * @param output 已加水印输出PDF文件名
    */
    public function markPDF($mark, $output, $input = "", $inputURL = "", $link = true)
    {
        try {
            $response = $this->client->request('POST', '/mark-pdf', [
                'multipart' => [
                    [
                        'name' => 'mark',
                        'contents' => fopen($mark, "r"),
                    ],
                    [
                        'name' => 'output',
                        'contents' => $output,
                    ],
                    [
                        'name' => 'input',
                        'contents' => $input,
                    ],
                    [
                        'name' => 'input_url',
                        'contents' => $inputURL,
                    ]
                ]
            ]);

            $body = (string) $response->getBody();
            // {"data":{"hash":"FsECUX4ZnG_aGSZhL_HdBs_bQHJg","persistentId":"","key":"output-1"},"status":true}
            $jo = json_decode($body, true);

            if ($link) {
                return 'http://' . config('filesystems.disks.qiniu.domains.default') . '/' . $jo['data']['key'];
            }

            return $jo;
        } catch (ClientException $exception) {
            $message = $exception->getMessage();
            $requestBody = json_encode($exception->getRequest());
            $responseBody = $exception->getResponse()->getBody();
            \Log::info("Error: {$message}, Request: {$requestBody}, Response: {$responseBody}");
            return null;
        }
    }

    /*
    * imageToPDF 图片转PDF
    * @param input[] 待转PDF的图片数组
    * @param output 已加水印输出PDF文件名
    */
    public function imageToPDF($imageUrls)
    {
    }
}
