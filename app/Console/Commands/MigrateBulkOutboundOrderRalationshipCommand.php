<?php

namespace App\Console\Commands;

use App\Helper;
use App\OrderItem;
use App\OrderAddress;
use App\ChargeDetail;
use App\BulkOutboundOrder;
use App\OutboundOrder;
use Illuminate\Console\Command;

// @codingStandardsIgnoreStart
class MigrateBulkOutboundOrderRalationshipCommand extends Command
{
    protected $signature = 'migrate:bulk-outbound-order-relationship';

    protected $description = '将 BulkOutboundOrder 的多态关联更新为 OutboundOrder';

    /**
     * 执行数据迁移命令
     *
     * @return void
     */
    public function handle(): void
    {
        return ;
        Helper::closePostgresTimeout();
        $this->info('开始执行 BulkOutboundOrder 关联迁移...');

        // 统计更新前的数据
        $this->info('=== 更新前数据统计 ===');
        $beforeStats = $this->getStatistics();
        $this->displayStatistics($beforeStats, '更新前');

        // 确认是否继续
        if (!$this->confirm('是否继续执行数据迁移？')) {
            $this->info('迁移已取消。');
            return;
        }

        try {
            // 执行迁移
            $this->migrateOrderItems();
            $this->migrateOrderAddresses();
            $this->migrateChargeDetails();

            $this->info('=== 数据迁移完成 ===');

            // 统计更新后的数据
            $this->info('=== 更新后数据统计 ===');
            $afterStats = $this->getStatistics();
            $this->displayStatistics($afterStats, '更新后');

            // 验证数据一致性
            $this->validateMigration($beforeStats, $afterStats);

        } catch (\Exception $e) {
            $this->error('迁移失败: ' . $e->getMessage());
        }
    }

    /**
     * 获取统计数据
     *
     * @return array
     */
    private function getStatistics(): array
    {
        return [
            'order_items' => [
                'bulk_outbound_order' => OrderItem::where('orderable_type', BulkOutboundOrder::class)->withTrashed()->count(),
                'outbound_order' => OrderItem::where('orderable_type', OutboundOrder::class)->count(),
                'total' => OrderItem::count(),
            ],
            'order_addresses' => [
                'bulk_outbound_order' => OrderAddress::where('orderable_type', BulkOutboundOrder::class)->withTrashed()->count(),
                'outbound_order' => OrderAddress::where('orderable_type', OutboundOrder::class)->count(),
                'total' => OrderAddress::count(),
            ],
            'charge_details' => [
                'bulk_outbound_order' => ChargeDetail::where('chargeable_type', BulkOutboundOrder::class)->count(),
                'outbound_order' => ChargeDetail::where('chargeable_type', OutboundOrder::class)->count(),
                'total' => ChargeDetail::count(),
            ],
        ];
    }

    /**
     * 显示统计信息
     *
     * @param array $stats
     * @param string $title
     * @return void
     */
    private function displayStatistics(array $stats, string $title): void
    {
        $this->info($title . ':');

        foreach ($stats as $table => $data) {
            $this->line("  {$table}:");
            $this->line("    BulkOutboundOrder: {$data['bulk_outbound_order']}");
            $this->line("    OutboundOrder: {$data['outbound_order']}");
            $this->line("    总计: {$data['total']}");
        }
        $this->line('');
    }

    /**
     * 迁移 OrderItem 表
     *
     * @return void
     */
    private function migrateOrderItems(): void
    {
        $count = OrderItem::where('orderable_type', BulkOutboundOrder::class)
            ->withTrashed()
            ->count();

        if ($count > 0) {
            $this->info("正在更新 order_items 表，共 {$count} 条记录...");

            $updated = OrderItem::where('orderable_type', BulkOutboundOrder::class)
                ->withTrashed()
                ->update(['orderable_type' => OutboundOrder::class]);

            $this->info("order_items 表更新完成，实际更新 {$updated} 条记录。");
        } else {
            $this->info("order_items 表无需更新。");
        }
    }

    /**
     * 迁移 OrderAddress 表
     *
     * @return void
     */
    private function migrateOrderAddresses(): void
    {
        $count = OrderAddress::where('orderable_type', BulkOutboundOrder::class)
            ->withTrashed()
            ->count();

        if ($count > 0) {
            $this->info("正在更新 order_addresses 表，共 {$count} 条记录...");

            $updated = OrderAddress::where('orderable_type', BulkOutboundOrder::class)
                ->withTrashed()
                ->update(['orderable_type' => OutboundOrder::class]);

            $this->info("order_addresses 表更新完成，实际更新 {$updated} 条记录。");
        } else {
            $this->info("order_addresses 表无需更新。");
        }
    }

    /**
     * 迁移 ChargeDetail 表
     *
     * @return void
     */
    private function migrateChargeDetails(): void
    {
        $count = ChargeDetail::where('chargeable_type', BulkOutboundOrder::class)->count();

        if ($count > 0) {
            $this->info("正在更新 charge_details 表，共 {$count} 条记录...");

            $updated = ChargeDetail::where('chargeable_type', BulkOutboundOrder::class)
                ->update(['chargeable_type' => OutboundOrder::class]);

            $this->info("charge_details 表更新完成，实际更新 {$updated} 条记录。");
        } else {
            $this->info("charge_details 表无需更新。");
        }
    }

    /**
     * 验证迁移结果
     *
     * @param array $beforeStats
     * @param array $afterStats
     * @return void
     */
    private function validateMigration(array $beforeStats, array $afterStats): void
    {
        $this->info('=== 数据一致性验证 ===');

        $isValid = true;

        foreach (['order_items', 'order_addresses', 'charge_details'] as $table) {
            $expectedOutboundOrder = $beforeStats[$table]['outbound_order'] + $beforeStats[$table]['bulk_outbound_order'];
            $actualOutboundOrder = $afterStats[$table]['outbound_order'];
            $actualBulkOutboundOrder = $afterStats[$table]['bulk_outbound_order'];

            $this->line("{$table}:");
            $this->line("  预期 OutboundOrder 数量: {$expectedOutboundOrder}");
            $this->line("  实际 OutboundOrder 数量: {$actualOutboundOrder}");
            $this->line("  实际 BulkOutboundOrder 数量: {$actualBulkOutboundOrder}");

            if ($expectedOutboundOrder === $actualOutboundOrder && $actualBulkOutboundOrder === 0) {
                $this->info("  ✓ {$table} 验证通过");
            } else {
                $this->error("  ✗ {$table} 验证失败");
                $isValid = false;
            }

            // 验证总数是否保持一致
            if ($beforeStats[$table]['total'] !== $afterStats[$table]['total']) {
                $this->error("  ✗ {$table} 总记录数不一致！");
                $isValid = false;
            }
        }

        if ($isValid) {
            $this->info('所有数据验证通过，迁移成功！');
        } else {
            $this->error('数据验证失败，请检查数据一致性！');
        }
    }
}

// @codingStandardsIgnoreEnd
