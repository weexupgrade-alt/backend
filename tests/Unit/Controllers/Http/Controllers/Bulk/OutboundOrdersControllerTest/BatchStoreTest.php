<?php

namespace Http\Controllers\Bulk\OutboundOrdersControllerTest;

use App\BulkCommodity;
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
    }

    /**
     * 测试三方面单上传，批量上传，一个箱子可以容纳多个商品的测试
     * @test
     * @group test-bulk-outbound-order-batch-storage-customer-label-ok
     */
    public function testCustomerLabel()
    {
        // 创建商品数据
        $commodity1 = factory(BulkCommodity::class)->create([
            'barCode' => 'test1',
            'user_id' => 80000,
        ]);
        $commodity2 = factory(BulkCommodity::class)->create([
            'barCode' => 'test2',
            'user_id' => 80000,
        ]);
        $commodity3 = factory(BulkCommodity::class)->create([
            'barCode' => 'test3',
            'user_id' => 80000,
        ]);

        // 处理登陆信息
        $user = User::query()->find(80000);
        $this->signIn($user);

        // 创建一个xlsx文件路径，
        $fileName = 'customer_label_test.xlsx';
        $filePath = storage_path($fileName);
        // 创建一个空文件
        file_put_contents($filePath, '');
        // 创建xlsx文件类，准备进行数据写入
        $excelContentTemp = new class implements FromCollection, WithTitle {
            public function collection()
            {
                return collect([
                    [
                        '运单号',
                        '仓库代码',
                        '产品条码',
                        '数量',
                        '参考号',
                    ],
                ]);
            }

            public function title(): string
            {
                return '模板说明页';
            }
        };
        $excelContent = new class implements FromCollection, WithTitle {
            public function collection()
            {
                return collect([
                    [
                        '运单号',
                        '仓库代码',
                        '产品条码',
                        '数量',
                        '参考号',
                    ],
                    [
                        'abc1',
                        'IL1',
                        'test1',
                        '1',
                        'cankao1',
                    ],
                    [
                        'abc1',
                        'IL1',
                        'test2',
                        '2',
                        'cankao1',
                    ],
                    [
                        'abc3',
                        'IL1',
                        'test3',
                        '3',
                        'cankao3',
                    ],
                ]);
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

        // 执行测试赛
        $url = route('bulk.outbound-orders.batch-store');
        $response = $this->postJson($url, [
            'type' => 'customer_label',
            'file' => new UploadedFile($filePath, $fileName),
        ]);
        $content = json_decode($response->content(), true);
        $response->assertOk();
        print_r($content);
    }
}
