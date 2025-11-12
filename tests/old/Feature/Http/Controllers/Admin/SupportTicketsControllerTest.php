<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\SupportTicket;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Mockery\MockInterface;
use Tests\old\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/SupportTicketsController.php
 */
class SupportTicketsControllerTest extends FeatureTestCase
{
    // @codingStandardsIgnoreStart
    use DatabaseTransactions;


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $this->mockMessageServer();
    }

    /**
     * @return void
     */
    public function testIndex()
    {
        $bodyList = array(
            0 =>
                array(
                    'g' => '1680492619363',
                    'perPage' => '50',
                    'page' => '1',
                ),
            1 =>
                array(
                    'g' => '1680492887525',
                    'perPage' => '50',
                    'page' => '1',
                    'userId' => '82837',
                ),
            2 =>
                array(
                    'g' => '1680505190706',
                    'perPage' => '50',
                    'page' => '1',
                    'queryCatgory' => '财务问题',
                    'queryStatus' => 'created',
                ),
            3 =>
                array(
                    'g' => '1680592253081',
                    'perPage' => '50',
                    'page' => '1',
                    'queryTicketId' => null,
                    'queryStatus' => 'created',
                    'queryCatgory' => '财务问题',
                ),
            4 =>
                array(
                    'g' => '1680751625388',
                    'perPage' => '50',
                    'page' => '1',
                    'queryTicketId' => null,
                    'queryStatus' => null,
                    'queryCatgory' => '财务问题',
                    'userId' => '82480',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/support-tickets
             * method = GET
             * body = [{"g":"1680492619363","perPage":"50","page":"1"},{"g":"1680492887525","perPage":"50","page":"1","queryUserId":"82837"},{"g":"1680505190706","perPage":"50","page":"1","queryCatgory":"\u8d22\u52a1\u95ee\u9898","queryStatus":"created"},{"g":"1680592253081","perPage":"50","page":"1","queryTicketId":null,"queryStatus":"created","queryCatgory":"\u8d22\u52a1\u95ee\u9898"},{"g":"1680751625388","perPage":"50","page":"1","queryTicketId":null,"queryStatus":null,"queryCatgory":"\u8d22\u52a1\u95ee\u9898","queryUserId":"82480"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/support-tickets', $body);
            $response->assertStatus(200);
        }
    }

    public function testIndexWithTicketIdFilter()
    {
        $supportTicket1 = factory(SupportTicket::class)->create([
            'catgory' => 'financial-issue',
            'main_ticket' => true,
        ]);
        $supportTicket2 = factory(SupportTicket::class)->create([
            'catgory' => 'commodity-operation',
            'subcatgory' => 'commodity-operation-packaging-replacement',
            'main_ticket' => true,
        ]);
        $supportTicket3 = factory(SupportTicket::class)->create();
        $body = [
            'queryTicketIds' => implode(',', [
                $supportTicket1->ticket_id,
                $supportTicket2->ticket_id,
            ]),
        ];
        $response = $this->adminSignIn()->json('GET', 'admin/support-tickets', $body);
        $response->assertStatus(200);
        $response->assertSee($supportTicket1->ticket_id);
        $response->assertSee($supportTicket2->ticket_id);
        $response->assertDontSee($supportTicket3->ticket_id);
        $response->assertSee('财务问题');
        $response->assertSee('产品操作');
        $response->assertSee('更换外包装');

        app()->setLocale('en_US');
        $response = $this->adminSignIn()->json('GET', 'admin/support-tickets', $body);
        $response->assertSee('Financial Issue');
        $response->assertSee('Commodity Operation');
        $response->assertSee('Packaging Replacement');
    }

    /**
     * @return void
     */
    public function testShow()
    {
        $supportTicket = factory(SupportTicket::class)->create();
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/support-tickets/481045257807597568
             * method = GET
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/support-tickets/' . $supportTicket->id, $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testReply()
    {
        $supportTicket = factory(SupportTicket::class)->create();
        $bodyList = array(
            0 =>
                array(
                    'ticket_id' => $supportTicket->ticket_id,
                    'content' => '尊敬的客户您好，此工单已经递交财务审核，会尽快处理，感谢贵司的理解与支持。',
                    'images' =>
                        array(),
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/support-tickets/reply
             * method = POST
             * body = [{"ticket_id":"T-20230327-82837-0003","content":"\u5c0a\u656c\u7684\u5ba2\u6237\u60a8\u597d\uff0c\u6b64\u5de5\u5355\u5df2\u7ecf\u9012\u4ea4\u8d22\u52a1\u5ba1\u6838\uff0c\u4f1a\u5c3d\u5feb\u5904\u7406\uff0c\u611f\u8c22\u8d35\u53f8\u7684\u7406\u89e3\u4e0e\u652f\u6301\u3002","images":[]}]
             */
            $response = $this->adminSignIn()->json('POST', 'admin/support-tickets/reply', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testClose()
    {
        $bodyList = array(
            0 =>
                array(
                    'sender_id' => '82352',
                    'receiver_id' => 'system',
                    'title' => '默认标题',
                    'content' => null,
                    'status' => 'client_reply',
                    'created_at' => '2023-03-14T05:56:31.000000Z',
                    'updated_at' => '2023-03-14T06:43:39.000000Z',
                    'images' =>
                        array(),
                    'user_id' => 82352,
                    'ticket_id' => 'T-20230314-82352-0001',
                    'catgory' => '财务问题',
                    'subcatgory' => null,
                    'order_number' => null,
                    'tracking_number' => null,
                    'serial_number' => null,
                    'compensate_status' => 0,
                    'notice_status' => 0,
                    'compensate_time' => null,
                    'order_amount' => 0,
                    'statement_amount' => 0,
                    'original_catgory' => '财务问题',
                    'human_status' => '用户已回复',
                ),
            1 =>
                array(
                    'sender_id' => '82124',
                    'receiver_id' => 'system',
                    'title' => '默认标题',
                    'content' => null,
                    'status' => 'system_reply',
                    'created_at' => '2023-03-31T09:34:38.000000Z',
                    'updated_at' => '2023-04-17T10:33:27.000000Z',
                    'images' =>
                        array(),
                    'user_id' => 82124,
                    'ticket_id' => 'T-20230331-82124-0006',
                    'catgory' => '财务问题',
                    'subcatgory' => null,
                    'order_number' => null,
                    'tracking_number' => null,
                    'serial_number' => null,
                    'compensate_status' => 1,
                    'notice_status' => 0,
                    'compensate_time' => '2023-04-17 18:33:27',
                    'order_amount' => 0,
                    'statement_amount' => 0,
                    'original_catgory' => '财务问题',
                    'human_status' => '管理员已回复',
                    'compensate_status_text' => '已赔付',
                ),
        );
        foreach ($bodyList as $body) {
            $supportTicket = factory(SupportTicket::class)->create();
            $body['id'] = $supportTicket->id;
            /**
             * url = /admin/support-tickets/close
             * method = POST
             * body = [{"id":"476265330512105472","sender_id":"82352","receiver_id":"system","title":"\u9ed8\u8ba4\u6807\u9898","content":null,"status":"client_reply","created_at":"2023-03-14T05:56:31.000000Z","updated_at":"2023-03-14T06:43:39.000000Z","images":[],"user_id":82352,"ticket_id":"T-20230314-82352-0001","catgory":"\u8d22\u52a1\u95ee\u9898","subcatgory":null,"order_number":null,"tracking_number":null,"serial_number":null,"compensate_status":0,"notice_status":0,"compensate_time":null,"order_amount":0,"statement_amount":0,"original_catgory":"\u8d22\u52a1\u95ee\u9898","human_status":"\u7528\u6237\u5df2\u56de\u590d"},{"id":"482480815238942720","sender_id":"82124","receiver_id":"system","title":"\u9ed8\u8ba4\u6807\u9898","content":null,"status":"system_reply","created_at":"2023-03-31T09:34:38.000000Z","updated_at":"2023-04-17T10:33:27.000000Z","images":[],"user_id":82124,"ticket_id":"T-20230331-82124-0006","catgory":"\u8d22\u52a1\u95ee\u9898","subcatgory":null,"order_number":null,"tracking_number":null,"serial_number":null,"compensate_status":1,"notice_status":0,"compensate_time":"2023-04-17 18:33:27","order_amount":0,"statement_amount":0,"original_catgory":"\u8d22\u52a1\u95ee\u9898","human_status":"\u7ba1\u7406\u5458\u5df2\u56de\u590d","compensate_status_text":"\u5df2\u8d54\u4ed8"}]
             */
            $response = $this->adminSignIn()->json('POST', 'admin/support-tickets/close', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testCompensate()
    {
        $supportTicket = factory(SupportTicket::class)->create([
            'user_id' => 80000,
        ]);
        $this->mock('user_panel', function (MockInterface $mock) {
            $mock->shouldReceive('charge')->withAnyArgs();
        });
        $bodyList = array(
            0 =>
                array(
                    'money' => '1789.14',
                    'currency' => 'USD'
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/support-tickets/compensate/476265330512105472
             * method = POST
             * body = [{"money":"1789.14"}]
             */
            $response = $this->adminSignIn()->json('POST', 'admin/support-tickets/compensate/' . $supportTicket->id, $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testCategoriesSuccess()
    {
        $response = $this->adminSignIn()->json('GET', route('admin.support-tickets.categories'));
        $response->assertStatus(200);
        $response->assertSee('产品操作');
        $response->assertSee('Commodity Operation');

        app()->setLocale('en_US');
        $response = $this->adminSignIn()->json('GET', route('admin.support-tickets.categories'));
        $response->assertStatus(200);
        $response->assertSee('产品操作');
        $response->assertSee('Commodity Operation');
    }
    // @codingStandardsIgnoreEnd
}
