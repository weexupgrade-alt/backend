<?php

namespace App;

use App\Exceptions\LogicException;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Helper;
use App\Traits\HasSnowflakePrimary;
use App\Traits\StateMachine;
use Carbon\Carbon;
use Godruoyi\Snowflake\LaravelSequenceResolver;
use Godruoyi\Snowflake\Snowflake;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\InboundOrderBox
 *
 * @property \Illuminate\Database\Eloquent\Collection|\App\InboundOrderBoxItem[]|null $items
 * @property \App\InboundOrder $entry
 * @package App
 * @property int $id
 * @property string $boxId
 * @property int $entry_id
 * @property string $state
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property int|null $order_id
 * @property string $weight 重量
 * @property string $length 长
 * @property string $width 宽
 * @property string $height 高
 * @property string $tracking_no 追踪号
 * @property \Illuminate\Support\Carbon|null $tracking_at 签收填写tracking时间
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read int|null $items_count
 * @property-read \App\OutboundOrder|null $order
 */
class InboundOrderBox extends Model implements Auditable
{
    use HasSnowflakePrimary;
    use \OwenIt\Auditing\Auditable;
    use SoftDeletes;
    use StateMachine;

    public const STATE_DRAFT = 'draft'; // 草稿状态
    public const STATE_WAIT = 'waiting_check'; // 初始状态：未上架、未清点
    // 已签收 / received
    public const STATE_RECEIVED = 'received'; // 已签收
    public const STATE_STOCKTAKE = 'stock_take'; // 已清点
    public const STATE_CHECKED = 'checked'; // 已上架
    public const STATE_DISABLED = 'disabled';

    protected $fillable = ['boxId', 'id', 'entry_id', 'state'];

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $states = [
            self::STATE_DRAFT,
            self::STATE_WAIT,
            self::STATE_RECEIVED,
            self::STATE_STOCKTAKE,
            self::STATE_CHECKED,
            self::STATE_DISABLED,
        ];

        $defaultState = static::STATE_DRAFT;

        $events = [
            [
                'name' => 'confirm',
                'from' => [
                    static::STATE_DRAFT,
                    static::STATE_WAIT,
                ],
                'to' => static::STATE_WAIT,
            ],
            [
                'name' => 'receive',
                'from' => static::STATE_WAIT,
                'to' => static::STATE_RECEIVED,
            ],
            [
                'name' => 'stock_take',
                'from' => [
                    static::STATE_WAIT,
                    static::STATE_RECEIVED,
                ],
                'to' => static::STATE_STOCKTAKE,
            ],
            [
                'name' => 'checked',
                'from' => static::STATE_STOCKTAKE,
                'to' => static::STATE_CHECKED,
            ]
        ];

        $this->createMachine($states, $defaultState, $events);
    }

    //protected $table = 'v2_warehouse_entry_boxes';

    /**
     * 验证要创建或者修改的箱子以及物品数量是否过大
     */
    public static function validateTooManyBoxes($boxes)
    {
        $numberOfBoundaries = 0;
        foreach ($boxes as $value) {
            $boxCount = $value['count'];
            // 拿取箱子内不同产品数量
            $diffCommodityCount = collect($value['items'])->pluck('id')->unique()->count();
            $numberOfBoundaries += $boxCount * $diffCommodityCount + $boxCount;
        }

        if ($numberOfBoundaries > 2000) {
            throw new LogicException(Helper::trans('warehouse-entries.store.too-many-boxes'));
        }
    }

    /**
     * 头程创建及修改时 批量插入箱子以及箱子物品数据
     */
    public static function batchInboundBoxAndItems($warehouseEntry, $boxes, $boxState = null)
    {
        $warehouseEntryBoxModelName = InboundOrderBox::class;
        $warehouseEntryBoxItemModelName = InboundOrderBoxItem::class;

        // 这里需要手动生成雪花id
        $snowflake = new Snowflake(config('snowflake.datacenter_id'), config('snowflake.worker_id'));
        $snowflake->setSequenceResolver(new LaravelSequenceResolver(Cache::store('redis')));
        // 记录商品总数
        $itemCount = 0;
        $boxId = 0;
        foreach ($boxes as $value) {
            // 拿取箱子数量
            /** @var InboundOrderBox[] $boxTableData */
            $boxTableData = [];
            /** @var InboundOrderBoxItem[] $boxItemTableData */
            $boxItemTableData = [];
            // 批量生产箱子id
            for ($i = 0; $i < $value['count']; $i++) {
                $boxId += 1;
                $boxTableId = $snowflake->id();
                $boxTableData[] = new $warehouseEntryBoxModelName([
                    'id' => $boxTableId,
                    'entry_id' => $warehouseEntry->id,
                    'boxId' => $boxId,
                ]);

                foreach ($value['items'] as $item) {
                    $itemCount += $item['count'];
                    $boxItemTableId = $snowflake->id();
                    $boxItemTableData[] = new $warehouseEntryBoxItemModelName([
                        'id' => $boxItemTableId,
                        'box_id' => $boxTableId,
                        'commodity_id' => $item['id'],
                        'count' => $item['count'],
                    ]);
                }
            }

            // 批量插入箱子数据
            // 循环触发laravel事件
            foreach ($boxTableData as $model) {
                $model->batchInsertBeforeEvent();
                if ($boxState) {
                    $model->state = $boxState;
                }
            }
            collect($boxTableData)->chunk(100)->each(function ($chunk) use ($warehouseEntryBoxModelName) {
                $warehouseEntryBoxModelName::insert(
                    $chunk->map(function ($model) {
                        return array_merge($model->getAttributes(), [
                            'created_at' => Carbon::now(),
                            'updated_at' => Carbon::now(),
                        ]);
                    })->all()
                );
            });
            // 循环触发事件写入审计
            foreach ($boxTableData as $model) {
                $model->batchInsertAfterEvent();
            }

            // 批量插入箱子物品数据
            // 循环触发laravel事件
            foreach ($boxItemTableData as $model) {
                $model->batchInsertBeforeEvent();
            }
            collect($boxItemTableData)->chunk(100)->each(function ($chunk) use ($warehouseEntryBoxItemModelName) {
                $warehouseEntryBoxItemModelName::insert(
                    $chunk->map(function ($model) {
                        return array_merge($model->getAttributes(), [
                            'created_at' => Carbon::now(),
                            'updated_at' => Carbon::now(),
                        ]);
                    })->all()
                );
            });
            // 循环触发事件写入审计
            foreach ($boxItemTableData as $model) {
                $model->batchInsertAfterEvent();
            }
        }
        return $itemCount;
    }

    // 数据批量插入之前，模型调用此函数来手动调用对应laravel 事件
    public function batchInsertBeforeEvent(): void
    {
        event('eloquent.saving: ' . get_class($this), $this);
        event('eloquent.creating: ' . get_class($this), $this);
    }

    // 数据批量插入之后，模型调用此函数来手动调用对应laravel 事件
    public function batchInsertAfterEvent(): void
    {
        event('eloquent.created: ' . get_class($this), $this);
        event('eloquent.saved: ' . get_class($this), $this);
    }

    public static function boot()
    {
        parent::boot();

        self::saving(function (InboundOrderBox $model) {
            // 验证一下箱子ID 是否符合规范
            throw_if(
                !preg_match(GeneralParameterValidationParams::validateInboundBoxIdRequired()['rule'], $model->boxId),
                LogicException::class,
                GeneralParameterValidationParams::validateInboundBoxIdRequired()['message']
            );
        });

        self::updating(function (InboundOrderBox $model) {
            if ($model->getOriginal('state') === self::STATE_DISABLED) { //弃用的箱子一般不给update
                if (
                    !is_null($model->getOriginal('order_id'))
                    && is_null($model->order_id)
                    && $model->state === self::STATE_DISABLED
                ) {
                    //如果是把箱子去除发货订单绑定，并且保留弃用状态，那么就不阻止。
                } else {
                    throw new LogicException(Helper::trans('inbound-order-box.boot.entry-box-disabled', ['id' => $model->id]));
                }
            }
        });
    }

    public function generateTags(): array
    {
        //记录当前请求的批次uuid到tags里，方便关联分析串联审计日志
        // ASN编码, 请求批次uuid,操作人名称，操作人角色名
        return [
            /** @phpstan-ignore-next-line */
            $this->entry?->entryId,
            implode(',', Helper::getCurrentRequestUUidAndUserAndRoleName()),
        ];
    }


    public function items()
    {
        return $this->hasMany(InboundOrderBoxItem::class, 'box_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function entry()
    {
        return $this->belongsTo(InboundOrder::class, 'entry_id');
    }

    public function order()
    {
        return $this->belongsTo(OutboundOrder::class, 'order_id');
    }

    public function check()
    {
        if (in_array($this->state, [static::STATE_WAIT, static::STATE_STOCKTAKE])) {
            $this->state = static::STATE_CHECKED;
            $this->save();
        }
    }


    public function holdOrder($id = null)
    {
        $this->order_id = $id;
        $this->save();
    }

    public function validateTransport($boxItems, $shouldChecked = false)
    {
        foreach ($boxItems as $item) {
            $query = InboundOrderBoxItem::query();

            if ($shouldChecked) {
                $query = $query->whereHas('box', function ($q) {
                    $q->where('state', static::STATE_CHECKED);
                });
            }

            $item = $query->where('box_id', $this->id)
                ->where('commodity_id', $item['commodity_id'])
                ->where('mounted_count', $item['count'])
                ->first();
            if (!$item) {
                return false;
            }
        }

        return true;
    }

    public function disable()
    {
        if ($this->state !== self::STATE_CHECKED) {
            throw new LogicException(Helper::trans('inbound-order-box.disable.only-checked-can-disable', ['id' => $this->id]));
        }
        $this->state = self::STATE_DISABLED;
        $this->save();
    }
}
