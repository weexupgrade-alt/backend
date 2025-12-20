<?php

namespace Tests\Unit\Services\External;

use App\Services\External\ExchangeRate;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Tests\UnitTestCase;

class ExchangeRateTest extends UnitTestCase
{
    public function testGetBankOfChina1619RateWithUsdValidResponse()
    {
        $response = '
        <html>
        <body>
        <table bgcolor="#EAEAEA">
        <tr>
        <th width="75" bgcolor="#EFEFEF">Currency Name</th>
        <th width="75" bgcolor="#EFEFEF">Buying Rate</th>
        <th width="75" bgcolor="#EFEFEF">Cash Buying Rate</th>
        <th width="75" bgcolor="#EFEFEF">Selling Rate</th>
		<th width="75" bgcolor="#EFEFEF">Cash Selling Rate</th>
        <th width="75" bgcolor="#EFEFEF">Middle Rate</th>
        <th width="140" bgcolor="#EFEFEF">Pub Time</th>
        </tr>
        <tr>
        <td>USD</td>
        <td>640.23</td>
        <td>635.12</td>
        <td>643.21</td>
        <td>645.50</td>
        <td>641.23</td>
        <td>2023-01-01</td>
        </tr>
        </table>
        </body>
        </html>';

        $mock = new MockHandler([
            new Response(200, [], $response),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);

        // 使用反射替换 Guzzle 客户端实例
        $reflection = new \ReflectionClass(ExchangeRate::class);
        $property = $reflection->getProperty('client');
        $property->setAccessible(true);
        $property->setValue(null, $client);

        $rate = ExchangeRate::getBankOfChina1619Rate('USD');

        // 期望得到 645.50 / 100 = 6.455
        $this->assertEquals(6.455, $rate);
    }

    public function testGetBankOfChina1619RateWithCadValidResponse()
    {
        $response = '
        <html>
        <body>
        <table bgcolor="#EAEAEA">
        <tr>
        <th width="75" bgcolor="#EFEFEF">Currency Name</th>
        <th width="75" bgcolor="#EFEFEF">Buying Rate</th>
        <th width="75" bgcolor="#EFEFEF">Cash Buying Rate</th>
        <th width="75" bgcolor="#EFEFEF">Selling Rate</th>
		<th width="75" bgcolor="#EFEFEF">Cash Selling Rate</th>
        <th width="75" bgcolor="#EFEFEF">Middle Rate</th>
        <th width="140" bgcolor="#EFEFEF">Pub Time</th>
        </tr>
        <tr>
        <td>CAD</td>
        <td>640.23</td>
        <td>635.12</td>
        <td>643.21</td>
        <td>645.60</td>
        <td>641.23</td>
        <td>2023-01-01</td>
        </tr>
        </table>
        </body>
        </html>';

        $mock = new MockHandler([
            new Response(200, [], $response),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);

        // 使用反射替换 Guzzle 客户端实例
        $reflection = new \ReflectionClass(ExchangeRate::class);
        $property = $reflection->getProperty('client');
        $property->setAccessible(true);
        $property->setValue(null, $client);

        $rate = ExchangeRate::getBankOfChina1619Rate('CAD');

        // 期望得到 645.60 / 100 = 6.456
        $this->assertEquals(6.456, $rate);
    }

    public function testGetBankOfChina1619RateWhenReturnsNullCurrencyNotFound()
    {
        $response = '
        <html>
        <body>
        <table bgcolor="#EAEAEA">
        <tr>
        <td>EUR</td>
        <td>740.23</td>
        <td>735.12</td>
        <td>743.21</td>
        <td>745.50</td>
        <td>741.23</td>
        <td>2023-01-01</td>
        </tr>
        </table>
        </body>
        </html>';

        $mock = new MockHandler([
            new Response(200, [], $response),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);

        // 使用反射替换 Guzzle 客户端实例
        $reflection = new \ReflectionClass(ExchangeRate::class);
        $property = $reflection->getProperty('client');
        $property->setAccessible(true);
        $property->setValue(null, $client);

        $rate = ExchangeRate::getBankOfChina1619Rate('USD');

        // 期望返回 null，因为 USD 不在响应中
        $this->assertNull($rate);
    }

    public function testGetBankOfChina1619RateWhenReturnsNullNoTableFound()
    {
        $response = '<html><body>No table here</body></html>';

        $mock = new MockHandler([
            new Response(200, [], $response),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);

        // 使用反射替换 Guzzle 客户端实例
        $reflection = new \ReflectionClass(ExchangeRate::class);
        $property = $reflection->getProperty('client');
        $property->setAccessible(true);
        $property->setValue(null, $client);

        $rate = ExchangeRate::getBankOfChina1619Rate('USD');

        // 期望返回 null，因为没有找到表格
        $this->assertNull($rate);
    }

    public function testGetBankOfChina1619RateWhenReturnsNullNoTableTdFound()
    {
        $response = '
        <html>
        <body>
        <table bgcolor="#EAEAEA">
        <tr>
        <td>USD</td>
        <td>740.23</td>
        <td>735.12</td>
        <td>743.21</td>
        <td>745.50</td>
        </tr>
        </table>
        </body>
        </html>';

        $mock = new MockHandler([
            new Response(200, [], $response),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);

        // 使用反射替换 Guzzle 客户端实例
        $reflection = new \ReflectionClass(ExchangeRate::class);
        $property = $reflection->getProperty('client');
        $property->setAccessible(true);
        $property->setValue(null, $client);

        $rate = ExchangeRate::getBankOfChina1619Rate('USD');

        // 期望返回 null，因为没有找到表格
        $this->assertNull($rate);
    }

    public function testGetBankOfChina1619RateWhenReturnsNullInvalidRate()
    {
        $response = '
        <html>
        <body>
        <table bgcolor="#EAEAEA">
        <tr>
        <td>USD</td>
        <td>640.23</td>
        <td>635.12</td>
        <td>-50.00</td>
        <td>-50.00</td>
        <td>641.23</td>
        <td>2023-01-01</td>
        </tr>
        </table>
        </body>
        </html>';

        $mock = new MockHandler([
            new Response(200, [], $response),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);

        // 使用反射替换 Guzzle 客户端实例
        $reflection = new \ReflectionClass(ExchangeRate::class);
        $property = $reflection->getProperty('client');
        $property->setAccessible(true);
        $property->setValue(null, $client);

        $rate = ExchangeRate::getBankOfChina1619Rate('USD');

        // 期望返回 null，因为汇率是负数
        $this->assertNull($rate);
    }

    public function testGetBankOfChina1619RateWhenReturnsNullOnHttpRequestFailure()
    {
        $mock = new MockHandler([
            new Response(500),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);

        // 使用反射替换 Guzzle 客户端实例
        $reflection = new \ReflectionClass(ExchangeRate::class);
        $property = $reflection->getProperty('client');
        $property->setAccessible(true);
        $property->setValue(null, $client);

        $rate = ExchangeRate::getBankOfChina1619Rate('USD');

        // 期望返回 null，因为 HTTP 请求失败
        $this->assertNull($rate);
    }

    public function testGetKYLCDataWithUsdValidResponse()
    {
        $response = '
        <html>
        <body>
        <table id="bank_rate_table">
        <tbody>
            <tr>
                <td>美元</td>
                <td>7.062</td>
                <td>7.062</td>
                <td>7.0917</td>
            </tr>
        </tbody>
        </table>
        </body>
        </html>';

        $mock = new MockHandler([
            new Response(200, [], $response),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);

        // 使用反射替换 Guzzle 客户端实例
        $reflection = new \ReflectionClass(ExchangeRate::class);
        $property = $reflection->getProperty('client');
        $property->setAccessible(true);
        $property->setValue(null, $client);

        $rate = ExchangeRate::getKYLCData('USD');

        $this->assertEquals(7.0917, $rate);
    }

    public function testGetKYLCDataWithCadValidResponse()
    {
        $response = '
        <html>
        <body>
        <table id="bank_rate_table">
        <tbody>
            <tr>
                <td>加拿大元</td>
                <td>5.0424</td>
                <td>5.0424</td>
                <td>5.082</td>
            </tr>
        </tbody>
        </table>
        </body>
        </html>';

        $mock = new MockHandler([
            new Response(200, [], $response),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);

        // 使用反射替换 Guzzle 客户端实例
        $reflection = new \ReflectionClass(ExchangeRate::class);
        $property = $reflection->getProperty('client');
        $property->setAccessible(true);
        $property->setValue(null, $client);

        $rate = ExchangeRate::getKYLCData('CAD');

        $this->assertEquals(5.082, $rate);
    }

    public function testGetKYLCDataWhenReturnsNullCurrencyNotFound()
    {
        $response = '
        <html>
        <body>
        <table id="bank_rate_table">
        <tbody>
            <tr>
                <td>加大拿元</td>
                <td>5.0424</td>
                <td>5.0424</td>
                <td>5.082</td>
            </tr>
        </tbody>
        </table>
        </body>
        </html>';

        $mock = new MockHandler([
            new Response(200, [], $response),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);

        // 使用反射替换 Guzzle 客户端实例
        $reflection = new \ReflectionClass(ExchangeRate::class);
        $property = $reflection->getProperty('client');
        $property->setAccessible(true);
        $property->setValue(null, $client);

        $rate = ExchangeRate::getKYLCData('USD');

        // 期望返回 null，因为 USD 不在响应中
        $this->assertNull($rate);
    }

    public function testGetKYLCDataWhenReturnsNullNoTableFound()
    {
        $response = '<html><body>No table here</body></html>';

        $mock = new MockHandler([
            new Response(200, [], $response),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);

        // 使用反射替换 Guzzle 客户端实例
        $reflection = new \ReflectionClass(ExchangeRate::class);
        $property = $reflection->getProperty('client');
        $property->setAccessible(true);
        $property->setValue(null, $client);

        $rate = ExchangeRate::getKYLCData('USD');

        // 期望返回 null，因为没有找到表格
        $this->assertNull($rate);
    }

    public function testGetKYLCDataWhenReturnsNullOnHttpRequestFailure()
    {
        $mock = new MockHandler([
            new Response(500),
        ]);

        $handlerStack = HandlerStack::create($mock);
        $client = new Client(['handler' => $handlerStack]);

        // 使用反射替换 Guzzle 客户端实例
        $reflection = new \ReflectionClass(ExchangeRate::class);
        $property = $reflection->getProperty('client');
        $property->setAccessible(true);
        $property->setValue(null, $client);

        $rate = ExchangeRate::getKYLCData('USD');

        // 期望返回 null，因为 HTTP 请求失败
        $this->assertNull($rate);
    }
}
