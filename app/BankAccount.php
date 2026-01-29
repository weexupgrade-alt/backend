<?php

namespace App;

use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\BankAccount
 *
 * @property int $id
 * @property string $channel_name
 * @property string $account_info
 * @property array $supported_currencies
 * @property bool $is_active
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class BankAccount extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;

    protected $fillable = [
        'channel_name',
        'account_info',
        'supported_currencies',
        'is_active',
    ];

    protected $casts = [
        'supported_currencies' => 'array',
        'is_active' => 'boolean',
    ];

    public const CHANNEL_PUFA = 'pufa_bank';
    public const CHANNEL_NONGSHANG = 'nongshang_bank';
    public const CHANNEL_BOC = 'boc_bank';
    public const CHANNEL_CIB = 'cib_bank';
    public const CHANNEL_PUFA_USD = 'pufa_usd';
    public const CHANNEL_PAYONEER = 'payoneer';
    public const CHANNEL_OCBC = 'ocbc_bank';
    public const CHANNEL_JPMORGAN = 'jpmorgan_bank';

    /**
     * Get active bank accounts.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Get bank accounts by currency.
     */
    public function scopeByCurrency($query, $currency)
    {
        return $query->whereJsonContains('supported_currencies', $currency);
    }

    /**
     * Get bank accounts by channel name.
     */
    public function scopeByChannel($query, $channelName)
    {
        return $query->where('channel_name', $channelName);
    }

    /**
     * Check if the bank account supports a specific currency.
     */
    public function supportsCurrency($currency)
    {
        return in_array($currency, $this->supported_currencies);
    }

    /**
     * Get account info as array.
     */
    public function getAccountInfoArray()
    {
        return json_decode($this->account_info, true);
    }

    /**
     * Set account info from array.
     */
    public function setAccountInfoFromArray($info)
    {
        $this->account_info = json_encode($info, JSON_UNESCAPED_UNICODE);
    }
}
