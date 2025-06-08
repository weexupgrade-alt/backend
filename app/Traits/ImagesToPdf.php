<?php

namespace App\Traits;

use App\Helper;
use GuzzleHttp\Client;
use GuzzleHttp\Pool;
use GuzzleHttp\Psr7\Request;
use Illuminate\Support\Facades\Log;

trait ImagesToPdf
{
    protected function pathOfImageFile($imageUrl)
    {
        $sign = md5($imageUrl);
        $imageName = $sign . basename(parse_url($imageUrl)['path']);
        $filePath = storage_path('labels') . '/' . $imageName;
        return $filePath;
    }

    public function imagesToPdf($imageUrls)
    {
        $client = new Client([
            'verify' => false,
        ]);

        $originFileNames = '';

        foreach ($imageUrls as $index => $imageUrl) {
            $originFileNames .= $imageUrl;

            $pathOfImageFile = $this->pathOfImageFile($imageUrl) . '.jpeg';

            if (file_exists($pathOfImageFile)) {
                $imageUrls[$index] = [
                    'pathWithExtension' => $pathOfImageFile,
                    'imageUrl' => $imageUrl
                ];
            }
        }

        $pdfFileName = md5($originFileNames);

        $pdfFilePath = storage_path('labels') . '/' . $pdfFileName;

        if (file_exists($pdfFilePath . '.pdf')) {
            return $pdfFilePath . '.pdf';
        }

        $requests = function ($imageUrls) {
            foreach ($imageUrls as $requestParams) {
                yield new Request('GET', $requestParams['url']);
            }
        };

        $imagesUrlForDownload = [];
        foreach ($imageUrls as $index => $imageUrl) {
            if (is_string($imageUrl)) {
                $url = $imageUrl;

                // relative path
                if (substr($imageUrl, 0, 1) == '/') {
                    $url = str_replace('https', 'http', url($url));
                }

                $imagesUrlForDownload[] = [
                    'index' => $index,
                    'url' => $url
                ];
            }
        }

        $pool = new Pool($client, $requests($imagesUrlForDownload), [
            'fulfilled' => function ($response, $index) use ($imagesUrlForDownload, &$imageUrls) {
                $imageUrl = $imageUrls[$imagesUrlForDownload[$index]['index']];
                if (is_array($imageUrl)) {
                    return;
                }
                $filePath = $this->pathOfImageFile($imageUrl);
                file_put_contents($filePath, $response->getBody()->getContents());
                $fileExtension = image_type_to_extension(getimagesize($filePath)[2]);
                rename($filePath, $filePath . $fileExtension);

                //set image dpi to 300
                $shell_command = "convert -units PixelsPerInch \"{$filePath}{$fileExtension}\" -colorspace Gray -density 300  \"{$filePath}.jpeg\"";

                Log::info($index . 'exec command: ' . $shell_command);

                /** @psalm-suppress ForbiddenCode */
                shell_exec($shell_command);

                if ($fileExtension != '.jpeg' && file_exists($filePath . $fileExtension)) {
                    unlink($filePath . $fileExtension);
                }

                Log::info($index . 'convert finish');

                $imageUrls[$imagesUrlForDownload[$index]['index']] = [
                    'pathWithExtension' => $filePath . '.jpeg',
                    'imageUrl' => $imageUrl
                ];
            },
            'rejected' => function ($reason, $index) {
            }
        ]);

        $promise = $pool->promise();
        $promise->wait();

        \App\Helper::writeLog('debug', json_encode($imageUrls));
        $files = collect($imageUrls)->map(function ($res, $index) {
            return $res['pathWithExtension'];
        });

        $shell_params = '';

        foreach ($files as $file) {
            $shell_params .= "\"{$file}\" ";
        }
        return $this->execCommandPdf($shell_params, $pdfFilePath);
    }

    public function base64ToPdf($base64)
    {
        $extension = Helper::getBase64Extension($base64);
        $base64Md5 = md5($base64);
        /** @psalm-suppress UndefinedInterfaceMethod */
        $fileName = \Storage::disk('local')->path($base64Md5);
        $res = file_put_contents("$fileName.$extension", base64_decode($base64));
        if ($res !== false) {
            $pdfPath = $this->execCommandPdf("$fileName.$extension", $fileName);
            \Storage::disk('local')->delete("$base64Md5.$extension");
            if (!file_exists($pdfPath) || filesize($pdfPath) < 1) {
                // @codingStandardsIgnoreLine
                throw new \Exception("生成PDF失败：" . $this->getCommand("$fileName.$extension", $fileName));
            }
            return $pdfPath;
        }
        return '';
    }

    protected function execCommandPdf($shell_params, $pdfFilePath)
    {
        $shell_command = $this->getCommand($shell_params, $pdfFilePath);
        Log::info('exec command: ' . $shell_command);
        /** @psalm-suppress ForbiddenCode */
        shell_exec($shell_command);

        return $pdfFilePath . '.pdf';
    }

    protected function getCommand($shell_params, $pdfFilePath)
    {
        $command = 'node ' . base_path() . '/imagesToPdf.js';
        return "{$command} {$shell_params} \"{$pdfFilePath}.pdf\" ";
    }
}
