<?php

namespace Tests\Api\SfExpress;

use App\Http\Controllers\Api\SfExpress\SfExpressController;
use App\Models\SfExpress\SfUser;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

class UsersControllerTest extends FeatureTestCase
{
    use WithFaker;

    private string $api;

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $this->seed(TestingSeeder::class);
        // 设置货主下发接口路由
        $this->api = 'sf.users-store';
        config(['sf_express.test.user_id' => 80000]);
    }

    /**
     * @group SfExpress
     * 货主下发接口 - 字段验证失败 operatorType 类型错误
     */
    public function testUsersStoreFieldValidateFail()
    {
        $params = [
            'companyCode'   => 'SCCTEST3',
            'warehouseCode' => 'SCCTEST3',
            'operatorType'  => 'SCCTEST3',
        ];
        $response = $this->post(route($this->api), $params);
        $response->assertStatus(200);
        $response->assertJson([
            'result' => false,
            'code' => '2',
            'data' => [],
            'message' => 'Operation type must be either create or delete'
        ]);
    }

    /**
     * @group SfExpress
     * 货主下发接口 - 仓库编码不存在
     */
    public function testUsersStoreFieldValidateFail2()
    {
        $params = [
            'companyCode'   => 'SCCTEST3',
            'warehouseCode' => 'SCCTEST3',
            'operatorType'  => 'create',
        ];
        $response = $this->post(route($this->api), $params);
        $response->assertStatus(200);
        $response->assertJson([
            'result' => false,
            'code' => '2',
            'data' => [],
            'message' => 'No mapped warehouse code for: SCCTEST3'
        ]);
    }

    /**
     * @group SfExpress
     * 货主下发接口 - 新增货主
     */
    public function testUsersStoreCreate()
    {
        $params = [
            'companyCode'   => 'SCCTEST',
            'warehouseCode' => array_key_first(SfTools::$warehouseCodeMap),
            'operatorType'  => 'create',
        ];

        $response = $this->post(route($this->api), $params);
        $response->assertStatus(200);
        $response->assertJson([
            'result' => true,
            'code' => '1',
            'data' => [],
            'message' => ''
        ]);
        // 查询数据库断言是否存在
        $sfUser = SfUser::query()->where([
                'user_id'       => config('sf_express.test.user_id'),
                'company_code'   => $params['companyCode'],
            ])->exists();
        $this->assertTrue($sfUser);
    }

    /**
     * @group SfExpress
     * 货主下发接口 - 删除货主 指定仓库编码
     */
    public function testUsersStoreDelete()
    {
        SfUser::query()->create(
            [
                'user_id'       => config('sf_express.test.user_id'),
                'company_code'   => 'SCCTEST',
                'warehouse_code' => [array_key_first(SfTools::$warehouseCodeMap)],
            ]
        );
        $params = [
            'companyCode'   => 'SCCTEST',
            'warehouseCode' => array_key_first(SfTools::$warehouseCodeMap),
            'operatorType'  => 'delete',
        ];
        $response = $this->post(route($this->api), $params);
        $response->assertStatus(200);
        $response->assertJson([
            'result' => true,
            'code' => '1',
            'data' => [],
            'message' =>  ''
        ]);
        $sfUser = SfUser::query()->where([
            'user_id'       => config('sf_express.test.user_id'),
            'company_code'   => $params['companyCode'],
        ])->first();
        // $sfUser 应该是仓库编码为空数组
        $this->assertEmpty($sfUser->warehouse_code);
    }
}
