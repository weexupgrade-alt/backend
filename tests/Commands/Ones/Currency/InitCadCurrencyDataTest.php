<?php

namespace Ones\Currency;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkStorageHistory;
use App\BulkWarehouseEntry;
use App\BulkWarehousesPutCommodityBatch;
use App\BulkWarehousesPutStorageBatch;
use App\BulkWarehouseStorage;
use App\ChargeDetail;
use App\Commodity;
use App\Models\WarehouseBindChannel;
use App\OrderAddress;
use App\OutboundOrder;
use App\ReturnOrder;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryBoxItem;
use App\Services\UserPanel\UserPanelService;
use App\Warehouse;
use App\WarehouseEntry;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Mockery\MockInterface;
use Tests\Traits\SignIn;

use function PHPUnit\Framework\assertEquals;

class InitCadCurrencyDataTest extends \Tests\TestCase
{
    // 回滚测试数据
    use DatabaseTransactions;
    // 方便生成fake数据
    use WithFaker;
    // 方便登录
    use SignIn;

    public int $warehouseId = 9;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->partialMock("user_panel", function (MockInterface $mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getOneDiscount')->withAnyArgs();
            $mock->shouldReceive('getDiscount')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
            $mock->shouldReceive('pay')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => '运费',
                    'name' => 'SHIPPING'
                ],
                [
                    'key' => 'CHARGE_NAME_SHIPPING_ADDITIONAL',
                    'chinese_name' => '运费附加费',
                    'name' => 'SHIPPING_ADDITIONAL'
                ],
                [
                    'key' => 'CHARGE_NAME_SIGCON',
                    'chinese_name' => '签收费',
                    'name' => 'SIGCON'
                ],
                [
                    'key' => 'CHARGE_NAME_HANDLE',
                    'chinese_name' => '处理费',
                    'name' => 'HANDLE'
                ],
                [
                    'key' => 'CHARGE_NAME_PACKING',
                    'chinese_name' => '包材费',
                    'name' => 'PACKING'
                ],
                [
                    'key' => 'CHARGE_NAME_SERVICE',
                    'chinese_name' => '服务费',
                    'name' => 'SERVICE'
                ],
                [
                    'key' => 'CHARGE_NAME_FUEL',
                    'chinese_name' => '燃油费',
                    'name' => 'FUEL'
                ],
                [
                    'key' => 'CHARGE_NAME_CHANGE_BARCODE',
                    'chinese_name' => '换标费',
                    'name' => 'CHANGE_BARCODE'
                ],
                [
                    'key' => 'CHARGE_NAME_LATE_PAYMENT',
                    'chinese_name' => '滞纳金',
                    'name' => 'LATE_PAYMENT'
                ],
                [
                    'key' => 'CHARGE_NAME_CATEGORY',
                    'chinese_name' => '品类费',
                    'name' => 'CATEGORY'
                ],
                [
                    'key' => 'CHARGE_NAME_STORAGE',
                    'chinese_name' => '仓储费',
                    'name' => 'STORAGE'
                ],
                [
                    'key' => 'CHARGE_NAME_STORAGE_BUSY_SEASON_ADDITIONAL',
                    'chinese_name' => '仓储旺季附加费',
                    'name' => 'STORAGE_BUSY_SEASON_ADDITIONAL'
                ],
                [
                    'key' => 'CHARGE_NAME_DISCARD',
                    'chinese_name' => '弃置费',
                    'name' => 'DISCARD'
                ],
                [
                    'key' => 'CHARGE_NAME_TAKE_PHOTO',
                    'chinese_name' => '拍照费',
                    'name' => 'TAKE_PHOTO'
                ],
                [
                    'key' => 'CHARGE_NAME_PICKUP_SELF',
                    'chinese_name' => '自提费',
                    'name' => 'PICKUP_SELF'
                ],
                [
                    'key' => 'CHARGE_NAME_CHECK',
                    'chinese_name' => '清点费',
                    'name' => 'CHECK'
                ],
                [
                    'key' => 'CHARGE_NAME_INBOUND_FIRST',
                    'chinese_name' => '优先入库费',
                    'name' => 'INBOUND_FIRST'
                ],
                [
                    'key' => 'CHARGE_NAME_OUTBOUND_FIRST',
                    'chinese_name' => '优先出库费',
                    'name' => 'OUTBOUND_FIRST'
                ],
                [
                    'key' => 'CHARGE_NAME_HANDLE_TIMEOUT',
                    'chinese_name' => '延迟处理费',
                    'name' => 'HANDLE_TIMEOUT'
                ],
                [
                    'key' => 'CHARGE_NAME_UNLOADING',
                    'chinese_name' => '卸柜费',
                    'name' => 'UNLOADING'
                ],
                [
                    'key' => 'CHARGE_NAME_LIVE_UNLOADING',
                    'chinese_name' => '当场卸柜费',
                    'name' => 'LIVE_UNLOADING'
                ],
                [
                    'key' => 'CHARGE_NAME_UNLOADING_BOXES',
                    'chinese_name' => '卸柜箱数附加费',
                    'name' => 'UNLOADING_BOXES'
                ],
                [
                    'key' => 'CHARGE_NAME_UNLOADING_SKUS',
                    'chinese_name' => '卸柜SKU附加费',
                    'name' => 'UNLOADING_SKUS'
                ],
                [
                    'key' => 'CHARGE_NAME_RESIDENCE',
                    'chinese_name' => '住宅地址附加费',
                    'name' => 'RESIDENCE'
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_LONG',
                    'chinese_name' => '超长附加费',
                    'name' => 'OVER_LONG'
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_WEIGHT',
                    'chinese_name' => '超重附加费',
                    'name' => 'OVER_WEIGHT'
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_LARGE',
                    'chinese_name' => '超大件附加费',
                    'name' => 'OVER_LARGE'
                ],
                [
                    'key' => 'CHARGE_NAME_ADDRESS_REMOTE',
                    'chinese_name' => '偏远地址附加费',
                    'name' => 'ADDRESS_REMOTE'
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_CHANNEL',
                    'chinese_name' => '超渠道附加费',
                    'name' => 'OVER_CHANNEL'
                ],
                [
                    'key' => 'CHARGE_NAME_ABNORMITY',
                    'chinese_name' => '异形附加费',
                    'name' => 'ABNORMITY'
                ],
                [
                    'key' => 'CHARGE_NAME_DANGER',
                    'chinese_name' => '危险品附加费',
                    'name' => 'DANGER'
                ],
                [
                    'key' => 'CHARGE_NAME_BUSY_SEASON',
                    'chinese_name' => '旺季附加费',
                    'name' => 'BUSY_SEASON'
                ],
                [
                    'key' => 'CHARGE_NAME_REFUSE_BACK',
                    'chinese_name' => '拒收/召回费',
                    'name' => 'REFUSE_BACK'
                ],
                [
                    'key' => 'CHARGE_NAME_RETURN_BACK',
                    'chinese_name' => '无法派送退回费',
                    'name' => 'RETURN_BACK'
                ],
                [
                    'key' => 'CHARGE_NAME_ADDRESS_CHARGE',
                    'chinese_name' => '地址校验更改费',
                    'name' => 'ADDRESS_CHARGE'
                ],
                [
                    'key' => 'CHARGE_NAME_CALSUR',
                    'chinese_name' => '加州地区附加费',
                    'name' => 'CALSUR'
                ]
            ]);
            $mock->shouldReceive('chargeForUserId')->withAnyArgs();
            $mock->shouldReceive('postStatementsNoBills')->withAnyArgs()->andReturn([
                'code' => 200,
                'message' => 'OK',
                'testSignal' => true,
                'data' => [
                    'page' => 1,
                    'per_page' => 1,
                    'total_count' => 1,
                    'statements' => [
                        [
                            'id' => 28,
                            'name' => 'UNLOADING',
                            'mode' => 'once',
                            'warehouse_id' => $this->warehouseId,
                            'identifier' => '535665235256807424',
                            'identifier_type' => 'App\WarehouseEntry',
                            'charged_at' => '2023-08-25T03:51:30.720Z',
                            'plan_amount' => 500.00,
                            'direction' => 'out',
                            'request_uuid' => '3721db40-644f-42c7-9933-42297914f615',
                            'bill_uuid' => '',
                            'billed_at' => '',
                            'plan_paid_at' => '',
                            'amount' => 500.00,
                            'paid_at' => '2023-08-25T03:51:31.024Z',
                            'meta' => [],
                            'currency' => 'USD',
                            'createdAt' => '2023-08-25T03:51:31.002Z',
                            'updatedAt' => '2023-08-25T03:51:31.024Z',
                            'deletedAt' => '',
                            'user_id' => 80000,
                            'statement_id' => 24,
                            'statement' => [
                                'statement_id' => 123,
                            ],
                            'schedule_id' => '',
                            'StatementId' => 24,
                        ],
                        [
                            'id' => 28,
                            'name' => 'UNLOADING',
                            'mode' => 'once',
                            'warehouse_id' => $this->warehouseId,
                            'identifier' => '536222847304077312',
                            'identifier_type' => BulkWarehouseEntry::class,
                            'charged_at' => '2023-08-25T03:51:30.720Z',
                            'plan_amount' => 500.00,
                            'direction' => 'out',
                            'request_uuid' => '3721db40-644f-42c7-9933-42297914f615',
                            'bill_uuid' => '',
                            'billed_at' => '',
                            'plan_paid_at' => '',
                            'amount' => 500.00,
                            'paid_at' => '2023-08-25T03:51:31.024Z',
                            'meta' => [],
                            'currency' => 'USD',
                            'createdAt' => '2023-08-25T03:51:31.002Z',
                            'updatedAt' => '2023-08-25T03:51:31.024Z',
                            'deletedAt' => '',
                            'user_id' => 80000,
                            'statement_id' => 24,
                            'statement' => [
                                'statement_id' => 123,
                            ],
                            'schedule_id' => '',
                            'StatementId' => 24,
                        ],
                        [
                            'id' => 28,
                            'name' => 'UNLOADING',
                            'mode' => 'once',
                            'warehouse_id' => $this->warehouseId,
                            'identifier' => '536237336116203520',
                            'identifier_type' => ReturnOrder::class,
                            'charged_at' => '2023-08-25T03:51:30.720Z',
                            'plan_amount' => 500.00,
                            'direction' => 'out',
                            'request_uuid' => '3721db40-644f-42c7-9933-42297914f615',
                            'bill_uuid' => '',
                            'billed_at' => '',
                            'plan_paid_at' => '',
                            'amount' => 500.00,
                            'paid_at' => '2023-08-25T03:51:31.024Z',
                            'meta' => [],
                            'currency' => 'USD',
                            'createdAt' => '2023-08-25T03:51:31.002Z',
                            'updatedAt' => '2023-08-25T03:51:31.024Z',
                            'deletedAt' => '',
                            'user_id' => 80000,
                            'statement_id' => 24,
                            'statement' => [
                                'statement_id' => 123,
                            ],
                            'schedule_id' => '',
                            'StatementId' => 24,
                        ],
                        [
                            'id' => 28,
                            'name' => 'UNLOADING',
                            'mode' => 'once',
                            'warehouse_id' => $this->warehouseId,
                            'identifier' => '536237336116203521',
                            'identifier_type' => OutboundOrder::class,
                            'charged_at' => '2023-08-25T03:51:30.720Z',
                            'plan_amount' => 500.00,
                            'direction' => 'out',
                            'request_uuid' => '3721db40-644f-42c7-9933-42297914f615',
                            'bill_uuid' => '',
                            'billed_at' => '',
                            'plan_paid_at' => '',
                            'amount' => 500.00,
                            'paid_at' => '2023-08-25T03:51:31.024Z',
                            'meta' => [],
                            'currency' => 'USD',
                            'createdAt' => '2023-08-25T03:51:31.002Z',
                            'updatedAt' => '2023-08-25T03:51:31.024Z',
                            'deletedAt' => '',
                            'user_id' => 80000,
                            'statement_id' => 24,
                            'statement' => [
                                'statement_id' => 123,
                            ],
                            'schedule_id' => '',
                            'StatementId' => 24,
                        ],
                        [
                            'id' => 28,
                            'name' => 'UNLOADING',
                            'mode' => 'once',
                            'warehouse_id' => $this->warehouseId,
                            'identifier' => '536237336116203522',
                            'identifier_type' => BulkOutboundOrder::class,
                            'charged_at' => '2023-08-25T03:51:30.720Z',
                            'plan_amount' => 500.00,
                            'direction' => 'out',
                            'request_uuid' => '3721db40-644f-42c7-9933-42297914f615',
                            'bill_uuid' => '',
                            'billed_at' => '',
                            'plan_paid_at' => '',
                            'amount' => 500.00,
                            'paid_at' => '2023-08-25T03:51:31.024Z',
                            'meta' => [],
                            'currency' => 'USD',
                            'createdAt' => '2023-08-25T03:51:31.002Z',
                            'updatedAt' => '2023-08-25T03:51:31.024Z',
                            'deletedAt' => '',
                            'user_id' => 80000,
                            'statement_id' => 24,
                            'statement' => [
                                'statement_id' => 123,
                            ],
                            'schedule_id' => '',
                            'StatementId' => 24,
                        ],
                        [
                            'id' => 28,
                            'name' => 'UNLOADING',
                            'mode' => 'once',
                            'warehouse_id' => $this->warehouseId,
                            'identifier' => '536237336116203523',
                            'identifier_type' => WarehousesStorageCommodity::class,
                            'charged_at' => '2023-08-25T03:51:30.720Z',
                            'plan_amount' => 500.00,
                            'direction' => 'out',
                            'request_uuid' => '3721db40-644f-42c7-9933-42297914f615',
                            'bill_uuid' => '',
                            'billed_at' => '',
                            'plan_paid_at' => '',
                            'amount' => 500.00,
                            'paid_at' => '2023-08-25T03:51:31.024Z',
                            'meta' => [],
                            'currency' => 'USD',
                            'createdAt' => '2023-08-25T03:51:31.002Z',
                            'updatedAt' => '2023-08-25T03:51:31.024Z',
                            'deletedAt' => '',
                            'user_id' => 80000,
                            'statement_id' => 24,
                            'statement' => [
                                'statement_id' => 123,
                            ],
                            'schedule_id' => '',
                            'StatementId' => 24,
                        ],
                        [
                            'id' => 28,
                            'name' => 'UNLOADING',
                            'mode' => 'once',
                            'warehouse_id' => $this->warehouseId,
                            'identifier' => '536237336116203524',
                            'identifier_type' => BulkWarehousesPutCommodityBatch::class,
                            'charged_at' => '2023-08-25T03:51:30.720Z',
                            'plan_amount' => 500.00,
                            'direction' => 'out',
                            'request_uuid' => '3721db40-644f-42c7-9933-42297914f615',
                            'bill_uuid' => '',
                            'billed_at' => '',
                            'plan_paid_at' => '',
                            'amount' => 500.00,
                            'paid_at' => '2023-08-25T03:51:31.024Z',
                            'meta' => [],
                            'currency' => 'USD',
                            'createdAt' => '2023-08-25T03:51:31.002Z',
                            'updatedAt' => '2023-08-25T03:51:31.024Z',
                            'deletedAt' => '',
                            'user_id' => 80000,
                            'statement_id' => 24,
                            'statement' => [
                                'statement_id' => 123,
                            ],
                            'schedule_id' => '',
                            'StatementId' => 24,
                        ],
                        [
                            'id' => 28,
                            'name' => 'UNLOADING',
                            'mode' => 'once',
                            'warehouse_id' => $this->warehouseId,
                            'identifier' => '536237336116203525',
                            'identifier_type' => BulkStorageHistory::class,
                            'charged_at' => '2023-08-25T03:51:30.720Z',
                            'plan_amount' => 500.00,
                            'direction' => 'out',
                            'request_uuid' => '3721db40-644f-42c7-9933-42297914f615',
                            'bill_uuid' => '',
                            'billed_at' => '',
                            'plan_paid_at' => '',
                            'amount' => 500.00,
                            'paid_at' => '2023-08-25T03:51:31.024Z',
                            'meta' => [],
                            'currency' => 'USD',
                            'createdAt' => '2023-08-25T03:51:31.002Z',
                            'updatedAt' => '2023-08-25T03:51:31.024Z',
                            'deletedAt' => '',
                            'user_id' => 80000,
                            'statement_id' => 24,
                            'statement' => [
                                'statement_id' => 123,
                            ],
                            'schedule_id' => '',
                            'StatementId' => 24,
                        ],
                        [
                            'id' => 28,
                            'name' => 'UNLOADING',
                            'mode' => 'once',
                            'warehouse_id' => $this->warehouseId,
                            'identifier' => '536237336116203526',
                            'identifier_type' => ReturnPlanEntry::class,
                            'charged_at' => '2023-08-25T03:51:30.720Z',
                            'plan_amount' => 500.00,
                            'direction' => 'out',
                            'request_uuid' => '3721db40-644f-42c7-9933-42297914f615',
                            'bill_uuid' => '',
                            'billed_at' => '',
                            'plan_paid_at' => '',
                            'amount' => 500.00,
                            'paid_at' => '2023-08-25T03:51:31.024Z',
                            'meta' => [],
                            'currency' => 'USD',
                            'createdAt' => '2023-08-25T03:51:31.002Z',
                            'updatedAt' => '2023-08-25T03:51:31.024Z',
                            'deletedAt' => '',
                            'user_id' => 80000,
                            'statement_id' => 24,
                            'statement' => [
                                'statement_id' => 123,
                            ],
                            'schedule_id' => '',
                            'StatementId' => 24,
                        ],
                    ],
                ]
            ]);
        });

        // 构建仓库数据
        factory(Warehouse::class)->create([
            'id' => 9,
            'currency' => Warehouse::CURRENCY_USD
        ]);

        // 构建测试数据
        // 退件计划（退仓订单）
        $commodity = factory(BulkCommodity::class)->create();
        $returnPlanEntry = factory(ReturnPlanEntry::class)->create([
            'id' => '536237336116203526',
            'warehouse_id' => $this->warehouseId,
            'currency' => Warehouse::CURRENCY_USD,
        ]);
        $returnPlanEntryBox = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $returnPlanEntry->id,
        ]);
        factory(ReturnPlanEntryBoxItem::class)->create([
            'box_id' => $returnPlanEntryBox->id,
            'commodity_id' => $commodity->id,
            'mounted_count' => 10,
            'count' => 10,
        ]);
        // 大宗储位
        $bulkCommodity = factory(BulkCommodity::class)->create();
        $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => $this->warehouseId,
        ]);
        $bulkStorageHistories = factory(BulkStorageHistory::class)->create([
            'id' => '536237336116203525',
            'container_id' => $bulkWarehouseStorage->id,
            'released_at' => null,
            'user_id' => 80000,
            'type' => BulkWarehouseStorage::TYPE_TRANSPORT_BOX,
            'currency' => Warehouse::CURRENCY_USD,
            'source' => 'bulk_warehouse_entry',
            'held_at' => now()->addDays(-70),
        ]);
        $bulkStorageBox = factory(BulkStorageBox::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
        ]);
        $bulkWarehousesPutStorageBatch = factory(BulkWarehousesPutStorageBatch::class)->create([
            'warehouse_id' => $this->warehouseId,
            'user_id' => 80000,
            'put_at' => now()->addDays(-70),
        ]);
        factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'mounted_count' => 10,
            'put_on_at' => now()->addDays(-70),
            'storage_batch_id' => $bulkWarehousesPutStorageBatch->id,
            'count' => 10,
            'box_id' => $bulkStorageBox->id,
        ]);
        factory(BulkWarehousesPutCommodityBatch::class)->create([
            'parent_batch_id' => $bulkWarehousesPutStorageBatch->id,
            'commodity_id' => $bulkCommodity->id,
            'created_at' => now()->addDays(-70),
            'currency' => Warehouse::CURRENCY_USD,
        ]);

        // 大宗的批次储位
        $bulkCommodity = factory(BulkCommodity::class)->create();
        $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => $this->warehouseId,
        ]);
        $bulkStorageHistories = factory(BulkStorageHistory::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
            'released_at' => null,
            'user_id' => 80000,
            'type' => BulkWarehouseStorage::TYPE_BOX,
            'currency' => Warehouse::CURRENCY_USD,
            'source' => 'bulk_warehouse_entry',
        ]);
        $bulkStorageBox = factory(BulkStorageBox::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
        ]);
        $bulkWarehousesPutStorageBatch = factory(BulkWarehousesPutStorageBatch::class)->create([
            'warehouse_id' => $this->warehouseId,
            'user_id' => 80000,
            'put_at' => now()->addDays(-70),
        ]);
        factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'mounted_count' => 10,
            'put_on_at' => now()->addDays(-70),
            'storage_batch_id' => $bulkWarehousesPutStorageBatch->id,
            'count' => 10,
            'box_id' => $bulkStorageBox->id,
        ]);
        factory(BulkWarehousesPutCommodityBatch::class)->create([
            'id' => '536237336116203524',
            'parent_batch_id' => $bulkWarehousesPutStorageBatch->id,
            'commodity_id' => $bulkCommodity->id,
            'created_at' => now()->addDays(-70),
            'currency' => Warehouse::CURRENCY_USD,
        ]);

        // 小包储位
        $commodity = factory(Commodity::class)->create();
        $warehouseStorage = factory(WarehousesStorage::class)->create([
            'warehouse_id' => $this->warehouseId,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        factory(WarehousesStorageCommodity::class)->create([
            'id' => '536237336116203523',
            'commodity_id' => $commodity->id,
            'user_id' => 80000,
            'released_at' => null,
            'mounted_count' => 10,
            'container_id' => $warehouseStorage->container_id,
            'warehouse_id' => $this->warehouseId,
            'put_on_at' => now()->addDays(-70),
            'currency' => Warehouse::CURRENCY_USD,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        // 构建大宗出库单
        factory(BulkOutboundOrder::class)->create([
            'id' => '536237336116203522',
            'shipping_channel_key' => 'UPS_GRD',
            'currency' => Warehouse::CURRENCY_USD,
            'warehouse_id' => $this->warehouseId,
            'type' => 'vc',
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => '536237336116203522',
            'orderable_type' => BulkOutboundOrder::class,
            'country' => 'CA',
            'contact_name' => 'zpc_cad',
            'street1' => 'test address',
            'city' => 'Toronto',
            'state' => 'On',
            'postal_code' => 'M5H 2N2'
        ]);

        // 构建小包出库单
        factory(OutboundOrder::class)->create([
            'id' => '536237336116203521',
            'shipping_channel_key' => 'POST_CAD',
            'currency' => Warehouse::CURRENCY_USD,
            'warehouse_id' => $this->warehouseId,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => '536237336116203521',
            'orderable_type' => OutboundOrder::class,
            'country' => 'CA',
            'contact_name' => 'zpc_cad',
            'street1' => 'test address',
            'city' => 'Toronto',
            'state' => 'On',
            'postal_code' => 'M5H 2N2'
        ]);

        // 构建退件订单
        factory(ReturnOrder::class)->create([
            'id' => '536237336116203520',
            'shipping_channel_key' => 'PAC_SS',
            'currency' => Warehouse::CURRENCY_USD,
            'warehouse_id' => $this->warehouseId,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => '536237336116203520',
            'orderable_type' => ReturnOrder::class,
            'country' => 'CA',
            'contact_name' => 'zpc_cad',
            'street1' => 'test address',
            'city' => 'Toronto',
            'state' => 'On',
            'postal_code' => 'M5H 2N2'
        ]);

        // 构建小包头程单
        factory(WarehouseEntry::class)->create([
            'id' => '535665235256807424',
            'warehouse_id' => $this->warehouseId,
            'currency' => Warehouse::CURRENCY_USD,
            'is_official_shipper' => false,
            'container_standard' => '40HQ',
            'entry_type' => 'full',
        ]);

        // 构建大宗头程入库单
        factory(BulkWarehouseEntry::class)->create([
            'id' => '536222847304077312',
            'warehouse_id' => $this->warehouseId,
            'currency' => Warehouse::CURRENCY_USD,
            'is_official_shipper' => false,
            'container_standard' => '40HQ',
            'entry_type' => 'full',
        ]);

        // 测试仓库绑定渠道初始化
        $this->artisan('ones:init-warehouse-bind-channel-key-data');

        // 初始化加币包材
        $this->artisan('ones:init-cad-packing-materials');
    }

    /**
     * 测试主体流程
     * @test
     * @group init-cad-currency-data-main-fail
     * @return void
     */
    public function testMain()
    {
        // 初始化仓库币种
        $this->artisan('ones:init-cad-currency-warehouse --warehouseId=' . $this->warehouseId);
        // 用户返还金额
        $this->artisan('ones:init-cad-currency-return-money --warehouseId=' . $this->warehouseId);
        // 重新扣费
        $this->artisan('ones:init-cad-currency-data --warehouseId=' . $this->warehouseId);

        // 验证头程单是否用加元重新扣费
        $chargeDetail = ChargeDetail::query()
            ->where('chargeable_id', '535665235256807424')
            ->where('chargeable_type', WarehouseEntry::class)
            ->where('currency', Warehouse::CURRENCY_CAD)
            ->first();
        $this->assertNotEmpty($chargeDetail);

        // 验证大宗头程单是否用加币重新扣费
        $chargeDetail = ChargeDetail::query()
            ->where('chargeable_id', '536222847304077312')
            ->where('chargeable_type', BulkWarehouseEntry::class)
            ->where('currency', Warehouse::CURRENCY_CAD)
            ->first();
        $this->assertNotEmpty($chargeDetail);

        // 验证小包出库单是否用加币重新计费
        $chargeDetail = ChargeDetail::query()
            ->where('chargeable_id', '536237336116203521')
            ->where('chargeable_type', OutboundOrder::class)
            ->where('currency', Warehouse::CURRENCY_CAD)
            ->first();
        $this->assertNotEmpty($chargeDetail);

        // 验证大宗出库单是否用加币重新计费
        $chargeDetail = ChargeDetail::query()
            ->where('chargeable_id', '536237336116203522')
            ->where('chargeable_type', BulkOutboundOrder::class)
            ->where('currency', Warehouse::CURRENCY_CAD)
            ->first();
        $this->assertNotEmpty($chargeDetail);

        // 验证小包储位重新计算
//        $chargeDetail = ChargeDetail::query()
//            ->where('chargeable_id', '536237336116203523')
//            ->where('chargeable_type', WarehousesStorageCommodity::class)
//            ->where('currency', Warehouse::CURRENCY_CAD)
//            ->first();
//        $this->assertNotEmpty($chargeDetail);

        // 大宗的批次储位
//        $chargeDetail = ChargeDetail::query()
//            ->where('chargeable_id', '536237336116203524')
//            ->where('chargeable_type', BulkWarehousesPutCommodityBatch::class)
//            ->where('currency', Warehouse::CURRENCY_CAD)
//            ->first();
//        $this->assertNotEmpty($chargeDetail);

        // 大宗储位
//        $chargeDetail = ChargeDetail::query()
//            ->where('chargeable_id', '536237336116203525')
//            ->where('chargeable_type', BulkStorageHistory::class)
//            ->where('currency', Warehouse::CURRENCY_CAD)
//            ->first();
//        $this->assertNotEmpty($chargeDetail);

        // 验证退件计划
        $chargeDetail = ChargeDetail::query()
            ->where('chargeable_id', '536237336116203526')
            ->where('chargeable_type', ReturnPlanEntry::class)
            ->where('currency', Warehouse::CURRENCY_CAD)
            ->first();
        $this->assertNotEmpty($chargeDetail);

        // 扣完费开始修改仓库对应渠道
        $this->artisan('ones:change-cad-warehouse-channel --warehouseId=' . $this->warehouseId);

        $bindModel = WarehouseBindChannel::query()
            ->where('channel_key', 'UPS_CAD_GRD')
            ->where('warehouse_id', $this->warehouseId)
            ->first();
        $this->assertNotEmpty($bindModel);

        // 运行修改订单币种脚本
        $this->artisan('ones:init-update-order-currency --warehouseId=' . $this->warehouseId);

        // 运行检查脚本
        $this->artisan('ones:check-init-cad-data');

        // 回滚订单
        $this->artisan('ones:init-update-order-currency --warehouseId=' . $this->warehouseId . ' --currency=USD');

        // 回滚重新扣费
        $this->artisan('ones:roll-back-cad-currency --warehouseId=' . $this->warehouseId);

        // 执行返还美元的回滚操作
        $this->artisan('ones:roll-back-cad-return-money');
    }
}
