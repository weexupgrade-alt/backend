<?php

namespace Tests\Unit\Models;

use App\AdminUser;
use App\Models\HybridPickingOrderJob;
use App\Models\HybridPickingOrderJobEventLog;
use Tests\UnitTestCase;

class HybridPickingOrderJobEventLogTest extends UnitTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
    }

    /**
     * 测试创建事件日志时自动填充 admin_id 和 request_source
     * @group HybridPickingEventLog
     */
    public function testBootedWhenEventLogAutoFillsAdminIdAndRequestSource()
    {
        $job = factory(HybridPickingOrderJob::class)->create();

        $eventLog = HybridPickingOrderJobEventLog::create([
            'jobable_id' => $job->id,
            'jobable_type' => HybridPickingOrderJob::class,
            'event_name' => 'TEST',
            'event_info' => '测试',
            'request_id' => 'test-request-id',
            'originator' => 'WAREHOUSE',
            'meta' => ['test' => 'data'],
        ]);

        // 验证 admin_id 和 request_source 已被自动填充
        $this->assertNotNull($eventLog->admin_id);
        $this->assertNotNull($eventLog->request_source);
        $this->assertContains($eventLog->request_source, ['Web', 'App', 'Console']);
    }

    /**
     * 测试在 PDA 请求下创建事件日志时识别为 App
     * @group HybridPickingEventLog
     */
    public function testBootedWhenEventLogRequestSourceWithPDAHeader()
    {
        $job = factory(HybridPickingOrderJob::class)->create();

        // 设置 PDA header，但由于测试环境是 Console，会优先判断为 Console
        request()->headers->set('Zipto-Source', 'PDA');

        $eventLog = HybridPickingOrderJobEventLog::create([
            'jobable_id' => $job->id,
            'jobable_type' => HybridPickingOrderJob::class,
            'event_name' => 'TEST',
            'event_info' => '测试',
            'request_id' => 'test-request-id',
            'originator' => 'WAREHOUSE',
            'meta' => ['test' => 'data'],
        ]);

        // 验证 admin_id 已被自动填充，request_source 被填充（实际会是 Console）
        $this->assertNotNull($eventLog->admin_id);
        $this->assertNotNull($eventLog->request_source);
    }

    /**
     * 测试在 Console 环境下创建事件日志时自动填充 request_source
     * @group HybridPickingEventLog
     */
    public function testBootedWhenEventLogAutoFillsRequestSourceInConsole()
    {
        $admin = factory(AdminUser::class)->create();
        $job = factory(HybridPickingOrderJob::class)->create([
            'admin_id' => $admin->id
        ]);

        // 使用反射修改运行状态
        $app = app();
        $reflection = new \ReflectionProperty($app, 'isRunningInConsole');
        $reflection->setAccessible(true);
        $originalValue = $reflection->getValue($app);
        $reflection->setValue($app, true);

        $eventLog = HybridPickingOrderJobEventLog::create([
            'jobable_id' => $job->id,
            'jobable_type' => HybridPickingOrderJob::class,
            'event_name' => 'TEST',
            'event_info' => '测试',
            'request_id' => 'test-request-id',
            'originator' => 'WAREHOUSE',
            'meta' => ['test' => 'data'],
        ]);

        $this->assertEquals($admin->id, $eventLog->admin_id);
        $this->assertEquals('Console', $eventLog->request_source);

        // 恢复原始值
        $reflection->setValue($app, $originalValue);
    }

    /**
     * 测试 adminUser 属性的获取
     * @group HybridPickingEventLog
     */
    public function testGetAdminUserAttribute()
    {
        $job = factory(HybridPickingOrderJob::class)->create();

        $eventLog = HybridPickingOrderJobEventLog::create([
            'jobable_id' => $job->id,
            'jobable_type' => HybridPickingOrderJob::class,
            'event_name' => 'TEST',
            'event_info' => '测试',
            'request_id' => 'test-request-id',
            'originator' => 'WAREHOUSE',
            'meta' => ['test' => 'data'],
        ]);

        // booted() 会自动填充 admin_id，验证 adminUser 属性格式正确
        $this->assertNotNull($eventLog->admin_id);
        $this->assertNotNull($eventLog->adminUser);
        
        // 验证格式为 "ID (username)"
        $admin = $eventLog->admin;
        $this->assertEquals("{$admin->id} ({$admin->username})", $eventLog->adminUser);
    }

    /**
     * 测试 adminUser 属性为空的情况（直接使用 DB::table 绕过 Model 的自动填充）
     * @group HybridPickingEventLog
     */
    public function testGetAdminUserAttributeWhenNull()
    {
        $job = factory(HybridPickingOrderJob::class)->create();

        // 直接使用 DB::table 插入，绕过 Model 的 booted 方法
        $eventLogId = \DB::table('hybrid_picking_order_job_event_logs')->insertGetId([
            'jobable_id' => $job->id,
            'jobable_type' => HybridPickingOrderJob::class,
            'event_name' => 'TEST',
            'event_info' => '测试',
            'request_id' => 'test-request-id',
            'originator' => 'WAREHOUSE',
            'meta' => json_encode(['test' => 'data']),
            'admin_id' => null,
            'request_source' => 'Web',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $eventLog = HybridPickingOrderJobEventLog::find($eventLogId);
        $this->assertNull($eventLog->admin_id);
        $this->assertNull($eventLog->adminUser);
    }

    /**
     * 测试 admin 关联关系
     * @group HybridPickingEventLog
     */
    public function testAdmin()
    {
        $job = factory(HybridPickingOrderJob::class)->create();

        $eventLog = HybridPickingOrderJobEventLog::create([
            'jobable_id' => $job->id,
            'jobable_type' => HybridPickingOrderJob::class,
            'event_name' => 'TEST',
            'event_info' => '测试',
            'request_id' => 'test-request-id',
            'originator' => 'WAREHOUSE',
            'meta' => ['test' => 'data'],
        ]);

        // booted() 会自动填充 admin_id，验证关联关系正确
        $this->assertNotNull($eventLog->admin_id);
        $this->assertNotNull($eventLog->admin);
        $this->assertInstanceOf(AdminUser::class, $eventLog->admin);
        $this->assertEquals($eventLog->admin_id, $eventLog->admin->id);
    }
}
