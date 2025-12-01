<?php

namespace Tests\old\Unit\Services\ExcelReader;

use App\BackendTask;
use App\Commodity;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Http\UploadedFile;
use Tests\old\FeatureTestCase;
use Tests\old\Traits\SignIn;

// @codingStandardsIgnoreStart
class TransferReaderTest extends FeatureTestCase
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
     * @group v2excel
     */
    public function testTransferImportSuccess()
    {
        $response = $this->signIn($this->user)->post(
            route('home.outbound-orders.batch-store'),
            [
                'type' => 'transfer',
                'file' => new UploadedFile(
                    'tests/old/Unit/Services/ExcelReader/resources/Transfer大宗订单导入-成功.xlsx',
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
}

// @codingStandardsIgnoreEnd
