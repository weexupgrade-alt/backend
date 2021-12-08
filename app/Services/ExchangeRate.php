<?php

namespace App\Services;

use DOMDocument;
use GuzzleHttp\Client;
use DiDom\Document;
use Exception;

class ExchangeRate
{
    public static function getRate()
    {
        $rate = static::getChinaBankRate();

        if (!$rate) {
            $rate = static::getKYLCData();
        }

        return $rate;
    }

    public static function getKYLCData()
    {
        $client = new Client();
        $response = $client->get('https://www.kylc.com/bank/rmbfx/b-boc.html');

        $body = (string) $response->getBody();

        $document = new Document($body);
        $tds = $document->find('#bank_rate_table > tbody > tr:nth-child(3) > td');

        $moneyName = $tds[0]->text();
        $rate = $tds[3]->text();

        if (!str_contains($moneyName, "美元")) {
            return null;
        }

        return $rate;
    }

    public static function getChinaBankRate()
    {
        try {
            $client = new Client();
            $response = $client->post('https://srh.bankofchina.com/search/whpj/search_cn.jsp', ['form_params' => [
                'erectDate' => '',
                'nothing' => '',
                'pjname' => '美元'
            ]]);

            $body = (string) $response->getBody();
            if (str_contains($body, "搜索出错")) {
                return null;
            }

            $dom = new DOMDocument();
            $dom->loadHTML(mb_convert_encoding($body, 'HTML-ENTITIES', 'UTF-8'));
            $rate = $dom->getElementsByTagName('table')
                ->item(1)
                ->getElementsByTagName('td')
                ->item(3)
                ->nodeValue;
            $rate = trim($rate);
        } catch (Exception $exception) {
            return null;
        }

        if (!is_numeric($rate)) {
            return null;
        }

        return floatval($rate) / 100;
    }
}
