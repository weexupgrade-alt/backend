<?php

namespace Tests\Feature\Http\Controllers\Home;

use App\SupportTicket;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Home/SupportTicketsController.php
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
        $userInfo = User::where(['id' => 80000])->first();
        $userInfo->support_tickets = 1;
        $userInfo->save();
        $this->signIn($userInfo);
    }


    /**
     * @return void
     */
    public function testIndex()
    {
        $bodyList = array(
            0 =>
                array(
                    'g' => '1680315909920',
                    'perPage' => '50',
                    'page' => '1',
                ),
            1 =>
                array(
                    'g' => '1680839536064',
                    'perPage' => '50',
                    'page' => '1',
                    'queryTicketId' => 'T-20230307-81924-0002',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/support-tickets
             * method = GET
             * body = [{"g":"1680315909920","perPage":"50","page":"1"},{"g":"1680839536064","perPage":"50","page":"1","queryTicketId":"T-20230307-81924-0002"}]
             */
            $response = $this->json('GET', 'home/support-tickets', $body);
            $response->assertStatus(200);
        }
    }

    public function testIndexWithTicketIdFilter()
    {
        $supportTicket1 = factory(SupportTicket::class)->create([
            'catgory' => 'financial-issue',
            'user_id' => 80000,
            'main_ticket' => true,
        ]);
        $supportTicket2 = factory(SupportTicket::class)->create([
            'catgory' => 'commodity-operation',
            'subcatgory' => 'commodity-operation-packaging-replacement',
            'user_id' => 80000,
            'main_ticket' => true,
        ]);
        $supportTicket3 = factory(SupportTicket::class)->create([
            'user_id' => 80000,
            'main_ticket' => false,
        ]);
        $body = [
            'queryTicketIds' => implode(',', [
                $supportTicket1->ticket_id,
                $supportTicket2->ticket_id,
            ]),
        ];
        $response = $this->json('GET', 'home/support-tickets', $body);
        $response->assertStatus(200);
        $response->assertSee($supportTicket1->ticket_id);
        $response->assertSee($supportTicket2->ticket_id);
        $response->assertDontSee($supportTicket3->ticket_id);
        $response->assertSee('财务问题');
        $response->assertSee('产品操作');
        $response->assertSee('更换外包装');

        app()->setLocale('en_US');
        $response = $this->json('GET', 'home/support-tickets', $body);
        $response->assertSee('Financial Issue');
        $response->assertSee('Commodity Operation');
        $response->assertSee('Packaging Replacement');
    }

    /**
     * @return void
     */
    public function testStore()
    {
        $bodyList = array(
            0 =>
                array(
                    'title' => '默认标题',
                    'images' =>
                        array(
                            0 => 'support-tickets/0a44040f-911c-4726-a9c8-1615523853a1',
                            1 => 'support-tickets/10ed9d70-6a31-466e-92c6-699ba9791032',
                            2 => 'support-tickets/cd7fe26c-14ba-4fb5-a9a1-f3fe07fee0aa',
                            3 => 'support-tickets/62bd8525-5897-4ee3-b464-12ddf612de4b',
                            4 => 'support-tickets/26e1bf1e-9a42-4fce-b324-a831c19c27bc',
                        ),
                    'catgory' => '财务问题',
                    'content' => 'IL1 742686554643 丢件1，索赔货物货值20.326美金',
                    'tracking_number' => '92748902407897134399789',
                ),
            1 =>
                array(
                    'title' => '默认标题',
                    'images' =>
                        array(
                            0 => 'support-tickets/a7f3faba-94f3-4568-bae9-faed241e410c',
                        ),
                    'catgory' => '财务问题',
                    'tracking_number' => '9274890240789713484398',
                    'content' => '丢件，索赔运费，索赔金额：$3.72',
                ),
            2 =>
                array(
                    'title' => '默认标题',
                    'images' =>
                        array(
                            0 => 'support-tickets/c2c6c07c-eb3d-483d-a41f-d32d4a9c5fe7',
                        ),
                    'catgory' => '财务问题',
                    'order_number' => 'O826012303120058',
                    'tracking_number' => '9274890240789713439978',
                    'content' => '物流丢件，索赔金额：4.87',
                ),
            3 =>
                array(
                    'title' => '默认标题',
                    'images' =>
                        array(
                            0 => 'support-tickets/5a6bc743-88e1-444f-822a-0f6b287c5d48',
                        ),
                    'catgory' => '财务问题',
                    'order_number' => '8167200271',
                    'tracking_number' => '8167200271',
                    'serial_number' => '8167200271',
                    'content' => '汇高盘点下架57个
共计赔偿1527.5RMB=221.69美金',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/support-tickets
             * method = POST
             * body = [{"title":"\u9ed8\u8ba4\u6807\u9898","images":["support-tickets\/0a44040f-911c-4726-a9c8-1615523853a1","support-tickets\/10ed9d70-6a31-466e-92c6-699ba9791032","support-tickets\/cd7fe26c-14ba-4fb5-a9a1-f3fe07fee0aa","support-tickets\/62bd8525-5897-4ee3-b464-12ddf612de4b","support-tickets\/26e1bf1e-9a42-4fce-b324-a831c19c27bc"],"catgory":"\u8d22\u52a1\u95ee\u9898","content":"IL1 742686554643 \u4e22\u4ef61\uff0c\u7d22\u8d54\u8d27\u7269\u8d27\u503c20.326\u7f8e\u91d1"},{"title":"\u9ed8\u8ba4\u6807\u9898","images":["support-tickets\/a7f3faba-94f3-4568-bae9-faed241e410c"],"catgory":"\u8d22\u52a1\u95ee\u9898","tracking_number":"9274890240789713484398","content":"\u4e22\u4ef6\uff0c\u7d22\u8d54\u8fd0\u8d39\uff0c\u7d22\u8d54\u91d1\u989d\uff1a$3.72"},{"title":"\u9ed8\u8ba4\u6807\u9898","images":["support-tickets\/c2c6c07c-eb3d-483d-a41f-d32d4a9c5fe7"],"catgory":"\u8d22\u52a1\u95ee\u9898","order_number":"O826012303120058","tracking_number":"9274890240789713439978","content":"\u7269\u6d41\u4e22\u4ef6\uff0c\u7d22\u8d54\u91d1\u989d\uff1a4.87"},{"title":"\u9ed8\u8ba4\u6807\u9898","images":["support-tickets\/5a6bc743-88e1-444f-822a-0f6b287c5d48"],"catgory":"\u8d22\u52a1\u95ee\u9898","order_number":"8167200271","tracking_number":"8167200271","serial_number":"8167200271","content":"\u6c47\u9ad8\u76d8\u70b9\u4e0b\u67b657\u4e2a\n\u5171\u8ba1\u8d54\u507f1527.5RMB=221.69\u7f8e\u91d1"}]
             */
            $response = $this->json('POST', 'home/support-tickets', $body);
            $response->assertStatus(200);

            $this->assertTrue(SupportTicket::where('tracking_number', $body['tracking_number'])->where('main_ticket', true)->exists());
        }
    }

    /**
     * @return void
     */
    public function testShow()
    {
        $supportTicket = factory(SupportTicket::class)->create([
            'user_id' => 80000,
        ]);
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/support-tickets/482017176086253568
             * method = GET
             * body = [[]]
             */
            $response = $this->json('GET', 'home/support-tickets/' . $supportTicket->id, $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testReply()
    {
        $supportTicket = factory(SupportTicket::class)->create([
            'user_id' => 80000,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'ticket_id' => $supportTicket->ticket_id,
                    'content' => '你好，我没有发票，放弃索赔了，但是 既然没有库存了，它一直在库存里 扣仓储费，不合情理，
请 将这个sku产生得仓储费 退还到账户 进行发货，
另外请将这个库存调为0，谢谢',
                    'images' =>
                        array(),
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/support-tickets/reply
             * method = POST
             * body = [{"ticket_id":"T-20230331-81595-0001","content":"\u4f60\u597d\uff0c\u6211\u6ca1\u6709\u53d1\u7968\uff0c\u653e\u5f03\u7d22\u8d54\u4e86\uff0c\u4f46\u662f \u65e2\u7136\u6ca1\u6709\u5e93\u5b58\u4e86\uff0c\u5b83\u4e00\u76f4\u5728\u5e93\u5b58\u91cc \u6263\u4ed3\u50a8\u8d39\uff0c\u4e0d\u5408\u60c5\u7406\uff0c\n\u8bf7 \u5c06\u8fd9\u4e2asku\u4ea7\u751f\u5f97\u4ed3\u50a8\u8d39 \u9000\u8fd8\u5230\u8d26\u6237 \u8fdb\u884c\u53d1\u8d27\uff0c\n\u53e6\u5916\u8bf7\u5c06\u8fd9\u4e2a\u5e93\u5b58\u8c03\u4e3a0\uff0c\u8c22\u8c22","images":[]}]
             */
            $response = $this->json('POST', 'home/support-tickets/reply', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testClose()
    {
        $supportTicket = factory(SupportTicket::class)->create([
            'user_id' => 80000,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'id' => $supportTicket->id,
                    'sender_id' => '80050',
                    'receiver_id' => 'system',
                    'title' => '默认标题',
                    'content' => null,
                    'status' => 'created',
                    'created_at' => '2023-04-17T03:46:15.000000Z',
                    'updated_at' => '2023-04-17T03:46:15.000000Z',
                    'images' =>
                        array(),
                    'user_id' => 80000,
                    'ticket_id' => 'T-20230417-80050-0001',
                    'catgory' => '财务问题',
                    'subcatgory' => null,
                    'order_number' => 'O800502303290114',
                    'tracking_number' => null,
                    'serial_number' => '9274890240789713602952',
                    'compensate_status' => 0,
                    'notice_status' => 0,
                    'compensate_time' => null,
                    'order_amount' => 5.89,
                    'statement_amount' => 0,
                    'original_catgory' => '财务问题',
                    'human_status' => '等待处理',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/support-tickets/close
             * method = POST
             * body = [{"id":"488553737045020672","sender_id":"80050","receiver_id":"system","title":"\u9ed8\u8ba4\u6807\u9898","content":null,"status":"created","created_at":"2023-04-17T03:46:15.000000Z","updated_at":"2023-04-17T03:46:15.000000Z","images":[],"user_id":80050,"ticket_id":"T-20230417-80050-0001","catgory":"\u8d22\u52a1\u95ee\u9898","subcatgory":null,"order_number":"O800502303290114","tracking_number":null,"serial_number":"9274890240789713602952","compensate_status":0,"notice_status":0,"compensate_time":null,"order_amount":5.89,"statement_amount":0,"original_catgory":"\u8d22\u52a1\u95ee\u9898","human_status":"\u7b49\u5f85\u5904\u7406"}]
             */
            $response = $this->json('POST', 'home/support-tickets/close', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testReopen()
    {
        $supportTicket = factory(SupportTicket::class)->create([
            'user_id' => 80000,
        ]);
        $supportTicketOther = factory(SupportTicket::class)->create([
            'user_id' => 80000,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'id' => $supportTicket->id,
                    'sender_id' => '81924',
                    'receiver_id' => 'system',
                    'title' => '默认标题',
                    'content' => null,
                    'status' => 'closed',
                    'created_at' => '2023-03-03T08:04:18.000000Z',
                    'updated_at' => '2023-03-23T06:53:16.000000Z',
                    'images' =>
                        array(),
                    'user_id' => 80000,
                    'ticket_id' => 'T-20230303-81924-0005',
                    'catgory' => '财务问题',
                    'subcatgory' => null,
                    'order_number' => null,
                    'tracking_number' => null,
                    'serial_number' => null,
                    'compensate_status' => 1,
                    'notice_status' => 0,
                    'compensate_time' => '2023-03-23 14:53:14',
                    'order_amount' => 0,
                    'statement_amount' => 0,
                    'original_catgory' => '财务问题',
                    'human_status' => '已关闭',
                    'compensate_status_text' => '已赔付',
                ),
            1 =>
                array(
                    'id' => $supportTicketOther->id,
                    'sender_id' => '82124',
                    'receiver_id' => 'system',
                    'title' => '默认标题',
                    'content' => null,
                    'status' => 'closed',
                    'created_at' => '2023-04-01T08:28:03.000000Z',
                    'updated_at' => '2023-04-01T08:29:37.000000Z',
                    'images' =>
                        array(),
                    'user_id' => 80000,
                    'ticket_id' => 'T-20230401-82124-0002',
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
                    'human_status' => '已关闭',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/support-tickets/reopen
             * method = POST
             * body = [{"id":"472311221668941824","sender_id":"81924","receiver_id":"system","title":"\u9ed8\u8ba4\u6807\u9898","content":null,"status":"closed","created_at":"2023-03-03T08:04:18.000000Z","updated_at":"2023-03-23T06:53:16.000000Z","images":[],"user_id":81924,"ticket_id":"T-20230303-81924-0005","catgory":"\u8d22\u52a1\u95ee\u9898","subcatgory":null,"order_number":null,"tracking_number":null,"serial_number":null,"compensate_status":1,"notice_status":0,"compensate_time":"2023-03-23 14:53:14","order_amount":0,"statement_amount":0,"original_catgory":"\u8d22\u52a1\u95ee\u9898","human_status":"\u5df2\u5173\u95ed","compensate_status_text":"\u5df2\u8d54\u4ed8"},{"id":"482826445446582272","sender_id":"82124","receiver_id":"system","title":"\u9ed8\u8ba4\u6807\u9898","content":null,"status":"closed","created_at":"2023-04-01T08:28:03.000000Z","updated_at":"2023-04-01T08:29:37.000000Z","images":[],"user_id":82124,"ticket_id":"T-20230401-82124-0002","catgory":"\u8d22\u52a1\u95ee\u9898","subcatgory":null,"order_number":null,"tracking_number":null,"serial_number":null,"compensate_status":0,"notice_status":0,"compensate_time":null,"order_amount":0,"statement_amount":0,"original_catgory":"\u8d22\u52a1\u95ee\u9898","human_status":"\u5df2\u5173\u95ed"}]
             */
            $response = $this->json('POST', 'home/support-tickets/reopen', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testCategoriesSuccess()
    {
        $response = $this->json('GET', route('home.support-tickets.choose-category'));
        $response->assertStatus(200);
        // @codingStandardsIgnoreLine
        $response->assertSee('产品操作');
        $response->assertSee('Commodity Operation');

        app()->setLocale('en_US');
        $response = $this->json('GET', route('home.support-tickets.choose-category'));
        $response->assertStatus(200);
        // @codingStandardsIgnoreLine
        $response->assertSee('产品操作');
        $response->assertSee('Commodity Operation');
    }
    // @codingStandardsIgnoreEnd
}
