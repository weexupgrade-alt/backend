<?php

namespace Tests\Feature\Console\Commands\Ones;

use App\Console\Commands\Ones\AddPrefixToRedisKey;
use App\Helper;
use Illuminate\Support\Facades\Redis;
use Tests\FeatureTestCase;

class AddPrefixToRedisKeyTest extends FeatureTestCase
{
    protected $testKeys = [];

    public function setUp(): void
    {
        parent::setUp();

        // 清理测试前可能存在的键
        $this->cleanupTestKeys();
    }

    public function tearDown(): void
    {
        // 清理测试后的键
        $this->cleanupTestKeys();

        parent::tearDown();
    }

    /**
     * 清理测试键
     */
    protected function cleanupTestKeys()
    {
        // 清理测试键
        foreach ($this->testKeys as $key) {
            Redis::del($key);
            Redis::del(Helper::REDIS_KEY_PREFIX . $key);
        }
    }

    /**
     * 测试添加前缀功能
     */
    public function testHandleWhenAddPrefix()
    {
        // 创建测试键
        $this->testKeys = [
            'PROPERTY_CHANGE_LOCK_test',
            'container_supply',
            'BackendTask:running',
            'unpaid-orders-charge-schedule-test',
            'CHARGE_SCHEDULE_NEED_CHECK-test',
            'recent_shelves_test',
            'LOCK_CHECK-test',
            'artisan_stats-test',
            'artisan:test',
            'logCache-test',
            'USER_UNCHARGED_test',
            'TRUCK_QUERY_OUTDATED',
            'ebay_access_token',
            'LOCKS:SimpleRoughLock:test',
            'hybrid_picking_order_job-test',
            'SCAN_STRONG_PW-test',
            'exchange'
        ];

        // 设置测试键的值
        foreach ($this->testKeys as $key) {
            Redis::set($key, 'test-value');
        }

        // 执行命令
        $this->artisan(AddPrefixToRedisKey::class)
            ->assertExitCode(0);

        // 验证键是否被正确添加了前缀
        foreach ($this->testKeys as $key) {
            // 原键应该不存在
            $this->assertFalse((bool)Redis::exists($key));

            // 带前缀的键应该存在
            $prefixedKey = Helper::REDIS_KEY_PREFIX . $key;
            $this->assertTrue((bool)Redis::exists($prefixedKey));

            // 值应该保持不变
            $this->assertEquals('test-value', Redis::get($prefixedKey));
        }
    }

    /**
     * 测试 dry-run 选项
     */
    public function testHandleWhenDryRun()
    {
        // 创建测试键
        $this->testKeys = [
            'PROPERTY_CHANGE_LOCK_dryrun',
            'container_supply_dryrun'
        ];

        // 设置测试键的值
        foreach ($this->testKeys as $key) {
            Redis::set($key, 'test-value');
        }

        // 执行命令（使用 dry-run 选项）
        $this->artisan(AddPrefixToRedisKey::class, ['--dry-run' => true])
            ->assertExitCode(0);

        // 验证键没有被修改（因为是 dry-run）
        foreach ($this->testKeys as $key) {
            // 原键应该仍然存在
            $this->assertTrue((bool)Redis::exists($key));

            // 带前缀的键不应该存在
            $prefixedKey = Helper::REDIS_KEY_PREFIX . $key;
            $this->assertFalse((bool)Redis::exists($prefixedKey));
        }
    }

    /**
     * 测试 revert 选项
     */
    public function testHandleWhenRevert()
    {
        // 创建带前缀的测试键
        $this->testKeys = [
            'PROPERTY_CHANGE_LOCK_revert',
            'container_supply_revert'
        ];

        // 设置带前缀的测试键的值
        foreach ($this->testKeys as $key) {
            $prefixedKey = Helper::REDIS_KEY_PREFIX . $key;
            Redis::set($prefixedKey, 'test-value');
        }

        // 执行命令（使用 revert 选项）
        $this->artisan(AddPrefixToRedisKey::class, ['--revert' => true])
            ->assertExitCode(0);

        // 验证键是否被正确地移除了前缀
        foreach ($this->testKeys as $key) {
            // 原键应该存在
            $this->assertTrue((bool)Redis::exists($key));

            // 带前缀的键不应该存在
            $prefixedKey = Helper::REDIS_KEY_PREFIX . $key;
            $this->assertFalse((bool)Redis::exists($prefixedKey));

            // 值应该保持不变
            $this->assertEquals('test-value', Redis::get($key));
        }
    }

    /**
     * 测试 revert 的 dry-run 选项
     */
    public function testHandleWhenRevertDryRun()
    {
        // 创建带前缀的测试键
        $this->testKeys = [
            'PROPERTY_CHANGE_LOCK_revert_dryrun',
            'container_supply_revert_dryrun'
        ];

        // 设置带前缀的测试键的值
        foreach ($this->testKeys as $key) {
            $prefixedKey = Helper::REDIS_KEY_PREFIX . $key;
            Redis::set($prefixedKey, 'test-value');
        }

        // 执行命令（使用 revert 和 dry-run 选项）
        $this->artisan(AddPrefixToRedisKey::class, ['--revert' => true, '--dry-run' => true])
            ->assertExitCode(0);

        // 验证键没有被修改（因为是 dry-run）
        foreach ($this->testKeys as $key) {
            // 原键不应该存在
            $this->assertFalse((bool)Redis::exists($key));

            // 带前缀的键应该仍然存在
            $prefixedKey = Helper::REDIS_KEY_PREFIX . $key;
            $this->assertTrue((bool)Redis::exists($prefixedKey));
        }
    }
}
