<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryBoxItem;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/ReturnPlanEntriesController.php
 */
class ReturnPlanEntriesControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    /**
     * @return void
     */
    public function testShowBox()
    {
        $returnPlanEntryBox = factory(ReturnPlanEntryBox::class)->create();
        factory(ReturnPlanEntryBoxItem::class)->create([
            'box_id' => $returnPlanEntryBox->id,
        ]);
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/return-plan-entries/box/485197200037646336
             * method = GET
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/return-plan-entries/box/' . $returnPlanEntryBox->id, $body);
            $response->assertStatus(200);
        }

        $response = $this->adminSignIn()->json('GET', 'admin/return-plan-entries/box/' . 12343);
        $response->assertStatus(422);
    }

    /**
     * @return void
     */
    public function testSearch()
    {
        $bodyList = array(
            0 =>
                array(
                    'query1' => '244006028600',
                    'query2' => '2440060286',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/return-plan-entries/search
             * method = GET
             * body = [{"query1":"2440060286","query2":"2440060286"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/return-plan-entries/search', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testSearchSuccess()
    {
        $entry = factory(ReturnPlanEntry::class)->create([
            'warehouse_id' => 1,
        ]);
        $entry->state = ReturnPlanEntry::STATE_CHECKING;
        $entry->save();

        $box = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $entry->id
        ]);

        $box->trackingNumber = 'RP811762501230006';
        $box->save();

        $response = $this->adminSignIn()->json('GET', 'admin/return-plan-entries/search', [
            'query1' => $box->trackingNumber,
        ]);
        $response->assertStatus(200);
        $response->assertSee($box->trackingNumber);
    }

    /**
     * @return void
     */
    public function testSearchWarehouseNotMatch()
    {
        $entry = factory(ReturnPlanEntry::class)->create([
            // 退仓入库单仓库设置为 2，管理员默认仓库为 1
            'warehouse_id' => 2
        ]);

        $box = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $entry->id
        ]);

        $box->trackingNumber = 'RP811762501230006';
        $box->save();

        $response = $this->adminSignIn()->json('GET', 'admin/return-plan-entries/search', [
            'query1' => $box->trackingNumber,
            'query2' => $box->trackingNumber,
        ]);
        $response->assertStatus(422)
            ->assertExactJson([
                // @codingStandardsIgnoreLine
                'message' => '订单所属仓库与当前登录管理员的仓库不一致，禁止操作',
                'code' => 422,
            ]);
    }
}
