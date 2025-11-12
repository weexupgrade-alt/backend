<?php

namespace Tests\Commands\Ones;

use App\Commodity;
use App\Console\Commands\Ones\ReleaseEmptyStorage;
use App\InventoryLog;
use App\User;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use App\WarehouseStorageHistory;
use Tests\old\FeatureTestCase;

// @codingStandardsIgnoreStart
class ReleaseEmptyStorageCommandTest extends FeatureTestCase
{
    private User $user;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\TestingSeeder::class);
        $user = User::query()->first();
        $user->balance = 100;
        $user->credit = 100;
        $user->save();
        $this->user = $user;
        $this->mockUserPanel($user->getAttributes());
    }

    /**
     * 测试命令基本功能 - 仅检查模式
     */
    public function testCheckOnlyMode(): void
    {
        // 执行命令（不使用--save参数）
        $this->artisan(ReleaseEmptyStorage::class)
            ->expectsOutput('开始检查空储位...')
            ->expectsOutput('模式: 仅检查')
            ->expectsOutput('检查完成!')
            ->assertExitCode(0);
    }


    /**
     * 测试命令能够实际释放空储位
     */
    public function testActuallyReleaseEmptyStorage(): void
    {
        // 创建一个空储位
        $emptyStorage = factory(WarehouseStorage::class)->create([
            'is_transport' => false,
            'commodity_id' => 456,
            'container_id' => '789012',  // 使用数字形式的字符串
            'storage_area' => 'stack',
            'warehouse_id' => 1,
        ]);

        WarehouseStorageHistory::create([
            'user_id' => $this->user->id,
            'type' => WarehouseStorage::TYPE_BOX,
            'source' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            'container_id' => $emptyStorage->id,
            'released_at' => null,
            'held_at' => now(),
        ]);

        // 验证储位确实为空（没有storageCommodity记录）
        $this->assertEquals(0, $emptyStorage->getTotalMountedCountAttribute());

        // 执行命令（释放模式）
        $this->artisan(ReleaseEmptyStorage::class, ['--save' => true])
            ->expectsOutput('开始检查空储位...')
            ->expectsOutput('模式: 实际释放')
            ->expectsOutput('检查完成!')
            ->expectsOutput('发现空储位数量: 1')
            ->assertExitCode(0);

        $this->assertNull($emptyStorage->refresh()->commodity_id);
        $this->assertNull($emptyStorage->user_id);
    }

    /**
     * 测试命令不会处理非空储位
     */
    public function testIgnoreNonEmptyStorage(): void
    {
        // 先创建一个商品
        $commodity = factory(Commodity::class)->create([
            'id' => 789,
            'user_id' => $this->user->id,
        ]);

        // 创建一个有库存的储位
        $nonEmptyStorage = factory(WarehouseStorage::class)->create([
            'is_transport' => false,
            'commodity_id' => $commodity->id,
            'container_id' => '345678',  // 使用数字形式的字符串
            'storage_area' => 'rack',
            'warehouse_id' => 1,
        ]);

        // 为这个储位创建库存记录
        factory(WarehouseStorageBoxCommodity::class)->create([
            'storage_area' => 'rack',
            'container_id' => $nonEmptyStorage->container_id,  // 使用字符串container_id进行关联
            'mounted_count' => 10,
            'warehouse_id' => 1,
            'commodity_id' => $commodity->id,
            'count' => 10,
            'user_id' => $this->user->id,
            'box_id' => 1,
            'storage_batch_id' => 1,
        ]);

        // 验证储位不为空
        $this->assertEquals(10, $nonEmptyStorage->getTotalMountedCountAttribute());

        $this->artisan(ReleaseEmptyStorage::class, ['--save' => true])
            ->expectsOutput('开始检查空储位...')
            ->expectsOutput('模式: 实际释放')
            ->expectsOutput('检查完成!')
            ->expectsOutput('发现空储位数量: 0')  // 应该找不到空储位
            ->expectsOutput('成功释放数量: 0')
            ->assertExitCode(0);

        // 验证非空储位的commodity_id未被清空
        $nonEmptyStorage->refresh();
        $this->assertEquals($commodity->id, $nonEmptyStorage->commodity_id);
    }

    /**
     * 测试命令会过滤转运储位
     */
    public function testFilterTransportStorage(): void
    {
        // 创建转运储位（应该被过滤掉）
        factory(WarehouseStorage::class)->create([
            'is_transport' => true,
            'commodity_id' => 999,
            'container_id' => '111111',
        ]);

        // 创建无商品储位（应该被过滤掉）
        factory(WarehouseStorage::class)->create([
            'is_transport' => false,
            'commodity_id' => null,
            'container_id' => '222222',
        ]);

        // 执行命令
        $this->artisan(ReleaseEmptyStorage::class)
            ->expectsOutput('开始检查空储位...')
            ->expectsOutput('发现空储位数量: 0')
            ->assertExitCode(0);
    }
}
// @codingStandardsIgnoreEnd
