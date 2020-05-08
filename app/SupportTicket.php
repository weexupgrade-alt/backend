<?php

namespace App;

use zgldh\QiniuStorage\QiniuStorage;
use OwenIt\Auditing\Contracts\Auditable;
use App\Services\Charge\Manager\SupportTicketManager;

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
 * @property string|null $images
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
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\ChargeDetail[] $chargeDetails
 * @property-read int|null $charge_details_count
 * @property-read \App\User $user
 * @method static \Illuminate\Database\Eloquent\Builder|\App\SupportTicket newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\SupportTicket newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\SupportTicket query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\SupportTicket ticketGroup($ticket_id)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\SupportTicket whereCatgory($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\SupportTicket whereCompensateStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\SupportTicket whereCompensateTime($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\SupportTicket whereContent($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\SupportTicket whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\SupportTicket whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\SupportTicket whereImages($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\SupportTicket whereNoticeStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\SupportTicket whereOrderNumber($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\SupportTicket whereReceiverId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\SupportTicket whereSenderId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\SupportTicket whereSerialNumber($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\SupportTicket whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\SupportTicket whereSubcatgory($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\SupportTicket whereTicketId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\SupportTicket whereTitle($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\SupportTicket whereTrackingNumber($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\SupportTicket whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\SupportTicket whereUserId($value)
 * @mixin \Eloquent
 */
class SupportTicket extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    private $chargeManager = null;
    public $imageCount = 0;

    const TICKET_CREATED = 'created';
    const TICKET_SYSTEM_REPLY = 'system_reply';
    const TICKET_CLIENT_REPLY = 'client_reply';
    const TICKET_CLOSED = 'closed';
    const TICKET_COMPENSATE = 'compensate';
    const TICKET_COMPLETE = 'complete';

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
    ];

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

    public function getImagesAttribute($value)
    {
        if (is_null($value)) {
            return [];
        }

        $images = [];

        foreach (json_decode($value) as $item) {
            $images[] = QiniuStorage::disk('qiniu')->downloadUrl($item);
        }

        return $images;
    }

    public function setImagesAttribute($value)
    {
        $this->attributes['images'] = json_encode($value);
    }

    public function humanStatus()
    {
        switch ($this->status) {
            case self::TICKET_CREATED:
                return '等待处理';
            case self::TICKET_SYSTEM_REPLY:
                return '管理员已回复';
            case self::TICKET_CLIENT_REPLY:
                return '用户已回复';
            case self::TICKET_CLOSED:
                return '已关闭';
            case self::TICKET_COMPENSATE:
                return '已赔付';
            case self::TICKET_COMPLETE:
                return '已完成';
            default:
                return '已创建';
        }
    }

    // IChargeable implements
    public function getChargeManager()
    {
        if (!$this->chargeManager) {
            $this->chargeManager = new SupportTicketManager($this);
        }
        return $this->chargeManager;
    }

    // IChargeable implements
    public function getOrderId()
    {
        return null;
    }

    public static function calcTicketId($user_id)
    {
        $today = date('Ymd');
        $namespace = 'support_ticket' . $user_id . $today;

        $id = str_pad(Incrementer::nextVal($namespace), 4, '0', STR_PAD_LEFT);

        return 'T-' . $today . '-' . $user_id . '-' . $id;
    }

    public function orderAmount()
    {
        $order = OutboundOrder::where('orderId', $this->order_number)->first();
        if ($order) {
            $priceTable = $order->price_table;
            return isset($priceTable['sum']) ? $priceTable['sum'] : 0;
        }

        $order = BulkOutboundOrder::where(
            'orderId',
            $this->order_number
        )->first();
        if ($order) {
            $priceTable = $order->price_table;
            return isset($priceTable['sum']) ? $priceTable['sum'] : 0;
        }

        return 0;
    }

    public function statementAmount()
    {
        $statement = UserStatement::where(
            'statementId',
            $this->serial_number
        )->first();
        if ($statement) {
            return $statement->in > 0 ? $statement->in : $statement->out;
        }

        return 0;
    }

    public function catgory()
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
    }
}
