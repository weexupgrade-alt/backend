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
    //方便单元测试
    private static Client|null $client = null;

    public static function getRate($currency)
    {
        $rate = static::getBankOfChina1619Rate($currency);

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
            /** @psalm-suppress TypeDoesNotContainType */
            if (!self::$client) {
                $client = new Client();
                self::$client = $client;
            }
            $response = self::$client->get('https://www.kylc.com/bank/rmbfx/b-boc.html');

            $body = (string)$response->getBody();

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
            // @codingStandardsIgnoreLine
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

            $body = (string)$response->getBody();
            // 英文版的报错信息也是中文
            // @codingStandardsIgnoreLine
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

    /**
     * https://www.bankofchina.com/sourcedb/whpj/enindex_1619.html 抓取汇率
     * @param $currency
     * @return float|int|null
     * @throws \GuzzleHttp\Exception\GuzzleException
     */
    public static function getBankOfChina1619Rate($currency)
    {
        try {
            $currencyUp = strtoupper($currency);
            $url = "https://www.bankofchina.com/sourcedb/whpj/enindex_1619.html";
            \App\Helper::writeLog('payment', 'getBankOfChinaRate， currency ' . $currency . ', ' . $url . ' start ');
            /** @psalm-suppress TypeDoesNotContainType */
            if (!self::$client) {
                $client = new Client();
                self::$client = $client;
            }
            $response = self::$client->get($url);
            $body = (string)$response->getBody();
            $document = new Document($body);
            $tables = $document->find('table[bgcolor="#EAEAEA"]');
            if (count($tables) <= 0) {
                \App\Helper::writeLog('payment', 'getBankOfChinaRate，currency ' . $currency . ', error：no bgcolor="#EAEAEA" table');
                return null;
            }
            $usdRow = null;
            foreach ($tables[0]->find('tr') as $tr) {
                $td = $tr->first('td');
                if ($td && trim($td->text()) == $currencyUp) {
                    $usdRow = $tr;
                    break;
                }
            }
            if (!$usdRow) {
                \App\Helper::writeLog('payment', 'getBankOfChinaRate，currency ' . $currency . ', error：no currency Row');
                return null;
            }
            $cells = $usdRow->find('td');
            if (count($cells) < 7) {
                \App\Helper::writeLog('payment', 'getBankOfChinaRate，currency ' . $currency . ', error：no enough cells');
                return null;
            }
            $data = [
                "currency" => trim($cells[0]->text()),
                "buying_rate" => trim($cells[1]->text()),
                "cash_buying" => trim($cells[2]->text()),
                "selling_rate" => trim($cells[3]->text()),
                "cash_selling" => trim($cells[4]->text()),
                "middle_rate" => trim($cells[5]->text()),
                "pub_time" => trim($cells[6]->text()),
            ];
            if ($data['currency'] != $currencyUp) {
                \App\Helper::writeLog('payment', 'getBankOfChinaRate，currency ' . $currency . ', error：currency != ' . $currencyUp);
                return null;
            }
            $rate = $data['cash_selling'];
            \App\Helper::writeLog('payment', 'getBankOfChinaRate，currency ' . $currency . ', rate ：' . $rate . ', data ：' . json_encode($data));
            if (floatval($rate) <= 0) {
                \App\Helper::writeLog('payment', 'getBankOfChinaRate，currency ' . $currency . ', error：rate <= 0');
                return null;
            }
            return floatval($rate) / 100;
        } catch (Exception $e) {
            Helper::writeLog('payment', 'getBankOfChinaRate，currency ' . $currency . ', error：' . $e->getMessage());
            return null;
        }
    }
}
