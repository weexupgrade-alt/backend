<?php

namespace App\Models\Temu;

use App\Audit;
use App\Traits\HasSnowflakePrimary;
use App\Traits\StateMachine;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Class TemuQueryCustomerLabelScanForm
 *
 * @package App\Models\Temu
 * @property int                     $id
 * @property string                  $scan_form_sn ScanForm单号
 * @property string                  $state        ScanForm状态
 * @property array                   $batch_list   批次列表
 * @property int|null                $manifest_id  Manifest ID
 * @property string|null             $fail_reason  失败原因
 * @property string                  $warehouse_code 仓库代码
 * @property Carbon|null             $created_at
 * @property Carbon|null             $updated_at
 * @property Carbon|null             $deleted_at
 * @property-read Collection|Audit[] $audits
 * @property-read int|null           $audits_count
 */
class TemuQueryCustomerLabelScanForm extends Model implements Auditable
{
    use HasSnowflakePrimary;
    use softDeletes;
    use AuditableTrait;
    use StateMachine;

    public const STATE_CREATING = 'creating'; // 创建中  0
    public const STATE_CREATED = 'created'; // 创建成功  10
    public const STATE_FAILED = 'failed'; // 创建失败    99

    protected $fillable = [
        'scan_form_sn',         // ScanForm单号
        'state',                // ScanForm状态
        'batch_list',           // 批次列表
        'manifest_id',          // Manifest ID
        'fail_reason',          // 失败原因
        'warehouse_code',       // 仓库代码
    ];

    protected $casts = [
        'batch_list' => 'array', // 批次列表
    ];

    public static function getStatesList(): array
    {
        return [
            self::STATE_CREATED,
            self::STATE_CREATING,
            self::STATE_FAILED,
        ];
    }


    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $events = [
            [
                'name' => 'created',
                'from' => static::STATE_CREATING,
                'to'   => static::STATE_CREATED,
            ],
            [
                'name' => 'failed',
                'from' => static::STATE_CREATING,
                'to'   => static::STATE_FAILED,
            ],
        ];

        $this->createMachine(self::getStatesList(), self::STATE_CREATING, $events);
    }
}
