<?php

namespace Tests\Unit\Services\ExcelReader;

use App\Commodity;
use App\Exceptions\LogicException;
use App\OutboundOrder;
use App\Services\ExcelReader\OutboundOrderReader;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Http\UploadedFile;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

class OutboundOrderReaderTest extends FeatureTestCase
{
    use SignIn;
    use WithFaker;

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
    }

    /**
     * 在渠道不支持签收的情况下，填写签收字段将被忽略
     * @test
     * @group Unit/Services
     */
    public function testOutboundOrdersImportFillSigconWithInvaildShippingChannel()
    {
        $response = $this->signIn($this->user)->post(
            route('home.outbound-orders.batch-store'),
            [
                'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER,
                'file' => new UploadedFile(
                    'tests/Unit/Services/ExcelReader/resources/出库单批量导入模板-渠道不支持签收.xlsx',
                    '出库单批量导入模板-渠道不支持签收.xlsx'
                )
            ]
        );
        $response->assertStatus(200);
        $response->assertJsonFragment(
            [
                'message' => '成功上传1条订单信息'
            ]
        );

        $order =  OutboundOrder::where(['user_id' => $this->user->id])->first();
        $this->assertEquals(null, $order->shipping_channel_meta);
    }

    /**
     * 支持签收的渠道，在是否签收填写了是
     * @test
     * @group Unit/Services
     */
    public function testOutboundOrdersImportIsSigconTrue()
    {
        $response = $this->signIn($this->user)->post(
            route('home.outbound-orders.batch-store'),
            [
                'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER,
                'file' => new UploadedFile(
                    'tests/Unit/Services/ExcelReader/resources/出库单批量导入模板-是否签收填是.xlsx',
                    '出库单批量导入模板-是否签收填是.xlsx'
                )
            ]
        );
        $response->assertStatus(200);
        $response->assertJsonFragment(
            [
                'message' => '成功上传1条订单信息'
            ]
        );
        $order =  OutboundOrder::where(['user_id' => $this->user->id])->first();
        $this->assertEquals(['service' => 'SIGCON'], $order->shipping_channel_meta);
    }

    /**
     * 支持签收的渠道，在是否签收填写了否
     * @test
     * @group Unit/Services
     */
    public function testOutboundOrderImportIsSigconFalse()
    {
        $response = $this->signIn($this->user)->post(
            route('home.outbound-orders.batch-store'),
            [
                'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER,
                'file' => new UploadedFile(
                    'tests/Unit/Services/ExcelReader/resources/出库单批量导入模板-是否签收填否.xlsx',
                    '出库单批量导入模板-是否签收填否.xlsx'
                )
            ]
        );
        $response->assertStatus(200);
        $response->assertJsonFragment(
            [
                'message' => '成功上传1条订单信息'
            ]
        );
        $order =  OutboundOrder::where(['user_id' => $this->user->id])->first();
        $this->assertEquals(['service' => 'DELCON'], $order->shipping_channel_meta);
    }

    /**
     * 支持签收的渠道，在是否签收留空，默认为否
     * @test
     * @group Unit/Services
     */
    public function testOutboundOrderImportIsSigconEmpty()
    {
        $response = $this->signIn($this->user)->post(
            route('home.outbound-orders.batch-store'),
            [
                'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER,
                'file' => new UploadedFile(
                    'tests/Unit/Services/ExcelReader/resources/出库单批量导入模板-是否签收留空.xlsx',
                    '出库单批量导入模板-是否签收留空.xlsx'
                )
            ]
        );
        $response->assertStatus(200);
        $response->assertJsonFragment(
            [
                'message' => '成功上传1条订单信息'
            ]
        );
        $order =  OutboundOrder::where(['user_id' => $this->user->id])->first();
        $this->assertEquals(['service' => 'DELCON'], $order->shipping_channel_meta);
    }


    public function testSetPackageType()
    {
        $reader = new OutboundOrderReader();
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

    public function testPackageTypeValidWithMultiSKU()
    {
        $response = $this->signIn($this->user)->post(
            route('home.outbound-orders.batch-store'),
            [
                'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER,
                'file' => new UploadedFile(
                    'tests/Unit/Services/ExcelReader/resources/出库单批量导入模板-一单多件只需填写首行包材.xlsx',
                    '出库单批量导入模板-一单多件只需填写首行包材.xlsx'
                )
            ]
        );
        $response->assertStatus(200);
        $order =  OutboundOrder::where(['user_id' => $this->user->id])->first();
        $this->assertEquals(OutboundOrder::PACKAGE_TYPE_PLASTIC, $order->package_type);
    }
}
