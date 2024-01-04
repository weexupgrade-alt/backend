<?php

namespace Tests\Unit\Services\ExcelReader;

use App\BulkCommodity;
use App\BulkOutboundOrderDeliveryBox;
use App\OutboundOrder;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Http\UploadedFile;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

class BulkOutboundOrderCustomerLabelReaderTest extends FeatureTestCase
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
        factory(BulkCommodity::class)->createMany([
            [
                'user_id' => $user->id,
                'barCode' => 'rem',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'et',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'ea',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'blanditiis',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'aliquam',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'mollitia',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'aut',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'fuga',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'fuga1',
                'state' => 'disabled',
            ]
        ]);
    }

    /**
     * 测试 custom-label 批量创建「成功」
     * @test
     * @group Unit/Services
     */
    public function testCustomLabelImportSuccess()
    {
        $response = $this->signIn($this->user)->post(
            route('bulk.outbound-orders.batch-store'),
            [
                'type' => 'customer_label',
                'file' => new UploadedFile(
                    'tests/Unit/Services/ExcelReader/resources/CustomLabel大宗订单导入-成功.xlsx',
                    'CustomLabel大宗订单导入-成功.xlsx'
                )
            ]
        );

        $response->assertStatus(200);
        $response->assertJsonFragment(
            [
                'message' => '成功上传8条订单信息'
            ]
        );
    }

    /**
     * 不填写包材，应当导入失败
     */
    public function testCustomLabelImportSuccessWithoutMaterial()
    {
        $response = $this->signIn($this->user)->post(
            route('bulk.outbound-orders.batch-store'),
            [
                'type' => 'customer_label',
                'file' => new UploadedFile(
                    'tests/Unit/Services/ExcelReader/resources/CustomLabel大宗订单导入-包材为空.xlsx',
                    'CustomLabel大宗订单导入.xlsx'
                )
            ]
        );
        $response->assertStatus(422);
        $message = $response->json('message');
        $this->assertStringContainsString('是否添加包材必填', $message);
    }

    /**
     * 填写错误的包材，应当导入失败
     */
    public function testCustomLabelImportSuccessWithErrorMaterial()
    {
        $response = $this->signIn($this->user)->post(
            route('bulk.outbound-orders.batch-store'),
            [
                'type' => 'customer_label',
                'file' => new UploadedFile(
                    'tests/Unit/Services/ExcelReader/resources/CustomLabel大宗订单导入-包材错误.xlsx',
                    'CustomLabel大宗订单导入.xlsx'
                )
            ]
        );
        $response->assertStatus(422);
        $message = $response->json('message');
        $this->assertStringContainsString('是否添加包材填写错误', $message);
    }

    /**
     * 包材填写正确，应当导入成功
     */
    public function testCustomLabelImportSuccessWithMaterial()
    {
        $response = $this->signIn($this->user)->post(
            route('bulk.outbound-orders.batch-store'),
            [
                'type' => 'customer_label',
                'file' => new UploadedFile(
                    'tests/Unit/Services/ExcelReader/resources/CustomLabel大宗订单导入-包材正确.xlsx',
                    'CustomLabel大宗订单导入.xlsx'
                )
            ]
        );
        $response->assertStatus(200);
        $response->assertJsonFragment(
            [
                'message' => '成功上传1条订单信息'
            ]
        );
        $box = BulkOutboundOrderDeliveryBox::latest('id')->first();
        $this->assertEquals($box->package_type, OutboundOrder::PACKAGE_TYPE_PLASTIC);
    }
}
