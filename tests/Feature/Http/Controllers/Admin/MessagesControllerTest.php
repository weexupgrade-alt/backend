<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\AdminUser;
use App\Http\Controllers\Admin\MessagesController;
use App\Message;
use App\MessageHelper;
use Database\Seeders\TestingSeeder;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Psr\Http\Message\RequestInterface;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/MessagesController.php
 */
class MessagesControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $this->mockMessageServer();
    }

    public function testIndex()
    {
        $bodyList = array(
            0 =>
                array(
                    'g' => '1680809374514',
                    'perPage' => '50',
                    'page' => '1',
                ),
            1 =>
                array(
                    'g' => '1680809374514',
                    'perPage' => '50',
                    'page' => '1',
                    'warehouseId' => '11',
                ),
            2 =>
                array(
                    'g' => '1680809374514',
                    'perPage' => '50',
                    'page' => '1',
                    'warehouseId' => '11',
                    'filter_userid' => '81224',
                ),
            3 =>
                array(
                    'g' => '1681507918249',
                    'perPage' => '50',
                    'page' => '1',
                    'namespace' => 'bulk_to_common',
                    'multiSkuOrBarCode' => null,
                    'filter_userid' => '81567',
                ),
            3 =>
                array(
                    'g' => '1681507918249',
                    'perPage' => '50',
                    'page' => '1',
                    'namespace' => 'bulk_to_common',
                    'multiSkuOrBarCode' => 'sku1',
                    'filter_userid' => '81567',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/messages
             * method = GET
             * body = [{"g":"1680809374514","perPage":"50","page":"1"},{"g":"1680809374514","perPage":"50","page":"1","warehouseId":"11"},{"g":"1680809374514","perPage":"50","page":"1","warehouseId":"11","filter_userid":"81224"},{"g":"1681507918249","perPage":"50","page":"1","namespace":"bulk_to_common","filter_barcode":null,"filter_userid":"81567"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/messages', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @group message-list
     * @return void
     */
    public function testIndexToMessageList()
    {
        $userId = 80000;
        $warehouseId = 1;
        $params = [
            'namespace' => 'bulk_to_common',
            'multiSkuOrBarCode' => 'sku1',
            'filter_userid' => '81567',
            'filter_position' => '10023',
            'warehouseId' => '1',
        ];
        $response = $this->adminSignIn()->json('GET', 'admin/messages', $params);
        $response->assertStatus(200);
        $messageParams = [
            'namespace' => 'bulk_to_common',
            'warehouse_id' => $warehouseId,
            'multiSkuOrBarCode' => 'sku',
            'isLastUnReadByEnd' => 1,
            'status' => 'read',
            'targetType' => 'user',
            'position' => 'position_123',
            'createDateRange' => 'createDateRange',
            'readDateRange' => 'readDateRange',
            'params_user_id' => 'params_user_id',
            'page' => 1,
            'per_page' => 20,
        ];

        // 判断{请求参数，请求方法，请求路径}是否正确
        $testCaseObj = $this;
        $requestHandler = Middleware::mapRequest(function (RequestInterface $request) use ($testCaseObj, $messageParams, $userId, $warehouseId) {
            $testCaseObj->assertEquals('GET', $request->getMethod());
            $path = $request->getUri()->getPath();
            $query = $request->getUri()->getQuery();
            $testCaseObj->assertStringContainsString('/users/' . $userId . '/messages', $path);
            foreach ($messageParams as $k => $v) {
                $testCaseObj->assertStringContainsString($k . '=' . $v, $query);
            }
            return $request;
        });
        $mockResponse = [
            new Response(200, [], json_encode([
                'code' => 200,
                'message' => '请求成功',
                'data' => [],
            ]))
        ];
        $mock = new MockHandler($mockResponse);
        $handlerStack = HandlerStack::create($mock);
        $handlerStack->push($requestHandler);
        $messageService = new Message();
        $this->setPrivateValue($messageService, 'requestClient', new Client(['handler' => $handlerStack]));

        $response = $messageService->getMessageList($userId, $warehouseId, $params['namespace'], $messageParams['page'], $messageParams['per_page'], $messageParams);
        $this->assertIsArray($response);

        $this->assertEquals("2admin", MessageHelper::getProdAdminIdentification());
        $idAdmins = MessageHelper::getEnvAdminIds();
        $this->assertStringContainsString('1admin', implode($idAdmins));
    }
}
