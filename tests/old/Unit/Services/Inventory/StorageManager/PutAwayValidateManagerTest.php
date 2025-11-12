<?php

namespace Tests\old\Unit\Services\Inventory\StorageManager;

use App\AdminUser;
use App\Services\Business\Inventory\StorageManager\PutAwayValidateManager;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Foundation\Testing\WithFaker;
use Mockery\MockInterface;
use Tests\old\FeatureTestCase;

class PutAwayValidateManagerTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $this->mock(AuthFactory::class, function (MockInterface $mock) {
            $mock->shouldReceive('guard')->withAnyArgs()->andReturn($mock);
            $mock->shouldReceive('user')->withAnyArgs()->andReturn(AdminUser::find(1));
        });
    }


    public function testValidateFirstPutAwayRackWhileCouldNotFindCommodity()
    {
        $manage = new PutAwayValidateManager([], 1, false);

        $validataClass = $this->getPrivateValue($manage, 'validateClass');
        $this->setPrivateValue($validataClass, 'isFirstPut', true);
        $this->setPrivateValue($validataClass, 'storageArea', Warehouse::AREA_RACK);
        $this->setPrivateValue($validataClass, 'commodityId', 1);
        $this->setPrivateValue($validataClass, 'count', 1);
        $this->setPrivateValue($validataClass, 'maxcount', 1);
        // 断言调用 validateFirstPutAwayRack 会抛出一个异常
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('找不到：1的商品,请确认商品存在或是否有权限');
        $validataClass->validateFirstPutAwayRack();
    }
}
