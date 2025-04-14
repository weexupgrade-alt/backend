<?php

namespace App\Services\External;

use App\Helper;
use App\Warehouse;
use DiDom\Document;
use DOMDocument;
use Exception;
use GuzzleHttp\Client;

class ExchangeRate
{
    public static function getRate($currency)
    {
        $rate = static::getChinaBankRate($currency);

        if (!$rate) {
            $rate = static::getKYLCData($currency);
        }

        return $rate;
    }

    public static function getKYLCData($currency)
    {
        // 这里由于加入了多币种，那么就不能拿单个美元了，这里要改动成为检索页面上所有的货币
        try {
            // 获取对应货币的名称，比如：美元，加拿大元。
            $currencyName = Warehouse::getCurrencyName()[$currency];
            $client = new Client();
            $response = $client->get('https://www.kylc.com/bank/rmbfx/b-boc.html');

            $body = (string) $response->getBody();

            $document = new Document($body);
            $trs = $document->find('#bank_rate_table > tbody > tr');
            foreach ($trs as $tr) {
                $tds = $tr->find('td');
                $moneyName = trim($tds[0]->text());
                $rate = $tds[3]->text();

                if (!str_contains($moneyName, $currencyName)) {
                    continue;
                }
                return $rate;
            }
            return null;
        } catch (Exception $e) {
            Helper::writeLog('payment', '获取KYLCData汇率出错：' . $e->getMessage());
            return null;
        }
    }

    public static function getChinaBankRate($currency)
    {
        try {
            \App\Helper::writeLog('payment', 'getChinaBankRate，currency ' . $currency . ', start ');

            $client = new Client();
            $response = $client->post('https://srh.bankofchina.com/search/whpj/search_en.jsp', ['form_params' => [
                'erectDate' => '',
                'nothing' => '',
                'pjname' => $currency
            ]]);

            $body = (string) $response->getBody();
            // 英文版的报错信息也是中文
            if (str_contains($body, "搜索出错")) {
                \App\Helper::writeLog('payment', 'getChinaBankRate，currency ' . $currency . ', error');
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
            \App\Helper::writeLog('payment', 'getChinaBankRate，currency ' . $currency . ', rate ：' . $rate);
        } catch (Exception $exception) {
            \App\Helper::writeLog('payment', 'getChinaBankRate，currency ' . $currency . ', exception：' . $exception->getMessage());
            return null;
        }

        if (!is_numeric($rate)) {
            \App\Helper::writeLog('payment', 'getChinaBankRate，currency ' . $currency . ', error，not number ：' . $rate);
            return null;
        }

        return floatval($rate) / 100;
    }
}
