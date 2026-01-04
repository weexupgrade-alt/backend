<?php

namespace App\Models;

use App\Helper;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Auditable as AuditableTrait;

class LabelChangeLog extends Model implements Auditable
{
    use AuditableTrait;
    use HasSnowflakePrimary;
    use SoftDeletes;

    protected $fillable = [
        'change_type',
        'orderable_type',
        'orderable_id',
        'label_md5',
        'label_image_url',
    ];

    /**
     * @desc 保存 label_image_url 时，将 oss 路径转换为相对路径
     * @param $value
     * @return void
     */
    public function setLabelImageUrlAttribute($value): void
    {
        if (str_contains($value, 'images-to-pdf')) {
            $this->attributes['label_image_url'] = $value;
        } else {
            $this->attributes['label_image_url'] = Helper::ossPath($value);
        }
    }
}
