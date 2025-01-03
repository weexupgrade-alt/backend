<?php

namespace Http\Controllers\Bulk\OutboundOrdersControllerTest;

use App\BackendTask;
use App\BulkOutboundOrder;
use App\Commodity;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;
use Tests\Traits\SignIn;

class BatchStoreTest extends TestCase
{
    // 重置数据
    use RefreshDatabase;

    // 方便登陆
    use SignIn;

    private $headers;

    private $fileName = 'customer_label_test.xlsx';

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs()->andReturn([
                'balance' => 10,
                'credit' => 10,
                'wallets' => [],
            ]);
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getOneDiscount')->withAnyArgs();
            $mock->shouldReceive('pay')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => 'CHARGE_NAME_SHIPPING',
                    'name' => 'CHARGE_NAME_SHIPPING',
                ],
                [
                    'key' => 'CHARGE_NAME_HANDLE',
                    'chinese_name' => 'CHARGE_NAME_HANDLE',
                    'name' => 'CHARGE_NAME_HANDLE',
                ],
                [
                    'key' => 'CHARGE_NAME_PACKING',
                    'chinese_name' => 'CHARGE_NAME_PACKING',
                    'name' => 'CHARGE_NAME_PACKING',
                ],
            ]);
        });
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }

        $this->headers = [
            '运单号',
            '仓库代码',
            '是否添加包材',
            '产品条码',
            '数量',
            '参考号',
        ];
    }

    /**
     * 传入路径，文件名，excel内容
     * @param string $filePath 文件路径，带文件名
     * @param array $headers 表头
     * @param array $data excel数据内容
     * @return void
     */
    public function createSpeciallyExcel($filePath, $headers, $data)
    {
        // 创建一个空文件
        file_put_contents($filePath, '');
        // 创建xlsx文件类，准备进行数据写入
        $excelContentTemp = new class ($headers) implements FromCollection, WithTitle {
            private $headers;

            public function __construct($headers)
            {
                $this->headers = $headers;
            }

            public function collection()
            {
                return collect(
                    $this->headers,
                );
            }

            public function title(): string
            {
                return '模板说明页';
            }
        };
        $excelContent = new class ($data) implements FromCollection, WithTitle {
            private $data;

            public function __construct($data)
            {
                $this->data = $data;
            }

            public function collection()
            {
                return collect(
                    $this->data,
                );
            }

            public function title(): string
            {
                return '实际填写上传页';
            }
        };

        // 生成不同的 sheet
        $excelSheet = new class ($excelContent, $excelContentTemp) implements WithMultipleSheets {
            use Exportable;

            private $excelCount;
            private $excelCountTemp;

            public function __construct($excelCount, $excelCountTemp)
            {
                $this->excelCount = $excelCount;
                $this->excelCountTemp = $excelCountTemp;
            }

            // 指定两个 sheet
            public function sheets(): array
            {
                $sheet = [];
                $sheet[] = $this->excelCountTemp;
                $sheet[] = $this->excelCount;
                return $sheet;
            }
        };

        // 创建excel文件
        Excel::store($excelSheet, $filePath);
    }

    /**
     * 测试三方 面单平台自提上传
     * @test
     * @group test-bulk-outbound-order-batch-storage-customer-label-fail1
     * @group test-bulk-outbound-order-batch-storage
     * @group task-import
     * @group v2excel
     */
    public function testCustomerLabel1()
    {
        $user = User::query()->find(80000);
        $filePath = storage_path($this->fileName);
        // 参数错误，进行报错
        $this->createSpeciallyExcel(
            $filePath,
            [$this->headers],
            [
                $this->headers,
                [
                    'abc1',
                    '',
                    '',
                    '',
                    ''
                ]
            ]
        );

        $url = route('home.outbound-orders.batch-store');
        $response = $this->signIn($user)->postJson($url, [
            'type' => 'customer_label',
            'file' => new UploadedFile($filePath, $this->fileName),
        ]);
        $content = json_decode($response->content(), true);
        $response->assertStatus(200);
        //查询backend_task表，看是否有数据
        $res = BackendTask::query()->where(['id' => $content['data']['id']])->exists();
        $this->assertTrue($res);
        BackendTask::query()->where(['id' => $content['data']['id']])->delete();

        // 再换一种情况
        $this->createSpeciallyExcel(
            $filePath,
            [$this->headers],
            [
                $this->headers,
                [
                    'abc1',
                    'TT1',
                    '',
                    '',
                    ''
                ]
            ]
        );
        $response = $this->signIn($user)->postJson($url, [
            'type' => 'customer_label',
            'file' => new UploadedFile($filePath, $this->fileName),
        ]);
        $content = json_decode($response->content(), true);
        $response->assertStatus(200);
        //查询backend_task表，看是否有数据
        $res = BackendTask::query()->where(['id' => $content['data']['id']])->exists();
        $this->assertTrue($res);
        BackendTask::query()->where(['id' => $content['data']['id']])->delete();

        // 再换一种情况
        $this->createSpeciallyExcel(
            $filePath,
            [$this->headers],
            [
                $this->headers,
                [
                    'abc1',
                    'IL1',
                    '添加塑料袋',
                    '1',
                    '',
                    ''
                ]
            ]
        );
        $response = $this->signIn($user)->postJson($url, [
            'type' => 'customer_label',
            'file' => new UploadedFile($filePath, $this->fileName),
        ]);
        $content = json_decode($response->content(), true);
        $response->assertStatus(200);
        //查询backend_task表，看是否有数据
        $res = BackendTask::query()->where(['id' => $content['data']['id']])->exists();
        $this->assertTrue($res);
        BackendTask::query()->where(['id' => $content['data']['id']])->delete();

        // 再换一种情况
        $commodity1 = factory(Commodity::class)->create([
            'user_id' => 80000,
            'state' => 'disabled',
        ]);
        $this->createSpeciallyExcel(
            $filePath,
            [$this->headers],
            [
                $this->headers,
                [
                    'abc1',
                    'IL1',
                    '添加塑料袋',
                    $commodity1->barCode,
                    '',
                    ''
                ]
            ]
        );
        $response = $this->signIn($user)->postJson($url, [
            'type' => 'customer_label',
            'file' => new UploadedFile($filePath, $this->fileName),
        ]);
        $content = json_decode($response->content(), true);
        $response->assertStatus(200);
        //查询backend_task表，看是否有数据
        $res = BackendTask::query()->where(['id' => $content['data']['id']])->exists();
        $this->assertTrue($res);
        BackendTask::query()->where(['id' => $content['data']['id']])->delete();

        // 再换一种情况
        $commodity1 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $this->createSpeciallyExcel(
            $filePath,
            [$this->headers],
            [
                $this->headers,
                [
                    'abc1',
                    'IL1',
                    '添加塑料袋',
                    $commodity1->barCode,
                    '',
                    ''
                ]
            ]
        );
        $response = $this->signIn($user)->postJson($url, [
            'type' => 'customer_label',
            'file' => new UploadedFile($filePath, $this->fileName),
        ]);
        $content = json_decode($response->content(), true);
        $response->assertStatus(200);
        //查询backend_task表，看是否有数据
        $res = BackendTask::query()->where(['id' => $content['data']['id']])->exists();
        $this->assertTrue($res);
        BackendTask::query()->where(['id' => $content['data']['id']])->delete();

        // 在换一种情况
        $this->createSpeciallyExcel(
            $filePath,
            [$this->headers],
            [
                $this->headers,
                [
                    '',
                    '',
                    '添加塑料袋',
                    $commodity1->barCode,
                    '',
                    ''
                ]
            ]
        );
        $response = $this->signIn($user)->postJson($url, [
            'type' => 'customer_label',
            'file' => new UploadedFile($filePath, $this->fileName),
        ]);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        //当前可执行的标的数目为0。   意思就是上传文件中没有数据
        $this->assertEquals('当前可执行的标的数目为0。', $content['message']);
    }

    /**
     * 测试三方 面单平台自提上传，批量上传，一个箱子可以容纳多个商品的测试
     * @test
     * @group test-bulk-outbound-order-batch-storage-customer-label-ok
     * @group test-bulk-outbound-order-batch-storage
     * @group task-import
     * @group v2excel
     */
    public function testCustomerLabel()
    {
        // 创建商品数据
        $commodity1 = factory(Commodity::class)->create([
            'barCode' => 'test1',
            'user_id' => 80000,
        ]);
        $commodity2 = factory(Commodity::class)->create([
            'barCode' => 'test2',
            'user_id' => 80000,
        ]);
        $commodity3 = factory(Commodity::class)->create([
            'barCode' => 'test3',
            'user_id' => 80000,
        ]);

        // 处理登陆信息
        $user = User::query()->find(80000);
        $this->signIn($user);

        // 创建一个xlsx文件路径，
        $filePath = storage_path($this->fileName);
        // 创建专用xlsx文件
        $this->createSpeciallyExcel(
            $filePath,
            [
                $this->headers
            ],
            [
                $this->headers,
                [
                    'abc1',
                    'IL1',
                    '添加塑料袋',
                    'test1',
                    '1',
                    'cankao1',
                ],
                [
                    'abc2',
                    'IL1',
                    '添加塑料袋',
                    'test1',
                    '1',
                    'cankao2'
                ],
                [
                    '',
                    '',
                    '添加塑料袋',
                    'test1',
                    '1',
                    ''
                ]
            ]
        );
        // 执行测试
        $url = route('home.outbound-orders.batch-store');
        $response = $this->postJson($url, [
            'type' => 'customer_label',
            'file' => new UploadedFile($filePath, $this->fileName),
        ]);
        $content = json_decode($response->content(), true);
        $response->assertStatus(200);
        $this->assertEquals($content['message'], "操作成功");
        $res = BackendTask::query()->where(['id' => $content['data']['id']])->exists();
        $this->assertTrue($res);
        BackendTask::query()->where(['id' => $content['data']['id']])->delete();

        // 创建专用xlsx文件
        $this->createSpeciallyExcel(
            $filePath,
            [
                $this->headers
            ],
            [
                $this->headers,
                [
                    'abc1',
                    'IL1',
                    '添加塑料袋',
                    'test1',
                    '1',
                    'cankao1',
                ],
                [
                    '',
                    '',
                    '添加塑料袋',
                    'test2',
                    '2',
                    '',
                ],
                [
                    '',
                    '',
                    '添加塑料袋',
                    'test3',
                    '3',
                    '',
                ],
                [
                    'abc2',
                    'IL1',
                    '添加塑料袋',
                    'test1',
                    '2',
                    'cankao2'
                ]
            ]
        );

        // 执行测试
        $url = route('home.outbound-orders.batch-store');
        $response = $this->postJson($url, [
            'type' => 'customer_label',
            'file' => new UploadedFile($filePath, $this->fileName),
        ]);
        $content = json_decode($response->content(), true);
        $response->assertOk();
        $this->assertEquals($content['message'], "操作成功");
        $response->assertStatus(200);
        $res = BackendTask::query()->where(['id' => $content['data']['id']])->exists();
        $this->assertTrue($res);

        // 拿取最近创建的两个订单， 商品数量是否正常
        $bulkOrders = BulkOutboundOrder::query()->orderByDesc('id')->limit(2)->get();
        if (empty($bulkOrders)) {
            // 进行一个报错
            $this->fail();
        }

        foreach ($bulkOrders as $order) {
            // 创建了两个订单，不太好分别对应的订单， 那么这里根据商品数量来区分
            $itemCount = $order->deliveries[0]->boxes[0]->items->count();
            if ($itemCount == 1) {
                // 这是一个产品的订单
                $item = $order->deliveries[0]->boxes[0]->items[0];
                $this->assertEquals('test1', $item->commodity->barCode);
            } elseif ($itemCount == 3) {
                $items = $order->deliveries[0]->boxes[0]->items;
                foreach ($items as $item) {
                    $this->assertTrue(in_array($item->commodity->barCode, ['test1', 'test2', 'test3']));
                }
            } else {
                $this->fail();
            }
        }
    }


    /**
     * 测试三方 面单平台自提直连，一个箱子可以容纳多个商品的测试
     * @test
     * @group test-bulk-outbound-order-batch-storage-bill-to-third-ok
     * @group test-bulk-outbound-order-batch-storage
     * @group task-import
     * @group v2excel
     */
    public function testBillToThird()
    {
        // 创建商品数据
        $commodity1 = factory(Commodity::class)->create([
            'barCode' => 'test1',
            'user_id' => 80000,
        ]);
        $commodity2 = factory(Commodity::class)->create([
            'barCode' => 'test2',
            'user_id' => 80000,
        ]);
        $commodity3 = factory(Commodity::class)->create([
            'barCode' => 'test3',
            'user_id' => 80000,
        ]);

        // 处理登陆信息
        $user = User::query()->find(80000);
        $this->signIn($user);

        // 创建一个xlsx文件路径，
        $filePath = storage_path($this->fileName);
        $headers = [
            '参考号1',
            '参考号2',
            '仓库代码',
            '收件姓名',
            '收件电话',
            '收件邮箱',
            '收件地址1',
            '收件地址2',
            '收件城市',
            '收件州',
            '收件国家',
            '收件邮编',
            '是否添加包材',
            '产品条码',
            '数量',
            '渠道',
            '三方账号',
            '三方账号邮编',
            '发件姓名',
            '发件电话',
        ];
        // 创建专用xlsx文件
        $excelData = [
            $headers,
            [
                '336736973',
                '',
                'IL1',
                'Julie Tatom',
                '9365542308',
                '',
                '',
                '',
                'Tenaha',
                'TX',
                '75974',
                'US',
                '添加塑料袋',
                $commodity1->barCode,
                '1',
                'UPS_GRD',
                '',
                '',
                '',
                ''
            ],
        ];
        $this->createSpeciallyExcel(
            $filePath,
            [
                $headers,
            ],
            $excelData,
        );
        // 测试一下，如果第一行开始，就不是创建订单，而是追加订单商品，那么进行报错
        $url = route('home.outbound-orders.batch-store');
        $response = $this->postJson($url, [
            'type' => 'bill_to_third',
            'file' => new UploadedFile($filePath, $this->fileName),
        ]);
        $content = json_decode($response->content(), true);
        $response->assertStatus(200);
        $this->assertEquals('操作成功', $content['message']);
        $res = BackendTask::query()->where(['id' => $content['data']['id']])->exists();
        $this->assertTrue($res);
        BackendTask::query()->where(['id' => $content['data']['id']])->delete();

        // 创建一个表格
        $this->createSpeciallyExcel(
            $filePath,
            [
                $headers,
            ],
            [
                $headers,
                [
                    '336736973',
                    '',
                    'IL1',
                    'Julie Tatom',
                    '9365542308',
                    '',
                    '210 Main St.',
                    '',
                    'Tenaha',
                    'TX',
                    '75974',
                    'US',
                    '添加塑料袋',
                    $commodity1->barCode,
                    '1',
                    'UPS_GRD',
                    '',
                    '',
                    '',
                    ''
                ],
                [
                    '336736973',
                    '',
                    'IL1',
                    'Julie Tatom',
                    '9365542308',
                    '',
                    '210 Main St.',
                    '',
                    'Tenaha',
                    'TX',
                    '75974',
                    'US',
                    '添加塑料袋',
                    $commodity1->barCode,
                    '1',
                    'UPS_GRD',
                    '',
                    '',
                    '',
                    ''
                ],
                [
                    '',
                    '',
                    '',
                    '',
                    '',
                    '',
                    '',
                    '',
                    '',
                    '',
                    '',
                    '',
                    '添加塑料袋',
                    $commodity1->barCode,
                    '1',
                    '',
                    '',
                    '',
                    '',
                    '',
                ]
            ],
        );
        // 上传一个订单试下情况
        $url = route('home.outbound-orders.batch-store');
        $response = $this->postJson($url, [
            'type' => 'bill_to_third',
            'file' => new UploadedFile($filePath, $this->fileName),
        ]);
        $content = json_decode($response->content(), true);
        $response->assertStatus(200);
        $this->assertEquals('操作成功', $content['message']);
        $res = BackendTask::query()->where(['id' => $content['data']['id']])->exists();
        $this->assertTrue($res);
        BackendTask::query()->where(['id' => $content['data']['id']])->delete();

        // 创建专用xlsx文件
        $excelData = [
            $headers,
            [
                '336736973',
                '',
                'IL1',
                'Julie Tatom',
                '9365542308',
                '',
                '210 Main St.',
                '',
                'Tenaha',
                'TX',
                '75974',
                'US',
                '添加塑料袋',
                $commodity1->barCode,
                '1',
                'UPS_GRD',
                '',
                '',
                '',
                ''
            ],
        ];
        $this->createSpeciallyExcel(
            $filePath,
            [
                $headers,
            ],
            $excelData,
        );

        // 上传一个订单试下情况
        $url = route('home.outbound-orders.batch-store');
        $response = $this->postJson($url, [
            'type' => 'bill_to_third',
            'file' => new UploadedFile($filePath, $this->fileName),
        ]);
        $content = json_decode($response->content(), true);
        $response->assertOk();
        $this->assertEquals('操作成功', $content['message']);
        $response->assertStatus(200);
        $res = BackendTask::query()->where(['id' => $content['data']['id']])->exists();
        $this->assertTrue($res);
        BackendTask::query()->where(['id' => $content['data']['id']])->delete();
        // 上传两行数据，这次箱子里面有三个商品
        $excelData[] = [
            [
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                '添加塑料袋',
                $commodity2->barCode,
                '1',
                '',
                '',
                '',
                '',
                '',
            ],
        ];
        $excelData[] = [
            [
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                '添加塑料袋',
                $commodity3->barCode,
                '1',
                '',
                '',
                '',
                '',
                '',
            ],
        ];
        $this->createSpeciallyExcel(
            $filePath,
            [
                $headers,
            ],
            $excelData,
        );
        // 提交一下看下数据
        $response = $this->postJson($url, [
            'type' => 'bill_to_third',
            'file' => new UploadedFile($filePath, $this->fileName),
        ]);
        $content = json_decode($response->content(), true);
        $response->assertOk();
        $this->assertEquals('操作成功', $content['message']);
        $response->assertStatus(200);
        $res = BackendTask::query()->where(['id' => $content['data']['id']])->exists();
        $this->assertTrue($res);
        BackendTask::query()->where(['id' => $content['data']['id']])->delete();

        // 在继续传入一个新的订单，看下是否成功创建了两个订单，第二个订单里面一个商品
        $excelData[] = [
            '336736973',
            '',
            'IL1',
            'Julie Tatom',
            '9365542308',
            '',
            '210 Main St.',
            '',
            'Tenaha',
            'TX',
            '75974',
            'US',
            '添加塑料袋',
            $commodity1->barCode,
            '1',
            'UPS_GRD',
            '',
            '',
            '',
            ''
        ];
        $this->createSpeciallyExcel(
            $filePath,
            [
                $headers,
            ],
            $excelData,
        );
        // 提交一下看下数据
        $response = $this->postJson($url, [
            'type' => 'bill_to_third',
            'file' => new UploadedFile($filePath, $this->fileName),
        ]);
        $content = json_decode($response->content(), true);
        $response->assertOk();
        $this->assertEquals('操作成功', $content['message']);
        $response->assertStatus(200);
        $res = BackendTask::query()->where(['id' => $content['data']['id']])->exists();
        $this->assertTrue($res);
        // 拿取最近创建的两个订单， 商品数量是否正常
        $bulkOrders = BulkOutboundOrder::query()->orderByDesc('id')->limit(2)->get();
        if (empty($bulkOrders)) {
            // 进行一个报错
            $this->fail();
        }

        foreach ($bulkOrders as $order) {
            // 创建了两个订单，不太好分别对应的订单， 那么这里根据商品数量来区分
            $itemCount = $order->deliveries[0]->boxes[0]->items->count();
            if ($itemCount == 1) {
                // 这是一个产品的订单
                $item = $order->deliveries[0]->boxes[0]->items[0];
                $this->assertEquals($commodity1->barCode, $item->commodity->barCode);
            } elseif ($itemCount == 3) {
                $items = $order->deliveries[0]->boxes[0]->items;
                foreach ($items as $item) {
                    $this->assertTrue(in_array($item->commodity->barCode, [
                        $commodity1->barCode,
                        $commodity2->barCode,
                        $commodity3->barCode
                    ]));
                }
            } else {
                $this->fail();
            }
        }
    }
}
