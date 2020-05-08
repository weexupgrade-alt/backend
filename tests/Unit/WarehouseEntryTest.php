<?php

namespace Tests\Unit;

use App\WarehouseEntry;
use Tests\TestCase;

class WarehouseEntryTest extends TestCase
{

    public function testCreateCommodityBarCode() {
        $entryId1 = WarehouseEntry::calcEntryId('80001');
        $entryId2 = WarehouseEntry::calcEntryId('80001');
        $this->assertEquals('A'.'80001'.date('ymd').'0001', $entryId1);
        $this->assertNotEquals($entryId1, $entryId2);
    }
}
