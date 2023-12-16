<?php

namespace Tests\Unit\Services\ExcelReader;

use App\BulkCommodity;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Http\UploadedFile;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

class BulkOutboundOrderTransferReaderTest extends FeatureTestCase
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
     * 测试 transfer 批量创建「成功」
     * @test
     * @group Unit/Services
     */
    public function testTransferImportSuccess()
    {
        $response = $this->signIn($this->user)->post(
            route('bulk.outbound-orders.batch-store'),
            [
                'type' => 'transfer',
                'file' => new UploadedFile(
                    'tests/Unit/Services/ExcelReader/resources/Transfer大宗订单导入-成功.xlsx',
                    'Transfer大宗订单导入-成功.xlsx'
                )
            ]
        );

        $response->assertStatus(200);
        $response->assertJsonFragment(
            [
                'message' => '成功上传2条订单信息'
            ]
        );

        // 断言新条码写入了新表，那么应该有17条数据
        $this->assertDatabaseCount('bulk_outbound_order_delivery_item_new_barcodes', 17);
    }

    /**
     * 测试 transfer 批量创建「仓库不存在」
     * @test
     * @group Unit/Services
     */
    public function testTransferImportWarehouseNotFound()
    {
        $response = $this->signIn($this->user)->post(
            route('bulk.outbound-orders.batch-store'),
            [
                'type' => 'transfer',
                'file' => new UploadedFile(
                    'tests/Unit/Services/ExcelReader/resources/Transfer大宗订单导入-仓库不存在.xlsx',
                    'Transfer大宗订单导入-仓库不存在.xlsx'
                )
            ]
        );

        $response->assertStatus(422);
        $response->assertJsonFragment(
            [
                'message' => '代码为「IL2」的仓库不存在, 请检查后重新上传'
            ]
        );
    }

    /**
     * 测试 transfer 批量创建「产品不存在」
     * @test
     * @group Unit/Services
     */
    public function testTransferImportCommodityNotFound()
    {
        $response = $this->signIn($this->user)->post(
            route('bulk.outbound-orders.batch-store'),
            [
                'type' => 'transfer',
                'file' => new UploadedFile(
                    'tests/Unit/Services/ExcelReader/resources/Transfer大宗订单导入-产品不存在.xlsx',
                    'Transfer大宗订单导入-产品不存在.xlsx'
                )
            ]
        );

        $response->assertStatus(422);
        $response->assertJsonFragment(
            [
                'message' => '条码为「et1」的产品不存在, 请检查后重新上传'
            ]
        );
    }

    /**
     * 测试 transfer 批量创建「产品已禁用」
     * @test
     * @group Unit/Services
     */
    public function testTransferImportCommodityDisabled()
    {
        $response = $this->signIn($this->user)->post(
            route('bulk.outbound-orders.batch-store'),
            [
                'type' => 'transfer',
                'file' => new UploadedFile(
                    'tests/Unit/Services/ExcelReader/resources/Transfer大宗订单导入-产品已禁用.xlsx',
                    'Transfer大宗订单导入-产品已禁用.xlsx'
                )
            ]
        );

        $response->assertStatus(422);
        $response->assertJsonFragment(
            [
                'message' => '条码为「fuga1」的产品已禁用, 请检查后重新上传'
            ]
        );
    }

    /**
     * 测试 transfer 批量创建「产品数量无效」
     * @test
     * @group Unit/Services
     */
    public function testTransferImportCountInvalid()
    {
        $response = $this->signIn($this->user)->post(
            route('bulk.outbound-orders.batch-store'),
            [
                'type' => 'transfer',
                'file' => new UploadedFile(
                    'tests/Unit/Services/ExcelReader/resources/Transfer大宗订单导入-数量无效.xlsx',
                    'Transfer大宗订单导入-数量无效.xlsx'
                )
            ]
        );

        $response->assertStatus(422);
        $response->assertJsonFragment(
            [
                'message' => '条码为「et」的数量无效, 请检查后重新上传'
            ]
        );
    }

    public function testTransferImportNewBarcodeError()
    {
        $response = $this->signIn($this->user)->post(
            route('bulk.outbound-orders.batch-store'),
            [
                'type' => 'transfer',
                'file' => new UploadedFile(
                    'tests/Unit/Services/ExcelReader/resources/Transfer大宗订单导入-新条码数量不对.xlsx',
                    'Transfer大宗订单导入-新条码数量不对.xlsx'
                )
            ]
        );

        $response->assertStatus(422);
        $response->assertJsonFragment(
            [
                'message' => '条码为「et」的新条码无效, 格式为【条码*数量,多条码用英文逗号区分】，请参考模板重新上传'
            ]
        );
    }
}
