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
    public function testList()
    {
        $bodyList = array(
            0 =>
                array(
                    'g' => '1680438516185',
                    'perPage' => '50',
                    'page' => '1',
                ),
            1 =>
                array(
                    'g' => '1680590803514',
                    'perPage' => '50',
                    'page' => '1',
                    'queryUserId' => '82285',
                ),
            2 =>
                array(
                    'g' => '1680602601019',
                    'perPage' => '50',
                    'page' => '1',
                    'multiOrderIdOrTrackingNo' => null,
                    'queryUserId' => '82644',
                ),
            3 =>
                array(
                    'g' => '1681373256608',
                    'perPage' => '50',
                    'page' => '1',
                    'queryUserId' => 81001,
                    'multiOrderIdOrTrackingNo' => '1Z04W6749032038798,1Z04W6749032038799',
                    'warehouseId' => '11',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/return-plan-entries/list
             * method = GET
             * body = [{"g":"1680438516185","perPage":"50","page":"1"},{"g":"1680590803514","perPage":"50","page":"1","queryUserId":"82285"},{"g":"1680602601019","perPage":"50","page":"1","queryTrackingNo":null,"queryUserId":"82644"},{"g":"1681373256608","perPage":"50","page":"1","queryUserId":null,"queryTrackingNo":"1Z04W6749032038798","warehouseId":"11"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/return-plan-entries/list', $body);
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
