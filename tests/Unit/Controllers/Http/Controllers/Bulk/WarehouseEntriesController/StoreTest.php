<?php

namespace Http\Controllers\Bulk\WarehouseEntriesController;

use App\BulkCommodity;
use App\BulkWarehouseEntry;
use App\Commodity;
use App\User;
use App\WarehouseEntry;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;
use Tests\Traits\SignIn;

class StoreTest extends TestCase
{
    // 重置数据
    use DatabaseTransactions;
    // 方便登陆
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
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
            ]);
        });
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }

        $this->artisan('migrate');
    }

    /**
     * @test
     * 测试批量创建入库单 item_count 写入是否正常
     * @group test-bulk-warehouse-entry-batch-store-item-count-ok
     * @group zpc-test-231227
     */
//    public function testBulkWarehouseEntryBatchStoreItemCountOk(): void
//    {
//        $user = User::query()->find(80000);
//        $url = route('bulk.warehouse-entries.batch-store');
//        // 整理一下数据
//        $commodity1 = factory(BulkCommodity::class)->create([
//            'user_id' => 80000,
//        ]);
//        $commodity2 = factory(BulkCommodity::class)->create([
//            'user_id' => 80000,
//        ]);
//        // 整理导入的xlsx文件
//        $fileName = 'batch-warehouse-entry.xlsx';
//        $filePath = storage_path($fileName);
//        // 创建一个空文件
//        file_put_contents($filePath, '');
//        // 创建excel文件
//        $headers = [
//            '运单号',
//            '仓库代码',
//            '是否至美通承运',
//            '发货类型',
//            '备注',
//            'SKU',
//            '数量',
//            '箱号',
//        ];
//        $data = [
//            $headers,
//            [
//                'zxczxc',
//                'IL1',
//                '否',
//                '快递',
//                '',
//                $commodity1->SKU,
//                5,
//                'box1'
//            ],
//            [
//                '',
//                '',
//                '',
//                '',
//                '',
//                $commodity2->SKU,
//                5,
//                'box2'
//            ]
//        ];
//        // 创建xlsx文件类，准备进行数据写入
//        $excelContentTemp = new class ($headers) implements FromCollection, WithTitle {
//            private $headers;
//
//            public function __construct($headers)
//            {
//                $this->headers = [$headers];
//            }
//
//            public function collection()
//            {
//                return collect(
//                    $this->headers,
//                );
//            }
//
//            public function title(): string
//            {
//                return '模板说明页';
//            }
//        };
//        $excelContent = new class ($data) implements FromCollection, WithTitle {
//            private $data;
//
//            public function __construct($data)
//            {
//                $this->data = $data;
//            }
//
//            public function collection()
//            {
//                return collect(
//                    $this->data,
//                );
//            }
//
//            public function title(): string
//            {
//                return '实际填写上传页';
//            }
//        };
//
//        // 生成不同的 sheet
//        $excelSheet = new class ($excelContent, $excelContentTemp) implements WithMultipleSheets {
//            use Exportable;
//
//            private $excelCount;
//            private $excelCountTemp;
//
//            public function __construct($excelCount, $excelCountTemp)
//            {
//                $this->excelCount = $excelCount;
//                $this->excelCountTemp = $excelCountTemp;
//            }
//
//            // 指定两个 sheet
//            public function sheets(): array
//            {
//                $sheet = [];
//                $sheet[] = $this->excelCountTemp;
//                $sheet[] = $this->excelCount;
//                return $sheet;
//            }
//        };
//
//        // 创建excel文件
//        Excel::store($excelSheet, $filePath);
//
//        $response = $this->signIn($user)->postJson($url, [
//            'file' => new UploadedFile($filePath, $fileName),
//        ]);
//        $content = json_decode($response->content(), true);
//        $response->assertOk();
//        // 拿取订单出来看下
//        $entry = BulkWarehouseEntry::query()->where('user_id', 80000)->orderByDesc('id')->first();
//        // 断言一下数量
//        $this->assertEquals(10, $entry->item_count);
//    }

    /**
     * @test
     * 先测试一个普通的创建入库单主要看下 item_count 写入是否正常
     * @group test-bulk-warehouse-entry-store-item-count-ok
     * @group zpc-test-231227
     */
    public function testBulkWarehouseEntryStoreItemCountOk(): void
    {
        $user = User::query()->find(80000);
        $url = route('bulk.warehouse-entries.store');
        // 整理一下数据
        $commodity1 = factory(BulkCommodity::class)->create([
            'user_id' => 80000,
        ]);
        $commodity2 = factory(BulkCommodity::class)->create([
            'user_id' => 80000,
        ]);

        // 整理请求数据
        $request = [
            'data' => [
                'isOfficialShipper' => false,
                'entryType' => 'express',
                'trackingNumber' => 'zxczxc',
                'commercialInvoiceUrl' => null,
                'packingListUrl' => null,
                'customsFileUrl' => null,
                'boxes' => [
                    [
                        'box_id' => 1,
                        'items' => [
                            [
                                'id' => $commodity1->id,
                                'count' => 2,
                            ]
                        ]
                    ],
                    [
                        'box_id' => 2,
                        'items' => [
                            [
                                'id' => $commodity2->id,
                                'count' => 3,
                            ]
                        ]
                    ]
                ],
            ],
        ];
        $response = $this->signIn($user)->post($url, $request);
        $response->assertOk();
        // 看下头程单 item_count 数量是否正确
        $entry = BulkWarehouseEntry::query()->where('user_id', 80000)->orderByDesc('id')->first();
        $this->assertEquals(5, $entry->item_count);

        // 好，创建没问题， item_count 成功写入，那么试一下修改，修改头程单的时候，item_count 是否会自动更新
        $url = '/bulk-service/warehouse-entries/' . $entry->id;
        // 整理修改数据
        $request = [
            'data' => [
                'isOfficialShipper' => false,
                'entryType' => 'express',
                'trackingNumber' => 'zxczxc',
                'commercialInvoiceUrl' => null,
                'packingListUrl' => null,
                'customsFileUrl' => null,
                'boxes' => [
                    [
                        'box_id' => 1,
                        'items' => [
                            [
                                'id' => $commodity1->id,
                                'count' => 12,
                            ]
                        ]
                    ],
                    [
                        'box_id' => 2,
                        'items' => [
                            [
                                'id' => $commodity2->id,
                                'count' => 13,
                            ]
                        ]
                    ]
                ],
            ],
        ];
        $response = $this->signIn($user)->patch($url, $request);
        $response->assertOk();
        $entry->refresh();
        // 验证下数据准确性
        $this->assertEquals(25, $entry->item_count);
    }
}
