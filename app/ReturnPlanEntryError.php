<?php

namespace App;

use App\Exceptions\ChargeException;
use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
use App\Observers\UserDisableObserver;
use App\Services\Charge\Manager\ChargeManager;
use App\Services\Charge\Manager\ReturnPlanEntryErrorManager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Support\Facades\DB;
use OwenIt\Auditing\Contracts\Auditable;

class ReturnPlanEntryError extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasSnowflakePrimary;
    use SoftDeletes;

    private $chargeManager = null;

    public const STATE_DISCARDED = 'discarded';
    public const STATE_BARCODE_CHANGED = 'barcode_changed';
    public const STATE_WAITING_FOR_PROCESS = 'waiting_for_process';
    public const STATE_WAITING_FOR_TAKE_PHOTO = 'waiting_for_take_photo';
    public const STATE_PHOTO_TAKEN = 'photo_taken';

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
    protected $appends = ['currency'];

    public function getCurrencyAttribute()
    {
        // 如果头程存在
        $entry = $this->entry;
        if (isset($entry)) {
            // 通过头程仓库获取币种参数
            $warehouseId = $entry->warehouse_id;
            return Warehouse::getCurrencyForWarehouseId($warehouseId);
        }
        $entryBox = $this->entryBox;
        if (isset($entryBox)) {
            // 如果头程箱子存在，
            $entry = $entryBox->entry;
            if (isset($entry)) {
                // 通过头程仓库获取币种参数
                $warehouseId = $entry->warehouse_id;
                return Warehouse::getCurrencyForWarehouseId($warehouseId);
            }
        }
        throw new \LogicException('未查找到关联头程');
    }

    public function scopeWaitingForProcess($query)
    {
        $query->whereIn('state', [
            static::STATE_WAITING_FOR_PROCESS,
            static::STATE_WAITING_FOR_TAKE_PHOTO,
            static::STATE_PHOTO_TAKEN,
        ]);
    }

    public function scopeFinished($query)
    {
        $query->whereIn('state', [
            static::STATE_BARCODE_CHANGED,
            static::STATE_DISCARDED,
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
            BulkStorageBox::class,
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
                $box = BulkStorageBox::withTrashed()
                    ->where('tracking_no', $this->tracking)
                    ->first();

                if (!$box) {
                    throw new LogicException(
                        $this->tracking . ' 不存在，无法换标'
                    );
                }

                $warehouseId = $box->container->warehouse_id;

                // 旧条码必须不存在于产品列表
                $commodity = BulkCommodity::query()
                    ->where('barCode', $this->barcode)
                    ->where('user_id', $this->user_id)
                    ->first();
                if (!is_null($commodity)) {
                    throw new LogicException(
                        $this->barcode . ' 正常产品，无法换标'
                    );
                }

                // 新条码必须存在于产品列表
                $newCommodity = BulkCommodity::query()
                    ->where('barCode', $newBarcode)
                    ->where('user_id', $this->user_id)
                    ->first();
                if (is_null($newCommodity)) {
                    throw new LogicException(
                        $newBarcode . ' 产品不存在，请确认'
                    );
                }

                // 新条码对应的产品增加库存
                $newCommodity->transferCount = $this->count;
                $manager = $newCommodity->getInventoryManager(
                    InventoryLog::CHANGE_METHOD_RETURN_PLAN_ERROR
                );
                $manager->setExternalData([
                    'tracking' => $this->tracking,
                    'warehouse_id' => $warehouseId,
                ]);
                $manager->setMeta(['action' => 'error-change-bar-code']);
                $manager->doInventory();

                $this->state = static::STATE_BARCODE_CHANGED;
                $this->new_barcode = $newBarcode;
                $this->save();

                // 计费以及扣费
                $this->doCharge([ChargeManager::getChargeName('CHARGE_NAME_CHANGE_BARCODE')]);
            } catch (LogicException | UserStatementException | ChargeException $exception) {
                throw new LogicException($exception->getMessage());
            }
        });
    }

    // 弃置
    public function discard()
    {
        DB::transaction(function () {
            try {
                $commodity = BulkCommodity::where('barCode', $this->barcode)->where('user_id', $this->user_id)->first();

                if (!is_null($commodity)) {
                    throw new LogicException($this->barcode . " 正常产品，无法弃置");
                }

                $this->state = static::STATE_DISCARDED;
                $this->save();

                // 计费以及扣费
                $this->doCharge([ChargeManager::getChargeName('CHARGE_NAME_DISCARD')]);
            } catch (UserStatementException $exception) {
                throw new LogicException($exception->getMessage());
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
                throw new LogicException($exception->getMessage());
            }
        });
    }

    public function doCharge($type, $term = null, $hasBill = false)
    {
        $chargeManager = $this->getChargeManager();
        $chargeManager->setMeta(['warehouse_id' => 0]);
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

    public function hasImages()
    {
        return !is_null($this->images);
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
    }
}
