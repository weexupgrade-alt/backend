<?php

namespace Tests\Api\SfExpress;

use App\Commodity;
use App\Models\SfExpress\SfCommodity;
use App\Models\SfExpress\SfUser;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

class TestControllerTest extends FeatureTestCase
{
    use WithFaker;

    private string $companyCode;
    private SfUser $sfUser;

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $this->seed(TestingSeeder::class);
        $this->seed(TestingSeeder::class);
        // 设置测试用户ID
        config(['sf_express.test.user_id' => 80000]);
        $this->companyCode = 'ZMT';
        $sfUser = factory(SfUser::class)->create([
            'user_id'        => 80000,
            'transaction_id' => SfTools::makeUniqueTransactionId(),
            'company_code'   => $this->companyCode,
            'vendor_code'    => $this->companyCode,
            'vendor_name'    => $this->companyCode,
            'active'         => true,
        ]);
        $this->sfUser = $sfUser;
    }

    /**
     * @group SfExpress
     * test sf.make-sign
     */
    public function testInventoryListParamMissing()
    {
        $response = $this->post(route('sf.make-sign'));
        $response->assertStatus(200);
        // @codingStandardsIgnoreLine
        $response->assertSee('系统异常');
        // @codingStandardsIgnoreEnd
        $response->assertSee('UPLOAD_ITEM_SERVICE');
        $response->assertSee('ERR');
    }
    /**
     * @group SfExpress
     * test sf.test-clean
     */
    public function testInventoryList()
    {
        $response = $this->post(route('sf.test-clean'), [
            'logistics_interface' => 123123
        ]);
        $response->assertStatus(200);
    }
}
