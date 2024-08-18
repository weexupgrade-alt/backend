<?php

namespace Tests\Feature\Http\Controllers\ReturnPlan;

use App\BackendTask;
use App\BulkCommodity;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryBoxItem;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/ReturnPlan/ReturnPlanEntriesController.php
 */
class ReturnPlanEntriesControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $user = User::query()->first();
        $user->balance = 100;
        $this->user = $user;
        $this->signIn($user);
    }

    /**
     * @return void
     */
    public function testIndex()
    {
        $bodyList = array(
            0 =>
                array(
                    'state' => 'draft',
                    'g' => '1680483147124',
                    'perPage' => '50',
                    'page' => '1',
                ),
            1 =>
                array(
                    'state' => 'checking',
                    'g' => '1680483150633',
                    'perPage' => '50',
                    'page' => '1',
                ),
            2 =>
                array(
                    'state' => 'checked',
                    'g' => '1680483152064',
                    'perPage' => '50',
                    'page' => '1',
                ),
            3 =>
                array(
                    'state' => 'confirmed',
                    'g' => '1680483152748',
                    'perPage' => '50',
                    'page' => '1',
                ),
            4 =>
                array(
                    'state' => 'draft',
                    'g' => '1680492861316',
                    'perPage' => '50',
                    'page' => '1',
                    'entryId' => 'RP817642303180064',
                ),
            5 =>
                array(
                    'state' => 'draft',
                    'g' => '1682566770927',
                    'perPage' => '50',
                    'page' => '1',
                    'entryId' => '1Z04W6740336489154',
                    'warehouseId' => '11',
                ),
            6 =>
                array(
                    'g' => '1682566770927',
                    'perPage' => '50',
                    'page' => '1',
                    'entryId' => '1Z04W6740336489154',
                    'warehouseId' => '11',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /return-plan/return-plan-entries
             * method = GET
             * body = [{"state":"draft","g":"1680483147124","perPage":"50","page":"1"},{"state":"checking","g":"1680483150633","perPage":"50","page":"1"},{"state":"checked","g":"1680483152064","perPage":"50","page":"1"},{"state":"confirmed","g":"1680483152748","perPage":"50","page":"1"},{"state":"draft","g":"1680492861316","perPage":"50","page":"1","entryId":"RP817642303180064"},{"state":"draft","g":"1682566770927","perPage":"50","page":"1","entryId":"1Z04W6740336489154","warehouseId":"11"}]
             */
            $response = $this->signIn($this->user)->json('GET', 'return-plan/return-plan-entries', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @group remove-like
     */
    public function testIndexSearch()
    {
        $returnPlanEntry = factory(ReturnPlanEntry::class)->create(['user_id' => 80000]);
        $ReturnPlanEntryBox = factory(ReturnPlanEntryBox::class)->create(['entry_id' => $returnPlanEntry->id]);
        $response = $this->json('GET', 'return-plan/return-plan-entries', [
            'warehouseId' => $returnPlanEntry->warehouse_id,
            'entryId' => $returnPlanEntry->entryId,
        ]);
        $response->assertStatus(200);
        $data = $response->json("data");
        $this->assertEquals(1, $data['total']);

        $response = $this->json('GET', 'return-plan/return-plan-entries', [
            'warehouseId' => $returnPlanEntry->warehouse_id,
            'entryId' => $ReturnPlanEntryBox->trackingNumber,
        ]);
        $response->assertStatus(200);
        $data = $response->json("data");
        $this->assertEquals(1, $data['total']);
    }

    /**
     * 测试导出
     * @group ExcelExport
     */
    public function testIndexWithExport()
    {
        $returnPlanEntry = factory(ReturnPlanEntry::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'scan_order_at' => Carbon::now()->subYears(rand(1, 5))->addYears(rand(1, 5))
        ]);
        $returnPlanEntryBox = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $returnPlanEntry->id,
        ]);
        factory(ReturnPlanEntryBoxItem::class)->create([
            'box_id' => $returnPlanEntryBox->id,
            'commodity_id' => factory(BulkCommodity::class)->create([
                'user_id' => $this->user->id,
            ])->id,
            'count' => 1
        ]);
        $returnPlanEntryBox = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $returnPlanEntry->id,
        ]);
        factory(ReturnPlanEntryBoxItem::class)->create([
            'box_id' => $returnPlanEntryBox->id,
            'commodity_id' => factory(BulkCommodity::class)->create([
                'user_id' => $this->user->id,
            ])->id,
            'count' => 1
        ]);

        $response = $this->signIn($this->user)->get(
            route(
                'return-plan.return-plan-entries.index',
                [
                    'exportExcel' => true,
                    'warehouseId' => 1,
                ]
            ),
        );
        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
        $this->assertTrue($res);
//        $response->assertOk()->assertSee('清点时间')->assertSee($returnPlanEntry->scan_order_at);
    }

    /**
     * @return void
     */
    public function testShow()
    {
        $returnPlanEntry = factory(ReturnPlanEntry::class)->create(['user_id' => 80000]);
        $box = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $returnPlanEntry->id,
        ]);
        factory(ReturnPlanEntryBoxItem::class)->create([
            'box_id' => $box->id,
        ]);
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /return-plan/return-plan-entries/477619482945261568
             * method = GET
             * body = [[]]
             */
            $response = $this->signIn($this->user)->json('GET', 'return-plan/return-plan-entries/' . $returnPlanEntry->id, $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testDestroy()
    {
        $returnPlanEntry = factory(ReturnPlanEntry::class)->create();
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /return-plan/return-plan-entries/480190964045058048
             * method = DELETE
             * body = [[]]
             */
            $response = $this->signIn($this->user)->json('DELETE', 'return-plan/return-plan-entries/' . $returnPlanEntry->id, $body);
            $response->assertStatus(200);
        }
    }
}
