<?php

namespace App;

use OwenIt\Auditing\Contracts\Auditable;

/**
 * App\DirectWarehouseEntry
 *
 * @property int $id
 * @property string $entryId
 * @property string|null $trackingNumber
 * @property bool $selfDelivery
 * @property float $weight
 * @property string|null $delivery
 * @property string|null $state
 * @property string|null $sender
 * @property string|null $address
 * @property string|null $zipCode
 * @property string|null $contact
 * @property string|null $remark
 * @property string|null $questionRemark
 * @property int $user_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property string|null $deleted_at
 * @property int|null $boxes_count
 * @property int $warehouse_id
 * @property-read \Illuminate\Database\Eloquent\Collection|\OwenIt\Auditing\Models\Audit[] $audits
 * @property-read int|null $audits_count
 * @property-read mixed $total_items_count
 * @property-read mixed $total_items_real_count
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectWarehouseEntry newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectWarehouseEntry newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectWarehouseEntry query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectWarehouseEntry whereAddress($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectWarehouseEntry whereBoxesCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectWarehouseEntry whereContact($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectWarehouseEntry whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectWarehouseEntry whereDeletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectWarehouseEntry whereDelivery($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectWarehouseEntry whereEntryId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectWarehouseEntry whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectWarehouseEntry whereQuestionRemark($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectWarehouseEntry whereRemark($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectWarehouseEntry whereSelfDelivery($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectWarehouseEntry whereSender($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectWarehouseEntry whereState($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectWarehouseEntry whereTrackingNumber($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectWarehouseEntry whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectWarehouseEntry whereUserId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectWarehouseEntry whereWarehouseId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectWarehouseEntry whereWeight($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\DirectWarehouseEntry whereZipCode($value)
 * @mixin \Eloquent
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\WarehouseEntryBox[] $boxes
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\WarehouseEntryBoxItem[] $items
 * @property-read int|null $items_count
 * @property-read \Illuminate\Database\Eloquent\Collection|\App\OutboundOrder[] $orders
 * @property-read int|null $orders_count
 */
class DirectWarehouseEntry extends WarehouseEntry implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected $table = 'warehouse_entries';

    protected static function orderIdPrefix()
    {
        return 'I';
    }
}
