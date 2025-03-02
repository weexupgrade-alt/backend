<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * App\Models\AdminLogin
 *
 * @property int $id
 * @property int $admin_id
 * @property string $source
 * @property string $last_login
 * @property string $jwt_id
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @method static \Database\Factories\AdminLoginFactory factory(...$parameters)
 */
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
