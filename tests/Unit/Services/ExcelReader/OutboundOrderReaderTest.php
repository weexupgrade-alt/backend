<?php

namespace Tests\Unit\Services\ExcelReader;

use App\BackendTask;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Models\WarehouseShippingChannel;
use App\OutboundOrder;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Http\UploadedFile;
use Tests\FeatureTestCase;
use Tests\Traits\MockData;
use Tests\Traits\SignIn;
use Vtiful\Kernel\Excel;

class OutboundOrderReaderTest extends FeatureTestCase
{
    use SignIn;
    use WithFaker;
    use MockData;

    private $user = null;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        factory(Warehouse::class)->create([
            'code' => 'CA1'
        ]);
        $user = User::query()->first();
        $user->email_verify = 1;
        $user->confirmed_clause = true;
        $user->save();
        $this->user = $user;
        factory(Commodity::class)->createMany([
            [
                'user_id' => $user->id,
                'SKU' => '88888',
                'barCode' => 'BARCODE001',
                'state' => 'enabled',
            ]
        ]);

        factory(WarehouseShippingChannel::class)->create(['warehouse_id' => 1, 'channel_key' => 'ZIPTO_EXP']);
        factory(WarehouseShippingChannel::class)->create(['warehouse_id' => 1, 'channel_key' => 'POST_CAD']);
    }

    /**
     * @test
     * @group Unit/Services
     * @group task-import
     * @group v2excel2
     * 检查 Vtiful\Kernel\Excel 是否可用
     */
    public function testOutboundOrdersImport()
    {
        if (!extension_loaded('xlswriter')) {
            // xlswriter 扩展未加载 不正确 报错
            $this->fail("xlswriter 扩展未加载");
        }

        try {
            // 测试 Excel 创建功能
            $excel = new Excel([
                'path' => __DIR__,
            ]);
            $excelFile = $excel->fileName('test.xlsx');
            $testExcel = $excelFile->header(['ID', 'Name'])
                ->data([[1, 'Test']])
                ->output();
            // 功能没问题
            $this->assertTrue(file_exists($testExcel));

            // 测试读取
            $config   = ['path' => './tests'];
            $excel    = new Excel($config);
            $filePath = $excel->fileName('tutorial.xlsx')
                ->header(['Item', 'Cost'])
                ->output();

            $data = $excel->openFile('tutorial.xlsx')
                ->openSheet()
                ->getSheetData();

            $this->assertNotEmpty($data);
        } catch (\Exception $e) {
            $this->fail("Excel 创建失败: " . $e->getMessage());
        }
    }

    /**
     * 在渠道不支持签收的情况下，填写签收字段将被忽略
     * @test
     * @group Unit/Services
     * @group task-import
     * @group v2excel
     */
    public function testOutboundOrdersImportFillSigconWithInvaildShippingChannel()
    {
        $response = $this->signIn($this->user)->post(
            route('home.outbound-orders.batch-store'),
            [
                'type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
                'file' => new UploadedFile(
                    'tests/Unit/Services/ExcelReader/resources/出库单批量导入模板-渠道不支持签收.xlsx',
                    '出库单批量导入模板-渠道不支持签收.xlsx'
                )
            ]
        );
        $response->assertStatus(200);
        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
        $this->assertTrue($res);
    }

    /**
     * 支持签收的渠道，在是否签收填写了是
     * @test
     * @group Unit/Services
     * @group v2excel
     */
    public function testOutboundOrdersImportIsSigconTrue()
    {
        $response = $this->signIn($this->user)->post(
            route('home.outbound-orders.batch-store'),
            [
                'type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
                'file' => new UploadedFile(
                    'tests/Unit/Services/ExcelReader/resources/出库单批量导入模板-是否签收填是.xlsx',
                    '出库单批量导入模板-是否签收填是.xlsx'
                )
            ]
        );
        $response->assertStatus(200);
        $response->assertJsonFragment(
            [
                'message' => '操作成功'
            ]
        );
        $responseArray = json_decode($response->content(), true);
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
        $this->assertTrue($res);
    }

    /**
     * 支持签收的渠道，在是否签收填写了否
     * @test
     * @group Unit/Services
     * @group v2excel
     */
    public function testOutboundOrderImportIsSigconFalse()
    {
        $response = $this->signIn($this->user)->post(
            route('home.outbound-orders.batch-store'),
            [
                'type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
                'file' => new UploadedFile(
                    'tests/Unit/Services/ExcelReader/resources/出库单批量导入模板-是否签收填否.xlsx',
                    '出库单批量导入模板-是否签收填否.xlsx'
                )
            ]
        );
        $response->assertStatus(200);
        $response->assertJsonFragment(
            [
                'message' => '操作成功'
            ]
        );
        $responseArray = json_decode($response->content(), true);
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
        $this->assertTrue($res);
    }

    /**
     * 支持签收的渠道，在是否签收留空，默认为否
     * @test
     * @group Unit/Services
     * @group task-import
     * @group v2excel
     */
    public function testOutboundOrderImportIsSigconEmpty()
    {
        $response = $this->signIn($this->user)->post(
            route('home.outbound-orders.batch-store'),
            [
                'type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
                'file' => new UploadedFile(
                    'tests/Unit/Services/ExcelReader/resources/出库单批量导入模板-是否签收留空.xlsx',
                    '出库单批量导入模板-是否签收留空.xlsx'
                )
            ]
        );
        $response->assertStatus(200);
        $response->assertJsonFragment(
            [
                'message' => '操作成功'
            ]
        );
        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
        $this->assertTrue($res);
    }


    /**
     * @return void
     * @group v2excel
     */
    public function testSetPackageType()
    {
        $reader = new \App\Services\Business\AsyncTask\ExcelReader\Service\Client\Outbound\OutboundOrderReader();
        // 断言会抛出异常
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("Line: 1 是否添加包材必填");
        $reader->setPackageType([], 1);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("Line: 1 是否添加包材填写错误");
        $reader->setPackageType([
            'package_type' => 'random'
        ], 1);

        $result = $reader->setPackageType([
            'package_type' => '仓库自选包材'
        ], 1);
        $this->assertEquals($result['package_type'], OutboundOrder::PACKAGE_TYPE_CUSTOM);
        $this->assertEquals($result['is_package'], true);

        $result = $reader->setPackageType([
            'package_type' => '添加塑料袋'
        ], 1);
        $this->assertEquals($result['package_type'], OutboundOrder::PACKAGE_TYPE_PLASTIC);
        $this->assertEquals($result['is_package'], true);

        $result = $reader->setPackageType([
            'package_type' => '添加气泡袋'
        ], 1);
        $this->assertEquals($result['package_type'], OutboundOrder::PACKAGE_TYPE_BUBBLE);
        $this->assertEquals($result['is_package'], true);

        $result = $reader->setPackageType([
            'package_type' => '添加纸箱'
        ], 1);
        $this->assertEquals($result['package_type'], OutboundOrder::PACKAGE_TYPE_BOX);
        $this->assertEquals($result['is_package'], true);

        $result = $reader->setPackageType([
            'package_type' => '不添加包材'
        ], 1);
        $this->assertEquals($result['package_type'], null);
        $this->assertEquals($result['is_package'], false);
    }

    /**
     * User: Yan
     * DateTime: 2024/12/20
     * @return void
     * @group v2excel
     */
    public function testPackageTypeValidWithMultiSKU()
    {
        $response = $this->signIn($this->user)->post(
            route('home.outbound-orders.batch-store'),
            [
                'type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
                'file' => new UploadedFile(
                    'tests/Unit/Services/ExcelReader/resources/出库单批量导入模板-一单多件只需填写首行包材.xlsx',
                    '出库单批量导入模板-一单多件只需填写首行包材.xlsx'
                )
            ]
        );
        $response->assertStatus(200);
        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
        $this->assertTrue($res);
    }
    /**
     * 批量创建小包出库 - 成功
     * @group OutboundOrders
     * @group task-import
     * @group v2excel
     */
    public function testBatchStoreSuccess()
    {
        $header = [
            '订单号',
            '仓库代码',
            '产品SKU',
            '数量',
            '店铺名',
            '收货邮编',
            '收货地址1',
            '收货地址2',
            '收货地址3',
            '收货人名称',
            '收货国家代码',
            '收货省州',
            '收货城市',
            '联系电话',
            '是否添加包材',
            '物流渠道',
            'SKU信息',
            '是否需要签名',
        ];
        $commodity = factory(Commodity::class)->create(['user_id' => $this->user->id]);
        $data = [
            $header,
            [
                $this->faker->word(),
                'IL1',
                $commodity->SKU,
                1,
                $this->faker->word(),
                '60632',
                '4101 W 42nd Pl, Chicago',
                '',
                '',
                'TEST NAME',
                'US',
                'IL',
                'Chicago',
                '1234567890',
                '不添加包材',
                'FedEx_GRD_LARGE',
                $this->faker->word(),
                false,
            ]
        ];
        $excel = $this->makeExcel($header, $data);

        // 绑定仓库对应渠道
        factory(WarehouseShippingChannel::class)->create(['warehouse_id' => 1, 'channel_key' => 'FedEx_GRD_LARGE']);
        $this->signIn($this->user)->postJson(
            route('home.outbound-orders.batch-store'),
            ['file' => new UploadedFile($excel, 'test.xlsx'), 'type' => 'outbound_order']
        )->assertStatus(200);
    }
}
