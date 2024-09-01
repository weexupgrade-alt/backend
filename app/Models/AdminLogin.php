<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class AdminLogin extends Model
{
    use SoftDeletes;
    use HasFactory;

    protected $fillable = [
        'source',
        'last_login',
        'jwt_id',
        'admin_id',
    ];
}
