<?php

namespace App;

use DB;
use App\Exceptions\ChargeException;
use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Services\Charge\Manager\ReturnPlanEntryErrorManager;
use App\Services\Charge\Manager\ChargeManager;
use App\Services\Charge\IChargeable;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\ReturnPlanEntryError
 *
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
 * @property string|null $deleted_at
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\ChargeDetail[] $chargeDetails
 * @property-read int|null $charge_details_count
 * @property-read \App\ReturnPlanEntry|null $entry
 * @property-read \App\ReturnPlanEntryBox|null $entryBox
 * @property-read \App\BulkStorageBox|null $storageBox
 * @property-read \App\User|null $user
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ReturnPlanEntryError finished()
 * @method static bool|null forceDelete()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ReturnPlanEntryError newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ReturnPlanEntryError newQuery()
 * @method static \Illuminate\Database\Query\Builder|\App\ReturnPlanEntryError onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ReturnPlanEntryError query()
 * @method static bool|null restore()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ReturnPlanEntryError waitingForProcess()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ReturnPlanEntryError whereBarcode($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ReturnPlanEntryError whereCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ReturnPlanEntryError whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ReturnPlanEntryError whereDeletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ReturnPlanEntryError whereEntryId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ReturnPlanEntryError whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ReturnPlanEntryError whereImages($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ReturnPlanEntryError whereNewBarcode($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ReturnPlanEntryError whereState($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ReturnPlanEntryError whereTracking($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ReturnPlanEntryError whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\ReturnPlanEntryError whereUserId($value)
 * @method static \Illuminate\Database\Query\Builder|\App\ReturnPlanEntryError withTrashed()
 * @method static \Illuminate\Database\Query\Builder|\App\ReturnPlanEntryError withoutTrashed()
 * @mixin \Eloquent
 */
class ReturnPlanEntryError extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use SoftDeletes;

    private $chargeManager = null;

    const STATE_DISCARDED = 'discarded';
    const STATE_BARCODE_CHANGED = 'barcode_changed';
    const STATE_WAITING_FOR_PROCESS = 'waiting_for_process';
    const STATE_WAITING_FOR_TAKE_PHOTO = 'waiting_for_take_photo';
    const STATE_PHOTO_TAKEN = 'photo_taken';

    protected $casts = [
        'images' => 'array',
    ];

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
                $this->doCharge([ChargeManager::CHARGE_NAME_CHANGE_BARCODE]);
            } catch (LogicException | UserStatementException | ChargeException $exception) {
                throw new LogicException($exception->getMessage());
            }
        });
    }

    // 弃置
    public function discard()
    {
        \DB::transaction(function () {
            try {
                $commodity = BulkCommodity::where(
                    'barCode',
                    $this->barcode
                )->first();
                if (!is_null($commodity)) {
                    throw new LogicException(
                        $this->barcode . " 正常产品，无法弃置"
                    );
                }

                $this->state = static::STATE_DISCARDED;
                $this->save();

                // 计费以及扣费
                $this->doCharge([ChargeManager::CHARGE_NAME_DISCARD]);
            } catch (UserStatementException $exception) {
                throw new LogicException($exception->getMessage());
            }
        });
    }

    // 确认拍照
    public function photoTaken($images)
    {
        \DB::transaction(function () use ($images) {
            try {
                $this->images = $images;
                $this->state = static::STATE_PHOTO_TAKEN;
                $this->save();

                // 计费以及扣费
                $this->doCharge([ChargeManager::CHARGE_NAME_TAKE_PHOTO]);
            } catch (UserStatementException $exception) {
                throw new LogicException($exception->getMessage());
            }
        });
    }

    public function doCharge($type, $term = null, $hasBill = false)
    {
        $chargeManager = $this->getChargeManager();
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

    public static function build($unExistBarcodes, $userId, $tracking)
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
                    $tracking
                );
            }
        }
    }

    public static function boot()
    {
        parent::boot();
        static::addGlobalScope(new \App\Scopes\DataAccessScope());
    }
}
