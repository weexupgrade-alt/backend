<?php

namespace Tests\Feature;

use App\BulkCommodity;
use App\ReturnPlanEntryError;
use Tests\TestCase;
use Illuminate\Foundation\Testing\WithoutMiddleware;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\DatabaseTransactions;

class ReturnPlanWarehouseTest extends TestCase
{

    use DatabaseMigrations, WithoutMiddleware;

    public function testTruckWarehouse()
    {
        // 创建大宗商品
        $commodity = factory(BulkCommodity::class)->create();
        $barCode = $commodity->barCode;

        $tracking = 'test-tracking-number';

        $data = [
            'isTruck' => true,
            'tracking' => $tracking,
            'barcodes' => [
                [
                    'barcode' => $barCode,
                    'count' => 1
                ]

            ]
        ];

        $response = $this->patchJson(route('admin.return-plan-entries.warehouse'), $data);
        $response->assertSuccessful();

        $containerId = $response->json()['container_id'];

        $data = [
            'isTruck' => true,
            'tracking' => $tracking,
            'barcodes' => [
                [
                    'barcode' => $barCode,
                    'count' => 1
                ]

            ]
        ];

        $response = $this->patchJson(route('admin.return-plan-entries.warehouse'), $data);
        $response->assertSuccessful();

        $containerId2 = $response->json()['container_id'];

        $this->assertNotEquals($containerId, $containerId2);
    }

    /**
     * 退仓入库测试
     */
    public function testReturnPlanWarehouse()
    {
        // 创建大宗商品
        $commodity = factory(BulkCommodity::class)->create();
        $barCode = $commodity->barCode;

        $tracking = 'test-tracking-number';

        // 正常入库
        $data = [
            'tracking' => $tracking,
            'barcodes' => [
                [
                    'barcode' => $barCode,
                    'count' => 1
                ]

            ]
//            'unExistBarcodes' => [
//                [
//                    'barcode' => 'test-un-exist-1',
//                    'count' => '1'
//                ],
//                [
//                    'barcode' => 'test-un-exist-2',
//                    'count' => '2'
//                ],
//            ],
        ];

        $response = $this->patchJson(route('admin.return-plan-entries.warehouse'), $data);
        $response->assertSuccessful();

        // 部分异常入库
        $data = [
            'tracking' => $tracking,
            'barcodes' => [
                [
                    'barcode' => $barCode,
                    'count' => 1
                ]

            ],
            'unExistBarcodes' => [
                [
                    'barcode' => 'test-un-exist-1',
                    'count' => '1'
                ],
                [
                    'barcode' => 'test-un-exist-2',
                    'count' => '2'
                ],
            ],
        ];

        $response = $this->patchJson(route('admin.return-plan-entries.warehouse'), $data);
        $response->assertSuccessful();
        $this->assertDatabaseHas('return_plan_entry_errors', ['barcode' => 'test-un-exist-1', 'count' => 1]);

        //全部异常入库
        $data = [
            'tracking' => $tracking,
            'unExistBarcodes' => [
                [
                    'barcode' => 'test-un-exist-3',
                    'count' => '1'
                ],
                [
                    'barcode' => 'test-un-exist-4',
                    'count' => '2'
                ],
            ],
        ];

        $response = $this->patchJson(route('admin.return-plan-entries.warehouse'), $data);
        $response->assertSuccessful();
        $this->assertDatabaseHas('return_plan_entry_errors', ['barcode' => 'test-un-exist-3', 'count' => 1]);
    }
}
