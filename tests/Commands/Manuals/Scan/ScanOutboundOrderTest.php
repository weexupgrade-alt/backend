<?php

namespace Tests\Commands\Manuals\Scan;

use App\OrderAddress;
use App\OutboundOrder;
use App\PackingMaterial;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;

class ScanOutboundOrderTest extends FeatureTestCase
{
    private $order = null;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);

        $this->mockUserPanel([
            'credit' => 1000,
            'balance' => 1000,
        ]);

        $this->order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $this->order->id
        ]);
        $this->order->changeState(OutboundOrder::STATE_SORTED);
    }

    /**
     * 小包出库单扫描出库 - 带包材id - 成功
     * @test
     * @group commands/manuals/scan
     */
    public function testOutboundOrderScanWithMaterialSuccess()
    {
        $material = factory(PackingMaterial::class)->create();
        $this->artisan('manuals:scan:outbound-order', [
            '--pid'             => $this->order->id,
            '--materialid'      => $material->id,
            '--save'            => 1
        ])->assertSuccessful();

        $this->assertEquals(OutboundOrder::STATE_UNCHARGED, OutboundOrder::find($this->order->id)->state);
    }

    /**
     * 小包出库单扫描出库 - 不带包材id - 成功
     * @test
     * @group commands/manuals/scan
     */
    public function testOutboundOrderScanWithOutMaterialSuccess()
    {
        $this->artisan('manuals:scan:outbound-order', [
            '--pid'     => $this->order->id,
            '--save'    => 1
        ])->assertSuccessful();

        $this->assertEquals(OutboundOrder::STATE_UNCHARGED, OutboundOrder::find($this->order->id)->state);
    }

    /**
     * 小包出库单扫描出库 - 订单不存在 - 失败
     * @test
     * @group commands/manuals/scan
     */
    public function testOutboundOrderScanOrderDontExistFail()
    {
        $this->artisan('manuals:scan:outbound-order', [
            '--pid'     => 23980932480928409,
            '--save'    => 1
        ])->assertSuccessful();
    }

    /**
     * 小包出库单扫描出库 - 状态不正确 - 失败
     * @test
     * @group commands/manuals/scan
     */
    public function testOutboundOrderScanOrderStateErrorFail()
    {
        $this->order->changeState(OutboundOrder::STATE_DRAFT);
        $this->artisan('manuals:scan:outbound-order', [
            '--pid'     => $this->order->id,
            '--save'    => 1
        ])->assertSuccessful();

        $this->assertEquals(OutboundOrder::STATE_DRAFT, OutboundOrder::find($this->order->id)->state);
    }

    /**
     * 小包出库单扫描出库 - 不带包材id - is_package = true - 失败
     * @test
     * @group commands/manuals/scan
     */
    public function testOutboundOrderScanWithOutMaterialAndIsPackageFail()
    {
        $this->order->update([
            'is_package' => true
        ]);
        $this->artisan('manuals:scan:outbound-order', [
            '--pid'     => $this->order->id,
            '--save'    => 1
        ])->assertSuccessful();

        $this->assertEquals(OutboundOrder::STATE_SORTED, OutboundOrder::find($this->order->id)->state);
    }

    /**
     * 小包出库单扫描出库 - 不保存 - 成功
     * @test
     * @group commands/manuals/scan
     */
    public function testOutboundOrderScanDontSaveSuccess()
    {
        $this->artisan('manuals:scan:outbound-order', [
            '--pid' => $this->order->id
        ])->assertSuccessful();

        $this->assertEquals(OutboundOrder::STATE_SORTED, OutboundOrder::find($this->order->id)->state);
    }

    /**
     * 小包出库单扫描出库 - 不验证渠道 - 成功
     * @test
     * @group commands/manuals/scan
     */
    public function testOutboundOrderScanDontValidateChannelSuccess()
    {
        $this->artisan('manuals:scan:outbound-order', [
            '--pid'                         => $this->order->id,
            '--isValidateShippingChannel'   => 0,
            '--save'                        => 1
        ])->assertSuccessful();

        $this->assertEquals(OutboundOrder::STATE_UNCHARGED, OutboundOrder::find($this->order->id)->state);
    }

    /**
     * 小包出库单扫描出库 - PAC_SS 渠道且未添加费用 - 失败
     * @test
     * @group commands/manuals/scan
     */
    public function testOutboundOrderScanPacSsFail()
    {
        $this->order->update([
            'shipping_channel_key' => 'PAC_SS'
        ]);
        $this->artisan('manuals:scan:outbound-order', [
            '--pid'     => $this->order->id,
            '--save'    => 1
        ])->assertSuccessful();

        $this->assertEquals(OutboundOrder::STATE_SORTED, OutboundOrder::find($this->order->id)->state);
    }

    /**
     * 小包出库单扫描出库 - width 超出最大值 - 失败
     * @test
     * @group commands/manuals/scan
     */
    public function testOutboundOrderScanWidthOverMaxFail()
    {
        $this->expectExceptionMessage('长宽高、重量的最大值为100,000,000. 请检查是否超出最大值.');
        $this->artisan('manuals:scan:outbound-order', [
            '--pid'     => $this->order->id,
            '--width'   => \pow(10, 8) + 1,
            '--save'    => 1
        ]);

        $this->assertEquals(OutboundOrder::STATE_SORTED, OutboundOrder::find($this->order->id)->state);
    }

    /**
     * 小包出库单扫描出库 - 渠道不可用 - 失败
     * @test
     * @group commands/manuals/scan
     */
    public function testOutboundOrderScanShippingChannelDisableFail()
    {
        $this->order->update([
            'shipping_channel_key' => 'ZIPTO_EXP_PLUS_SP'
        ]);
        $this->expectExceptionMessage('ZIPTO_EXP_PLUS_SP渠道不可用 请选择其他渠道');
        $this->artisan('manuals:scan:outbound-order', [
            '--pid'     => $this->order->id,
            '--save'    => 1
        ]);

        $this->assertEquals(OutboundOrder::STATE_SORTED, OutboundOrder::find($this->order->id)->state);
    }

    /**
     * 小包出库单扫描出库 - 无法计算费用 - 失败
     * @test
     * @group commands/manuals/scan
     */
    public function testOutboundOrderScanCantCalcFeesFail()
    {
        $this->order->price_table = '{}';
        $this->order->save();
        $this->expectExceptionMessage('订单无法计算价格');
        $this->artisan('manuals:scan:outbound-order', [
            '--pid'     => $this->order->id,
            '--save'    => 1
        ]);

        $this->assertEquals(OutboundOrder::STATE_SORTED, OutboundOrder::find($this->order->id)->state);
    }
}
