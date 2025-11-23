<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Commodity;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use Tests\FeatureTestCase;

class WarehouseEntriesControllerTest extends FeatureTestCase
{
    public function testReceivedBoxesWhenNoFilterLimited3Months(): void
    {
        $recentBox = $this->createInboundOrderBoxRecord([], [
            'tracking_no' => 'TRACK-RECENT',
            'tracking_at' => now()->subWeeks(1),
        ]);
        $oldBox = $this->createInboundOrderBoxRecord([], [
            'tracking_no' => 'TRACK-OLD',
            'tracking_at' => now()->subMonths(4),
        ]);

        $response = $this->adminSignIn()
            ->get(route('admin.warehouse-entries.received-boxes', [
                'warehouseId' => 1,
            ]));

        $response->assertOk();
        $ids = collect($response->json('data.data'))
            ->pluck('id')
            ->map(fn($id) => (string)$id)
            ->all();
        $this->assertContains((string)$recentBox->id, $ids);
        $this->assertNotContains((string)$oldBox->id, $ids);
    }

    public function testReceivedBoxesWhenTrackingFilterNotLimited3Months(): void
    {
        $oldBox = $this->createInboundOrderBoxRecord([], [
            'tracking_no' => 'TRACK-NOLIMIT',
            'tracking_at' => now()->subMonths(5),
        ]);

        $response = $this->adminSignIn()
            ->get(route('admin.warehouse-entries.received-boxes', [
                'warehouseId' => 1,
                'trackingNo' => 'TRACK-NOLIMIT',
            ]));

        $response->assertOk();
        $ids = collect($response->json('data.data'))
            ->pluck('id')
            ->map(fn($id) => (string)$id)
            ->all();
        $this->assertContains((string)$oldBox->id, $ids);
    }

    public function testReceivedBoxesWhenEntryFilterNotLimited3Months(): void
    {
        $entryIdentifier = 'ENTRY-NOLIMIT';
        $oldBox = $this->createInboundOrderBoxRecord([
            'entryId' => $entryIdentifier,
        ], [
            'tracking_no' => 'TRACK-ENTRY',
            'tracking_at' => now()->subMonths(5),
        ]);

        $response = $this->adminSignIn()
            ->get(route('admin.warehouse-entries.received-boxes', [
                'warehouseId' => 1,
                'entryId' => $entryIdentifier,
            ]));

        $response->assertOk();
        $ids = collect($response->json('data.data'))
            ->pluck('id')
            ->map(fn($id) => (string)$id)
            ->all();
        $this->assertContains((string)$oldBox->id, $ids);
    }

    private function createInboundOrderBoxRecord(array $entryOverrides = [], array $boxOverrides = []): InboundOrderBox
    {
        $forcedEntryId = $entryOverrides['entryId'] ?? null;
        if (isset($entryOverrides['entryId'])) {
            unset($entryOverrides['entryId']);
        }

        $entry = factory(InboundOrder::class)->create(array_merge([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
        ], $entryOverrides));

        if ($forcedEntryId) {
            $entry->entryId = $forcedEntryId;
            $entry->save();
        }

        return factory(InboundOrderBox::class)->create(array_merge([
            'entry_id' => $entry->id,
            'tracking_no' => $boxOverrides['tracking_no'] ?? ('TRACK-' . uniqid()),
            'tracking_at' => $boxOverrides['tracking_at'] ?? now(),
        ], $boxOverrides));
    }
}
