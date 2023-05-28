<?php

namespace App\Services;

use Exception;
use Helper;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;

class ZFilesService
{
    protected $client;
    protected $clientjs;

    const GENERATE_PDF_DOWNLOAD_ERR = 'DownloadError';
    const GENERATE_PDF_UPLOAD_ERR = 'UplodError';
    const GENERATE_PDF_FILE_ERR = 'FileError';
    const GENERATE_PDF_GENERATE_ERR = 'GenerateError'; // 某文件无法生成pdf
    const GENERATE_PDF_SUCCESS = 'GenerateSuccess';

    public function __construct()
    {
        $timeout = env('CURL_HTTP_REQUEST_TIMEOUT', 60);
        $this->client = new Client([
            'base_uri' => config('services.zfiles.server_uri'),
            'timeout' => $timeout
        ]);
        $this->clientjs = new Client([
            'base_uri' => config('services.zfiles.server_uri_js'),
            'timeout' => $timeout
        ]);
    }

    public function batchPrintLabels($imageUrls)
    {
        try {
            Helper::WriteLog('zfile-service', "Request[JS]: " . json_encode($imageUrls));

            $response = $this->clientjs->request('POST', '/v1/image/batch-outbound-order-pdf', [
                'json' => [
                    'image-urls' => $imageUrls
                ],
            ]);
            $body = (string) $response->getBody();

            Helper::WriteLog('zfile-service', "Response[JS]: " . $body);
            return $body;
        } catch (ClientException $exception) {
            $message = $exception->getMessage();
            $requestBody = json_encode($exception->getRequest());
            $responseBody = $exception->getResponse()->getBody();
            Helper::WriteLog('zfile-service', "Error[JS]: {$message}, Request: {$requestBody}, Response: {$responseBody}");
            return null;
        }
    }

    /*
    * watermarkPDF 标记PDF
    * @param watermark 水印图片
    * @param pdfUrl 源PDF文件URL地址
    * @param output 已加水印输出PDF文件名 留空则zfile自动生成
    */
    public function watermarkPDF($watermark, $pdfUrl, $output = "", $link = true)
    {
        try {
            Helper::WriteLog('zfile-service', "Request[watermarkPDF]: " . json_encode([$watermark, $pdfUrl, $output]));

            $response = $this->client->request('POST', '/watermark-pdf', [
                'multipart' => [
                    [
                        'name' => 'watermark',
                        'contents' => fopen($watermark, "r"),
                    ],
                    [
                        'name' => 'pdf_url',
                        'contents' => $pdfUrl,
                    ],
                    [
                        'name' => 'oss_key',
                        'contents' => $output,
                    ],
                ]
            ]);

            $body = (string) $response->getBody();
            // {"data":{"hash":"FsECUX4ZnG_aGSZhL_HdBs_bQHJg","persistentId":"","key":"output-1"},"status":true}
            Helper::WriteLog('zfile-service', "Response[watermarkPDF]: " . $body);

            $jo = json_decode($body, true);

            if (empty($jo['data']['key'])) {
                return null;
            }

            if ($link) {
                return $jo['data']['key'];
            }

            return $jo;
        } catch (ClientException $exception) {
            $message = $exception->getMessage();
            $requestBody = json_encode($exception->getRequest());
            $responseBody = $exception->getResponse()->getBody();
            Helper::WriteLog('zfile-service', "Error: {$message}, Request: {$requestBody}, Response: {$responseBody}");
            return null;
        }
    }

    /*
    * generatePDF 生成PDF
    * @param itemUrls 用来生成PDF的图片或PDF文件
    * @param output 已加水印输出PDF文件名 留空则zfile自动生成
    */
    public function generatePDF($itemUrls, $output = "", $link = true)
    {
        try {
            Helper::WriteLog('zfile-service', "Request[generatePDF]: " . json_encode([$itemUrls, $output]));

            $response = $this->client->request('POST', '/generate-pdf', [
                'form_params' => [
                    'item_urls' => implode('|.|', $itemUrls),
                    'oss_key' => $output,
                ]
            ]);

            $body = (string) $response->getBody();
            Helper::WriteLog('zfile-service', "Response[generatePDF]: " . $body);

            $jo = json_decode($body, true);


            // 如果失败了，随机返回响应
            if ($jo['data']['return_type'] !== self::GENERATE_PDF_SUCCESS) {
                return $jo;
            }

            if ($link) {
                $url = config('filesystems.disks.oss.domains') . '/' . $jo['data']['key'];
                Helper::WriteLog('zfile-service', "Response[generatePDF]: " . $url);
                $jo['data']['path'] = $url;
            }
            return $jo;
        } catch (ClientException $exception) {
            $message = $exception->getMessage();
            $requestBody = json_encode($exception->getRequest());
            $responseBody = $exception->getResponse()->getBody();

            if (str_contains($responseBody, 'file exists') && $link) {
                $url = config('filesystems.disks.oss.domains') . '/' . $output;
                Helper::WriteLog('zfile-service', "Response[generatePDF][Exists]: " . $url);
                return $url;
            }

            Helper::WriteLog('zfile-service', "Error: {$message}, Request: {$requestBody}, Response: {$responseBody}");
            return null;
        }
    }
}
