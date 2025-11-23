<?php

namespace Tests\Feature\Models;

use App\ReturnPlanEntryError;
use Database\Seeders\TestingSeeder;
use Tests\old\FeatureTestCase;

class ReturnPlanEntryErrorTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    public function testGetAdminActions()
    {
        $error = factory(ReturnPlanEntryError::class)->create(
            ['state' => ReturnPlanEntryError::STATE_WAITING_FOR_PROCESS]
        );
        $this->assertContains('discard', $error->getAdminActions());
        $error->state = ReturnPlanEntryError::STATE_WAITING_FOR_BARCODE_CHANGE;
        $this->assertContains('change-barcode', $error->getAdminActions());
        $error->state = ReturnPlanEntryError::STATE_WAITING_FOR_TAKE_PHOTO;
        $this->assertContains('upload-photo', $error->getAdminActions());
        $error->claim_state = ReturnPlanEntryError::CLAIM_STATE_NEW_CLAIM;
        $this->assertContains('claim', $error->getAdminActions());
        $error->state = ReturnPlanEntryError::STATE_DISCARDED;
        $this->assertNotContains('discard', $error->getAdminActions());
    }

    public function testGetUserActions()
    {
        $error = factory(ReturnPlanEntryError::class)->create(
            ['state' => ReturnPlanEntryError::STATE_WAITING_FOR_PROCESS]
        );

        $this->assertContains('discard', $error->getUserActions());
        $this->assertContains('change-barcode', $error->getUserActions());
        $this->assertContains('take-photo', $error->getUserActions());
        $error->state = ReturnPlanEntryError::STATE_DISCARDED;
        $this->assertNotContains('discard', $error->getUserActions());
        $this->assertNotContains('change-barcode', $error->getUserActions());
        $this->assertNotContains('take-photo', $error->getUserActions());
    }
}
