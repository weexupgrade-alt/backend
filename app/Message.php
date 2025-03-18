<?php

namespace App;

use App\Traits\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * App\Message
 *
 * @property int $id
 * @property string $template
 * @property array $content
 * @property int $recipient_id
 * @property string $recipient_type
 * @property int $warehouse_id
 * @property string $read_at
 * @property string $namespace
 * @property string $status
 * @property string $order_no
 * @property string $tracking_no
 * @property string $SKU
 * @property string $barcode
 * @property string $original_barcode
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 */
class Message extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use SoftDeletes;
    use HasSnowflakePrimary;

    public const STATUS_UNREAD = 'unread';
    public const STATUS_READ = 'read';

    protected $casts = [
        'content' => 'array',
    ];

    public static function getFilters()
    {
        return [
            AppModel::warehouseFilter(),
            [
                'type' => 'text',
                'label' => 'filter_userid',
                'name' => 'filter_userid',
            ],
            [
                'type' => 'text',
                'label' => 'SKU/条码',
                'name' => 'multiSkuOrBarCode',
                'validations' => [
                    'isAlphanumericDash' => true
                ]
            ],
            [
                'type' => 'text',
                'label' => 'filter_position',
                'name' => 'filter_position',
                'validations' => [
                    'isAlphanumericDash' => true
                ]
            ],
            [
                'type' => 'select',
                'label' => 'namespace',
                'name' => 'namespace',
                'options' => [
                    [
                        'label' => '退仓计划',
                        'value' => 'return_plan',
                    ],
                    [
                        'label' => '头程创建',
                        'value' => 'create_entry',
                    ],
                    [
                        'label' => '小包商品储位转移',
                        'value' => 'transfer_log',
                    ],
                    [
                        'label' => '换标上架',
                        'value' => 'bulk_to_common',
                    ],
                    [
                        'label' => 'Tracking销毁提醒',
                        'value' => 'tracking_expire',
                    ],
                    [
                        'label' => '其他',
                        'value' => 'main',
                    ],
                ],
            ],
            [
              'type' => 'select',
              'label' => 'status',
              'name' => 'status',
              'options' => 'enums.message.state',
            ],
            AppModel::filterDate(),
        ];
    }
}
