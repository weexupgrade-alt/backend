<?php

namespace App;

use App\Helper;
use App\Observers\UserDisableObserver;
use App\Services\Charge\Manager\SupportTicketManager;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\SupportTicket
 *
 * @property int $id
 * @property string $sender_id
 * @property string $receiver_id
 * @property string $title
 * @property string $content
 * @property string $status
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property array $images
 * @property int $user_id
 * @property string $ticket_id
 * @property string|null $catgory
 * @property string|null $subcatgory
 * @property string|null $order_number
 * @property string|null $tracking_number
 * @property string|null $serial_number
 * @property int $compensate_status
 * @property int $notice_status
 * @property string|null $compensate_time
 * @property bool $main_ticket
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\ChargeDetail[] $chargeDetails
 * @property-read int|null $charge_details_count
 * @property-read mixed $human_status
 * @property-read mixed $order_amount
 * @property-read mixed $original_catgory
 * @property-read mixed $statement_amount
 * @property-read \App\User $user
 */
class SupportTicket extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use SoftDeletes;

    private $chargeManager = null;
    public $imageCount = 0;

    public const TICKET_CREATED = 'created';
    public const TICKET_SYSTEM_REPLY = 'system_reply';
    public const TICKET_CLIENT_REPLY = 'client_reply';
    public const TICKET_CLOSED = 'closed';
    public const TICKET_COMPENSATE = 'compensate';
    public const TICKET_COMPLETE = 'complete';

    protected $fillable = [
        'sender_id',
        'receiver_id',
        'title',
        'content',
        'images',
        'status',
        'ticket_id',
        'user_id',
        'catgory',
        'subcatgory',
        'order_number',
        'tracking_number',
        'serial_number',
        'compensate_status',
        'notice_status',
        'compensate_time',
        'main_ticket',
    ];

    protected $casts = [
        'main_ticket' => 'boolean',
    ];

    protected $appends = ['order_amount', 'statement_amount', 'original_catgory', 'human_status'];

    public static function getFilters()
    {
        return [
            [
                'type' => 'text',
                'label' => Helper::trans('support-ticket.get-filters.customer-id'),
                'name' => 'userId',
              ],
            [
              'type' => 'text',
              'label' => 'queryTicketId',
              'name' => 'queryTicketId',
              'validations' => [
                'isAlphanumericDash' => true
              ]
            ],
            [
              'type' => 'select',
              'label' => 'queryCatgory',
              'name' => 'queryCatgory',
              'clearable' => true,
              'options' => "models.support-ticket.category-option",
            ],
            [
              'type' => 'select',
              'label' => 'queryStatus',
              'name' => 'queryStatus',
              'clearable' => true,
              'options' => 'models.support-ticket.status-option',
            ],
            self::filterDate(),
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function chargeDetails()
    {
        return $this->morphMany(ChargeDetail::class, 'chargeable');
    }

    public function scopeTicketGroup($query, $ticket_id)
    {
        return $query->where('ticket_id', $ticket_id);
    }

    /**
     * @desc 获取图片地址时候自动转换为oss绝对路径
     *       兼容处理历史数据
     * @param $value
     * @return array
     */
    public function getImagesAttribute($value): array
    {
        if (is_null($value) || !json_decode($value)) {
            return [];
        }

        return array_filter(array_map(function ($item) {
            return $item && !is_array($item) ? Helper::ossUrl($item) : null;
        }, json_decode($value, true)));
    }

    /**
     * @desc 保存图片地址时候自动转换为oss相对路径
     * @param $value
     * @return void
     */
    public function setImagesAttribute($value): void
    {
        if (!empty($value)) {
            $value = is_array($value) ? $value : [$value];
            $images = array_map([Helper::class, 'ossPath'], $value);
            $this->attributes['images'] = json_encode($images);
        }
    }

    public function getHumanStatusAttribute()
    {
        switch ($this->status) {
            case self::TICKET_CREATED:
                return Helper::trans('support-ticket.human-status.waiting-process');
            case self::TICKET_SYSTEM_REPLY:
                return Helper::trans('support-ticket.human-status.admin-replied');
            case self::TICKET_CLIENT_REPLY:
                return Helper::trans('support-ticket.human-status.user-replied');
            case self::TICKET_CLOSED:
                return Helper::trans('support-ticket.human-status.closed');
            case self::TICKET_COMPENSATE:
                return Helper::trans('support-ticket.human-status.compensated');
            case self::TICKET_COMPLETE:
                return Helper::trans('support-ticket.human-status.completed');
            default:
                return Helper::trans('support-ticket.human-status.created');
        }
    }

    public static function calcTicketId($user_id)
    {
        $today = date('Ymd');
        $namespace = 'support_ticket' . $user_id . $today;

        $padLength = Incrementer::padLength(4);
        $id = str_pad(Incrementer::nextVal($namespace), $padLength, '0', STR_PAD_LEFT);

        return 'T-' . $today . '-' . $user_id . '-' . $id;
    }

    public function getOrderAmountAttribute()
    {
        $order = OutboundOrder::where('orderId', $this->order_number)->first();

        if ($order) {
            $priceTable = $order->price_table;
            return isset($priceTable['sum']) ? $priceTable['sum'] : 0;
        }

        $order = BulkOutboundOrder::where('orderId', $this->order_number)->first();

        if ($order) {
            $priceTable = $order->price_table;
            return isset($priceTable['sum']) ? $priceTable['sum'] : 0;
        }

        return 0;
    }

    public function getStatementAmountAttribute()
    {
        $statement = DeprecatedUserStatement::where('statementId', $this->serial_number)->first();

        if ($statement) {
            return $statement->in > 0 ? $statement->in : $statement->out;
        }

        return 0;
    }

    public function getOriginalCatgoryAttribute()
    {
        $catgory = '';
        $ticket = self::whereNotNull('catgory')
            ->where('ticket_id', $this->ticket_id)
            ->first();

        if (!$ticket) {
            return $catgory;
        }

        if ($ticket->subcatgory) {
            $catgory = $ticket->subcatgory;
        } else {
            $catgory = $ticket->catgory;
        }

        return $catgory;
    }

    public function hasFullDataAccess($currentWarehouse = null)
    {
        return app('admin_permission_guard')->can(
            "admin.support-tickets.full-access",
            $currentWarehouse
        );
    }

    public static function boot()
    {
        parent::boot();
        static::addGlobalScope(new \App\Scopes\DataAccessScope());
        self::observe(UserDisableObserver::class);
    }

    /**
     * 返回工单分类
     * @throws BindingResolutionException
     */
    public static function categories()
    {
        // @codingStandardsIgnoreStart
        return [
            'commodity-operation' => [
                'name' => Helper::trans('support-ticket.categories.commodity-operation', [], 'zh_CN'),
                'name_en' => Helper::trans('support-ticket.categories.commodity-operation', [], 'en_US'),
                'subCategories' => [
                    'commodity-operation-photograph' => [
                        'name' => Helper::trans('support-ticket.categories.commodity-operation-photograph', [], 'zh_CN'),
                        'name_en' => Helper::trans('support-ticket.categories.commodity-operation-photograph', [], 'en_US'),
                    ],
                    'commodity-operation-packaging-replacement' => [
                        'name' => Helper::trans('support-ticket.categories.commodity-operation-packaging-replacement', [], 'zh_CN'),
                        'name_en' => Helper::trans('support-ticket.categories.commodity-operation-packaging-replacement', [], 'en_US'),
                    ],
                    'commodity-operation-commodity-inspection' => [
                        'name' => Helper::trans('support-ticket.categories.commodity-operation-commodity-inspection', [], 'zh_CN'),
                        'name_en' => Helper::trans('support-ticket.categories.commodity-operation-commodity-inspection', [], 'en_US'),
                    ],
                    'commodity-operation-commodity-repair' => [
                        'name' => Helper::trans('support-ticket.categories.commodity-operation-commodity-repair', [], 'zh_CN'),
                        'name_en' => Helper::trans('support-ticket.categories.commodity-operation-commodity-repair', [], 'en_US'),
                    ],
                ]
            ],
            'expedited-shipping' => [
                'name' => Helper::trans('support-ticket.categories.expedited-shipping', [], 'zh_CN'),
                'name_en' => Helper::trans('support-ticket.categories.expedited-shipping', [], 'en_US'),
            ],
            'inventory-check' => [
                'name' => Helper::trans('support-ticket.categories.inventory-check', [], 'zh_CN'),
                'name_en' => Helper::trans('support-ticket.categories.inventory-check', [], 'en_US'),
            ],
            'feedback' => [
                'name' => Helper::trans('support-ticket.categories.feedback', [], 'zh_CN'),
                'name_en' => Helper::trans('support-ticket.categories.feedback', [], 'en_US'),
            ],
            'logistics-exception' => [
                'name' => Helper::trans('support-ticket.categories.logistics-exception', [], 'zh_CN'),
                'name_en' => Helper::trans('support-ticket.categories.logistics-exception', [], 'en_US'),
            ],
            'financial-issue' => [
                'name' => Helper::trans('support-ticket.categories.financial-issue', [], 'zh_CN'),
                'name_en' => Helper::trans('support-ticket.categories.financial-issue', [], 'en_US'),
            ],
            'wrong-or-damaged-shipment' => [
                'name' => Helper::trans('support-ticket.categories.wrong-or-damaged-shipment', [], 'zh_CN'),
                'name_en' => Helper::trans('support-ticket.categories.wrong-or-damaged-shipment', [], 'en_US'),
            ],
        ];
        // @codingStandardsIgnoreEnd
    }

    public function getCatgoryAttribute()
    {
        $catgory = $this->getRawOriginal('catgory');
        if ($catgory) {
            $catgory = Helper::trans('support-ticket.categories.' . $catgory);
        }

        return $catgory;
    }

    public function getSubcatgoryAttribute()
    {
        $subCatgory = $this->getRawOriginal('subcatgory');
        if ($subCatgory) {
            $subCatgory =  Helper::trans('support-ticket.categories.' . $subCatgory);
        }
        return $subCatgory;
    }
}
