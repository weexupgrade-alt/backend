<?php

namespace App\Traits;

use GuzzleHttp\Psr7\Request;
use Log;
use GuzzleHttp\Client;
use GuzzleHttp\Pool;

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

        $requests = function ($imageUrls) use ($client) {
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
        $command = 'node ' . base_path() . '/imagesToPdf.js';
        $shell_command = "{$command} {$shell_params} \"{$pdfFilePath}.pdf\" ";
        Log::info('exec command: ' . $shell_command);
        shell_exec($shell_command);

        return $pdfFilePath . '.pdf';
    }
}
