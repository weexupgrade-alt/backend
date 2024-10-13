<?php

namespace Tests\Unit\Services\ExcelReader;

use App\BackendTask;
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
                'barCode' => 'BARCODE001',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'BARCODE002',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'BARCODE003',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'BARCODE004',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'BARCODE005',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'BARCODE006',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'BARCODE007',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'BARCODE008',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'BARCODE009',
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
            route('home.outbound-orders.batch-store'),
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
                'message' => '操作成功'
            ]
        );
        $responseArray = json_decode($response->content(), true);
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
        $this->assertTrue($res);
    }

    /**
     * 测试 transfer 批量创建「仓库不存在」
     * @test
     * @group Unit/Services
     */
    public function testTransferImportWarehouseNotFound()
    {
        $response = $this->signIn($this->user)->post(
            route('home.outbound-orders.batch-store'),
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
            route('home.outbound-orders.batch-store'),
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
            route('home.outbound-orders.batch-store'),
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
                'message' => '条码为「BARCODE009」的产品已禁用, 请检查后重新上传'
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
            route('home.outbound-orders.batch-store'),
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
                'message' => '条码为「BARCODE001」的数量无效, 请检查后重新上传'
            ]
        );
    }

    public function testTransferImportNewBarcodeError()
    {
        $response = $this->signIn($this->user)->post(
            route('home.outbound-orders.batch-store'),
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
                'message' => '条码为「BARCODE001」的新条码无效, 格式为【条码*数量,多条码用英文逗号区分】，请参考模板重新上传'
            ]
        );
    }
}
