<?php

namespace Tests\Unit\Models;

use App\Models\LabelChangeLog;
use App\ReturnOrder;
use App\User;
use App\Warehouse;
use Tests\TestCase;
use Mockery;

class ReturnOrderTest extends TestCase
{
    protected $returnOrder;
    protected $user;
    protected $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = Mockery::mock(User::class);
        $this->warehouse = Mockery::mock(Warehouse::class);
        $this->returnOrder = new ReturnOrder([
            'user_id' => 1,
            'warehouse_id' => 1,
            'state' => ReturnOrder::STATE_DRAFT,
        ]);
        $this->returnOrder->setRelation('user', $this->user);
        $this->returnOrder->setRelation('warehouse', $this->warehouse);
    }

    protected function tearDown(): void
    {
        Mockery::close();
    }

    public function testGetUserActions()
    {
        $class = new \ReflectionClass(ReturnOrder::class);
        $method = $class->getMethod('getUserActions');
        $method->setAccessible(true);

        // Test draft state
        $this->returnOrder->state = ReturnOrder::STATE_DRAFT;
        $actions = $method->invoke($this->returnOrder);
        $this->assertEquals(['edit', 'confirm', 'delete'], $actions);

        // Test confirmed state
        $this->returnOrder->state = ReturnOrder::STATE_CONFIRMED;
        $actions = $method->invoke($this->returnOrder);
        if (!$this->returnOrder->isUserDefinedChannelOrder()) {
            $this->assertEquals(['view', 'download-label'], $actions);
        } else {
            $this->assertEquals(['view', 'edit-tracking'], $actions);
        }

        // Test finished state
        $this->returnOrder->state = ReturnOrder::STATE_FINISHED;
        $actions = $method->invoke($this->returnOrder);
        $this->assertEquals(['view'], $actions);

        // Test deleted state
        $this->returnOrder->deleted_at = now();
        $actions = $method->invoke($this->returnOrder);
        $this->assertEquals(['view'], $actions);
    }

    public function testGetAdminActions()
    {
        $class = new \ReflectionClass(ReturnOrder::class);
        $method = $class->getMethod('getAdminActions');
        $method->setAccessible(true);

        // Test draft state
        $this->returnOrder->state = ReturnOrder::STATE_DRAFT;
        $actions = $method->invoke($this->returnOrder);
        $this->assertEquals(['view', 'delete'], $actions);

        // Test confirmed state
        $this->returnOrder->state = ReturnOrder::STATE_CONFIRMED;
        $actions = $method->invoke($this->returnOrder);
        $expected = ['view'];
        if (!$this->returnOrder->allMounted()) {
            $expected[] = 'put-away';
        }
        $this->assertEquals($expected, $actions);

        // Test finished state
        $this->returnOrder->state = ReturnOrder::STATE_FINISHED;
        $actions = $method->invoke($this->returnOrder);
        $this->assertEquals(['view'], $actions);

        // Test deleted state
        $this->returnOrder->deleted_at = now();
        $actions = $method->invoke($this->returnOrder);
        $this->assertEquals(['view'], $actions);
    }

    /**
     * 测试 labelChangeLogs 关联关系
     * @test
     * @group Unit/Models
     * @return void
     */
    public function testLabelChangeLogsRelationSuccess()
    {
        $returnOrder = $this->returnOrder;
        $returnOrder->id = 2343243243245645645;

        factory(LabelChangeLog::class)->create([
            'orderable_type' => ReturnOrder::class,
            'orderable_id' => $returnOrder->id,
            'change_type' => 'getlabel',
        ]);

        $this->assertTrue($returnOrder->labelChangeLogs()->where('change_type', 'getlabel')->exists());
    }
}
