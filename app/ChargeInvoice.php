<?php

namespace App;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\ChargeInvoice
 *
 * @property int $id
 * @property int $charge_order_id
 * @property int $user_id
 * @property string $invoice_type
 * @property string $company_name
 * @property string|null $tax_number
 * @property string|null $registration_number
 * @property string|null $company_address
 * @property string|null $email
 * @property string $invoice_status
 * @property string|null $invoice_file
 * @property int|null $reviewer_id
 * @property \Illuminate\Support\Carbon|null $review_time
 * @property string|null $review_comment
 * @property string|null $review_image
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \App\ChargeOrder $chargeOrder
 * @property-read \App\User $user
 * @property-read \App\AdminUser|null $reviewer
 */
class ChargeInvoice extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use SoftDeletes;

    protected $fillable = [
        'charge_order_id',
        'user_id',
        'invoice_type',
        'company_name',
        'tax_number',
        'registration_number',
        'company_address',
        'email',
        'invoice_status',
        'invoice_file',
        'reviewer_id',
        'review_time',
        'review_comment',
        'review_image',
    ];

    protected $casts = [
        'review_time' => 'datetime',
    ];

    public const INVOICE_TYPE_VAT = 'vat';
    public const INVOICE_TYPE_INVOICE = 'invoice';

    public const STATUS_PENDING = 'pending';
    public const STATUS_ISSUED = 'issued';
    public const STATUS_REJECTED = 'rejected';

    /**
     * Get the charge order that owns the invoice.
     */
    public function chargeOrder()
    {
        return $this->belongsTo(ChargeOrder::class);
    }

    /**
     * Get the user that owns the invoice.
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the reviewer that reviewed the invoice.
     */
    public function reviewer()
    {
        return $this->belongsTo(AdminUser::class, 'reviewer_id');
    }

    /**
     * Check if invoice is pending.
     */
    public function isPending()
    {
        return $this->invoice_status === self::STATUS_PENDING;
    }

    /**
     * Check if invoice is processing.
     */
    public function isRejected()
    {
        return $this->invoice_status === self::STATUS_REJECTED;
    }

    /**
     * Check if invoice is completed.
     */
    public function isIssued()
    {
        return $this->invoice_status === self::STATUS_ISSUED;
    }

    /**
     * Check if invoice is VAT type.
     */
    public function isVatInvoice()
    {
        return $this->invoice_type === self::INVOICE_TYPE_VAT;
    }

    /**
     * Check if invoice is Invoice type.
     */
    public function isInvoiceType()
    {
        return $this->invoice_type === self::INVOICE_TYPE_INVOICE;
    }

    public function getInvoiceFileAttribute($file)
    {
        return Helper::ossUrl($file);
    }

    public function setInvoiceFileAttribute($file): void
    {
        $this->attributes['invoice_file'] = Helper::ossPath($file);
    }

    public function getReviewImageAttribute($image)
    {
        return Helper::ossUrl($image);
    }

    public function setReviewImageAttribute($image): void
    {
        $this->attributes['review_image'] = Helper::ossPath($image);
    }

    public function humanState()
    {
        switch ($this->invoice_status) {
            case static::STATUS_PENDING:
                return Helper::trans('charge-invoice.human-state.pending');
            case static::STATUS_REJECTED:
                return Helper::trans('charge-invoice.human-state.rejected');
            case static::STATUS_ISSUED:
                return Helper::trans('charge-invoice.human-state.issued');
        }

        return '-';
    }

    public function humanType()
    {
        switch ($this->invoice_type) {
            case static::INVOICE_TYPE_VAT:
                return Helper::trans('charge-invoice.human-type.vat');
            case static::INVOICE_TYPE_INVOICE:
                return Helper::trans('charge-invoice.human-type.invoice');
        }

        return '-';
    }
}
