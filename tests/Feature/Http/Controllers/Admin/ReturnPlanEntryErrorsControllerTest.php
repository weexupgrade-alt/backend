<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryError;
use Tests\FeatureTestCase;

class ReturnPlanEntryErrorsControllerTest extends FeatureTestCase
{
    /**
     * host 端异常退仓记录默认只能看到近三个月的数据
     */
    public function testIndexWhenNoFilterLimited3Months()
    {
        $entry = factory(ReturnPlanEntry::class)->create([
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
        ]);

        $recentBox = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $entry->id,
            'trackingNumber' => 'TRACK-RECENT-001',
        ]);
        $recentError = factory(ReturnPlanEntryError::class)->create([
            'entry_id' => $entry->id,
            'user_id' => $this->user->id,
            'tracking' => $recentBox->trackingNumber,
        ]);

        $agoBox = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $entry->id,
            'trackingNumber' => 'TRACK-AGO-001',
        ]);
        $agoError = factory(ReturnPlanEntryError::class)->create([
            'entry_id' => $entry->id,
            'user_id' => $this->user->id,
            'tracking' => $agoBox->trackingNumber,
            'created_at' => now()->subMonths(4),
            'updated_at' => now()->subMonths(4),
        ]);

        $response = $this->adminSignIn()->get(route('admin.return-plan-entry-errors.index', [
            'warehouseId' => 1,
        ]));

        $response->assertSee((string)$recentError->id)
            ->assertDontSee((string)$agoError->id);
    }

    /**
     * host 端跟踪号筛选不受三个月限制
     */
    public function testIndexWhenTrackingFilterNotLimited3Months()
    {
        $entry = factory(ReturnPlanEntry::class)->create([
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
        ]);

        $recentBox = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $entry->id,
            'trackingNumber' => 'TRACK-RECENT-002',
        ]);
        $recentError = factory(ReturnPlanEntryError::class)->create([
            'entry_id' => $entry->id,
            'user_id' => $this->user->id,
            'tracking' => $recentBox->trackingNumber,
        ]);

        $agoBox = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $entry->id,
            'trackingNumber' => 'TRACK-AGO-002',
        ]);
        $agoError = factory(ReturnPlanEntryError::class)->create([
            'entry_id' => $entry->id,
            'user_id' => $this->user->id,
            'tracking' => $agoBox->trackingNumber,
            'created_at' => now()->subMonths(4),
            'updated_at' => now()->subMonths(4),
        ]);

        $response = $this->adminSignIn()->get(route('admin.return-plan-entry-errors.index', [
            'warehouseId' => 1,
            'queryTrackingNo' => $agoBox->trackingNumber,
        ]));

        $response->assertSee((string)$agoError->id)
            ->assertDontSee((string)$recentError->id);
    }
}
