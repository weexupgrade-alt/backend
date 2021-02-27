<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

class ShopifyToken extends Model
{
    protected $table = 'shopify_tokens';
    protected $fillable = [
        'user_id',
        'shop_url',
        'access_token',
    ];
}
