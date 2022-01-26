<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Kra8\Snowflake\HasSnowflakePrimary;

class ShopifyToken extends Model
{
    use HasSnowflakePrimary;
    protected $table = 'shopify_tokens';
    protected $fillable = [
        'user_id',
        'shop_url',
        'access_token',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }
}
