<?php

namespace App;

use App\Traits\HasSnowflakePrimary;
use OwenIt\Auditing\Contracts\Auditable;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Helper;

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
                'label' => Helper::trans('message.get-filters.sku-barcode'),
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
                        'label' => Helper::trans('message.get-filters.return-plan'),
                        'value' => 'return_plan',
                    ],
                    [
                        'label' => Helper::trans('message.get-filters.create-entry'),
                        'value' => 'create_entry',
                    ],
                    [
                        'label' => Helper::trans('message.get-filters.transfer-log'),
                        'value' => 'transfer_log',
                    ],
                    [
                        'label' => Helper::trans('message.get-filters.bulk-to-common'),
                        'value' => 'bulk_to_common',
                    ],
                    [
                        'label' => Helper::trans('message.get-filters.tracking-expire'),
                        'value' => 'tracking_expire',
                    ],
                    [
                        'label' => Helper::trans('message.get-filters.main'),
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
