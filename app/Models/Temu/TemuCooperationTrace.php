<?php

namespace App\Models\Temu;

use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Abstract\TemuService;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Business\TemuCooperationService;
use App\Traits\HasSnowflakePrimary;
use App\Traits\StateMachine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * Class TemuCooperationTrace
 *
 * @package App\Models\Temu
 * @property int $id
 * @property string $intention_trace_sn
 * @property string $cw_provider_code
 * @property string $cw_provider_name
 * @property string $platform
 * @property array $cw_warehouse_code_list
 * @property array $cw_warehouse_name_list
 * @property array $service_needs
 * @property string $main_category
 * @property string $contact_name
 * @property string $contact_phone
 * @property float $cargo_volume
 * @property string $remark
 * @property string $interface_type
 * @property string $source_app_key
 * @property string $target_app_key
 * @property string $scene_id
 * @property string $sign
 * @property string $state 跟进状态
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read int $status
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\StateMachineLog[] $stateLogs
 * @property-read int|null $state_logs_count
 */
class TemuCooperationTrace extends Model implements Auditable
{
    use AuditableTrait;
    use SoftDeletes;
    use StateMachine;
    use HasSnowflakePrimary;

    public const STATE_DRAFT = 'draft';
    public const STATE_CREATED = 'created';
    public const STATE_NOT_COOPERATED = 'not_cooperated';
    public const STATE_ACCEPTED = 'accepted';

    public const STATE_COMPLETED = 'completed';


    protected $fillable = [
        'intention_trace_sn',       // 合作意向凭证号，主键
        'cw_provider_code',         // 服务商 code
        'cw_provider_name',         // 服务商名称
        'platform',                 // 平台, 默认 "Temu"
        'cw_warehouse_code_list',   // 合作仓的实际仓库代码列表
        'cw_warehouse_name_list',   // 合作仓的实际仓库名称列表
        'service_needs',            // 服务需求：头程(1)，海外仓(2)
        'main_category',            // 主营品类描述
        'contact_name',             // 卖家物流联系人（加密字段，详见加密字段说明）
        'contact_phone',            // 卖家物流联系电话（加密字段，详见加密字段说明）
        'cargo_volume',             // 预计补货体积，单位立方分米
        'remark',                   // 备注
        'interface_type',           // 形如：bg.certified.warehouse.token.verify
        'source_app_key',           // 业务方 key，对接仓不用关注，可以忽略
        'target_app_key',           // 对接仓 key，对接仓不用关注，可以忽略
        'scene_id',                 // Temu 开平分配的场景，对接仓不用关注
        'sign',                     // 签名
        'state'                     // 状态
    ];


    /**
     * 以下字段都是数组类型
     * [1,2]
     */
    protected $casts = [
        'cw_warehouse_code_list' => 'array',
        'cw_warehouse_name_list' => 'array',
        'service_needs' => 'array',
    ];


    /**
     * 状态列表
     * @return array
     */
    public static function getStatesList(): array
    {
        return [
            self::STATE_CREATED,
            self::STATE_NOT_COOPERATED,
            self::STATE_ACCEPTED,
            self::STATE_COMPLETED,
        ];
    }

    /**
     * 状态映射
     * 100 服务商销售跟进中 服务商收到合作意向信息后推送该状态
     * 101 未合作 若合作未达成时推送该状态
     * 102 合同签署完成 商家与服务商合同签署完成后推送该状态
     * 103 账号创建完成 商家在服务商系统内完成账号创建后推送该状
     * @param $state
     * @return int
     */
    public static function getStateMapCode($state): int
    {
        $map = [
            self::STATE_DRAFT => 0,
            self::STATE_CREATED => 100,
            self::STATE_NOT_COOPERATED => 101,
            self::STATE_ACCEPTED => 102,
            self::STATE_COMPLETED => 103,
        ];

        return $map[$state];
    }


    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $events = [
            [
                'name' => 'create',
                'from' => static::STATE_DRAFT,
                'to' => static::STATE_CREATED,
                'after' => function () {
                    $this->notify(static::STATE_DRAFT, static::STATE_CREATED);
                }
            ],
            [
                'name' => 'not_cooperated',
                'from' => static::STATE_CREATED,
                'to' => static::STATE_NOT_COOPERATED,
            ],
            [
                'name' => 'accept',
                'from' => static::STATE_CREATED,
                'to' => static::STATE_ACCEPTED,
            ],
            [
                'name' => 'complete',
                'from' => static::STATE_ACCEPTED,
                'to' => static::STATE_COMPLETED,
            ]
        ];
        $this->createMachine(self::getStatesList(), self::STATE_DRAFT, $events);
    }


    /**
     * 状态码 getter
     * @return int
     */
    public function getStatusAttribute(): int
    {
        return self::getStateMapCode($this->currentState());
    }


    /**
     * 通知 temu 合作意向状态变更
     * @param $form
     * @param $to
     */
    public function notify($form, $to): void
    {
        /** @var TemuCooperationService $service */
        $service = TemuService::getService(self::class);

        $service->notifyCooperation($form, $to, $this);
    }
}
