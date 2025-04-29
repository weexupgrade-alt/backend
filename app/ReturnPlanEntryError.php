<?php

namespace App;

use App\Events\StateMachineAfterEvent;
use App\Exceptions\ChargeException;
use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
use App\Observers\UserDisableObserver;
use App\Services\Business\Charge\Manager\ChargeManager;
use App\Services\Business\Charge\Manager\ReturnPlanEntryErrorManager;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use App\Helper;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\ReturnPlanEntryError
 *
 * @property ReturnPlanEntry|null $entry
 * @property ReturnPlanEntryBox|null $entryBox
 * @property int $id
 * @property int|null $entry_id
 * @property int|null $user_id
 * @property string $state
 * @property string $barcode
 * @property int $count
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $new_barcode
 * @property array|null $images
 * @property string|null $tracking
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property string|null $claim_state
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\ChargeDetail[] $chargeDetails
 * @property-read int|null $charge_details_count
 * @property-read mixed $actions
 * @property-read mixed $currency
 * @property-read mixed $warehouse_id
 * @property-read \App\WarehouseStorageBox|null $storageBox
 * @property-read \App\User|null $user
 */
class ReturnPlanEntryError extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use SoftDeletes;

    private $chargeManager = null;

    public const STATE_DISCARDED = 'discarded';
    public const STATE_BARCODE_CHANGED = 'barcode_changed';
    public const STATE_BARCODE_CLAIMED = 'barcode_claimed';
    public const STATE_WAITING_FOR_BARCODE_CHANGE = 'waiting_for_barcode_change'; //换标等待处理：等待仓库进行上架
    public const STATE_WAITING_FOR_PROCESS = 'waiting_for_process';
    public const STATE_WAITING_FOR_TAKE_PHOTO = 'waiting_for_take_photo';
    public const STATE_PHOTO_TAKEN = 'photo_taken';

    //异常货物认领
    public const CLAIM_STATE_NEW_CLAIM = 'new_claim';             //新增认领： 新建产品时存在同条码的异常货物记录
    public const CLAIM_STATE_START_CLAIM = 'start_claim';         //开始认领： host开始操作异常货物记录进行上架
    public const CLAIM_STATE_END_CLAIM = 'end_claimed';           //结束认领： 认领完成

    protected $casts = [
        'images' => 'array',
    ];

    public static function getFilters()
    {
        return [
            AppModel::warehouseFilter(),
            [
                'type' => 'text',
                'label' => 'user_id',
                'name' => 'queryUserId',
            ],
            [
                'type' => 'text',
                'label' => 'tracking_no',
                'name' => 'queryTrackingNo',
                'validations' => [
                    'isAlphanumericDashSpace' => true
                ]
            ],
            AppModel::filterDate(),
        ];
    }
    protected $appends = [
        'currency',
        'actions',
    ];

    public function generateTags(): array
    {
        //记录当前请求的批次uuid到tags里，方便关联分析串联审计日志
        // 订单号, 请求批次uuid,操作人名称，操作人角色名
        return [
            $this->user_id . '-' . $this->id,
            implode(',', Helper::getCurrentRequestUUidAndUserAndRoleName()),
        ];
    }

    public function getActionsAttribute()
    {
        // discard 弃置
        // change-barcode 换标
        // take-photo 拍照

        // claim 认领上架
        // change-barcode 换标上架
        // upload-photo 拍照上传
        // discard 弃置

        if (starts_with(\Route::currentRouteName(), 'admin')) {
            return $this->getAdminActions();
        } else {
            return $this->getUserActions();
        }
    }

    public function getAdminActions()
    {
        $actions = [];
        if ($this->state == static::STATE_WAITING_FOR_BARCODE_CHANGE) {
            $actions = array_merge($actions, ['change-barcode']);
        }

        if ($this->state != static::STATE_DISCARDED && $this->state != static::STATE_WAITING_FOR_BARCODE_CHANGE) {
            $actions = array_merge($actions, ['discard']);
        }

        if ($this->state == static::STATE_WAITING_FOR_TAKE_PHOTO) {
            $actions = array_merge($actions, ['upload-photo']);
        }

        if ($this->claim_state == static::CLAIM_STATE_NEW_CLAIM) {
            $actions = array_merge($actions, ['claim']);
        }

        return $actions;
    }

    public function getUserActions()
    {
        $actions = [];

        if (
            in_array($this->state, [
                static::STATE_WAITING_FOR_PROCESS,
                static::STATE_WAITING_FOR_TAKE_PHOTO,
                static::STATE_PHOTO_TAKEN,
                static::STATE_WAITING_FOR_BARCODE_CHANGE,
            ])
        ) {
            $actions = array_merge($actions, ['discard', 'change-barcode','take-photo']);
        }
        return $actions;
    }

    public function getWarehouseIdAttribute()
    {
        // 如果头程存在
        $entry = $this->entry;
        if (isset($entry)) {
            // 通过头程仓库获取币种参数
            return $entry->warehouse_id;
        }
        $entryBox = $this->entryBox;
        if (isset($entryBox)) {
            // 如果头程箱子存在，
            $entry = $entryBox->entry;
            if (isset($entry)) {
                // 通过头程仓库获取币种参数
                return $entry->warehouse_id;
            }
        }
        throw new LogicException(Helper::trans('return-plan-entry-error.get-warehouse-id.not-found'));
    }
    public function getCurrencyAttribute()
    {
        return Warehouse::getCurrencyForWarehouseId($this->warehouse_id);
    }

    public function scopeWaitingForProcess($query)
    {
        $query->whereIn('state', [
            static::STATE_WAITING_FOR_PROCESS,
            static::STATE_WAITING_FOR_TAKE_PHOTO,
            static::STATE_PHOTO_TAKEN,
            static::STATE_WAITING_FOR_BARCODE_CHANGE,
        ]);
    }

    public function scopeFinished($query)
    {
        $query->whereIn('state', [
            static::STATE_BARCODE_CHANGED,
            static::STATE_DISCARDED,
            static::STATE_BARCODE_CLAIMED,
        ]);
    }

    public function entry()
    {
        return $this->belongsTo(ReturnPlanEntry::class, 'entry_id');
    }

    public function entryBox()
    {
        return $this->belongsTo(
            ReturnPlanEntryBox::class,
            'tracking',
            'trackingNumber'
        );
    }

    public function storageBox()
    {
        return $this->belongsTo(
            WarehouseStorageBox::class,
            'tracking',
            'tracking_no'
        )->withTrashed();
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function chargeDetails()
    {
        return $this->morphMany(ChargeDetail::class, 'chargeable');
    }

    // 请求拍照
    public function requestTakePhoto()
    {
        $this->state = static::STATE_WAITING_FOR_TAKE_PHOTO;
        $this->save();
    }

    // 换标
    public function changeBarcode($newBarcode)
    {
        DB::transaction(function () use ($newBarcode) {
            try {
                // 旧条码必须不存在于产品列表
                $commodity = Commodity::query()
                    ->where('barCode', $this->barcode)
                    ->where('user_id', $this->user_id)
                    ->first();
                if (!is_null($commodity)) {
                    throw new LogicException(Helper::trans('return-plan-entry-error.change-barcode.normal-product', [
                        'barcode' => $this->barcode
                    ]));
                }

                // 新条码必须存在于产品列表
                $newCommodity = Commodity::query()
                    ->where('barCode', $newBarcode)
                    ->where('user_id', $this->user_id)
                    ->first();
                if (is_null($newCommodity)) {
                    throw new LogicException(Helper::trans('return-plan-entry-error.change-barcode.product-not-exist', [
                        'barcode' => $newBarcode
                    ]));
                }

                $this->state = static::STATE_WAITING_FOR_BARCODE_CHANGE;
                $this->new_barcode = $newBarcode;
                $this->save();
            } catch (LogicException | UserStatementException | ChargeException $exception) {
                throw new LogicException(Helper::trans("exceptions.common.message", [
                    'message' => $exception->getMessage()
                ]));
            }
        });
    }

    // 弃置
    public function discard()
    {
        DB::transaction(function () {
            try {
                $commodity = Commodity::where('barCode', $this->barcode)->where('user_id', $this->user_id)->first();

                if (!is_null($commodity)) {
                    throw new LogicException(Helper::trans('return-plan-entry-error.discard.normal-product', [
                        'barcode' => $this->barcode
                    ]));
                }

                $this->state = static::STATE_DISCARDED;
                $this->save();

                // 计费以及扣费
                $this->doCharge([ChargeManager::getChargeName('CHARGE_NAME_DISCARD')]);
            } catch (UserStatementException $exception) {
                throw new LogicException(Helper::trans("exceptions.common.message", [
                    'message' => $exception->getMessage()
                ]));
            }
        });
    }

    // 确认拍照
    public function photoTaken($images)
    {
        DB::transaction(function () use ($images) {
            try {
                $this->images = $images;
                $this->state = static::STATE_PHOTO_TAKEN;
                $this->save();

                // 计费以及扣费
                $this->doCharge([ChargeManager::getChargeName('CHARGE_NAME_TAKE_PHOTO')]);
            } catch (UserStatementException $exception) {
                throw new LogicException(Helper::trans("exceptions.common.message", [
                    'message' => $exception->getMessage()
                ]));
            }
        });
    }

    public function doCharge($type, $term = null, $hasBill = false)
    {
        $chargeManager = $this->getChargeManager();
        $chargeManager->setMeta(['warehouse_id' => $this->warehouse_id]);
        $chargeManager->setChargeType($type);
        $chargeManager->doCharge($term, $hasBill);
    }

    // IChargeable implements
    public function getChargeManager()
    {
        if (!$this->chargeManager) {
            $this->chargeManager = new ReturnPlanEntryErrorManager($this);
        }
        return $this->chargeManager;
    }

    // IChargeable implements
    public function getOrderId()
    {
        return null;
    }

    public static function build($unExistBarcodes, $userId, $tracking, $warehouseId)
    {
        foreach ($unExistBarcodes as $unExistBarcode) {
            $entryError = new self();
            $entryError->barcode = $unExistBarcode['barcode'];
            $entryError->tracking = $tracking;
            $entryError->count = $unExistBarcode['count'];
            $entryError->user_id = $userId;
            $entryError->save();

            if ($userId) {
                // ReturnPlanEntryError 没有 EntryId 因此用 Tracking 代替 EntryId
                MessageHelper::createReturnPlanErrorCreatedMessage(
                    $userId,
                    $tracking,
                    $warehouseId
                );
            }
        }
    }

    public static function boot()
    {
        parent::boot();
        static::addGlobalScope(new \App\Scopes\DataAccessScope());
        self::observe(UserDisableObserver::class);

        self::updated(function ($model) {
            // 在状态变动之后注册一个事件来进行一些相对于的控制
            // 监控下状态的变动
            event(new StateMachineAfterEvent($model, static::class, '', $model->state));
        });
    }
}
