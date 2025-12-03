<?php

namespace Tests\Feature\Models;

use App\ReturnPlanEntry;
use Database\Seeders\TestingSeeder;
use Tests\old\FeatureTestCase;

class ReturnPlanEntryTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    public function testGetAdminActions()
    {
        $entry = factory(ReturnPlanEntry::class)->create(
            ['state' => ReturnPlanEntry::STATE_DRAFT]
        );
        $this->assertContains('print', $entry->getAdminActions());
        $this->assertContains('delete', $entry->getAdminActions());
        $entry->delete();
        $this->assertNotContains('delete', $entry->getAdminActions());
        $this->assertNotContains('view', $entry->getAdminActions());
    }

    public function testGetUserActions()
    {
        $entry = factory(ReturnPlanEntry::class)->create(
            ['state' => ReturnPlanEntry::STATE_DRAFT]
        );
        $this->assertContains('view', $entry->getUserActions());
        $this->assertContains('confirm', $entry->getUserActions());
        $this->assertContains('delete', $entry->getUserActions());
        $entry->state = ReturnPlanEntry::STATE_CONFIRMED;
        $this->assertNotContains('confirm', $entry->getUserActions());
        $entry->state = ReturnPlanEntry::STATE_CHECKED;
        $this->assertNotContains('delete', $entry->getUserActions());
    }
}
