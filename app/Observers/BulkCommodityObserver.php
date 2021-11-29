<?php

namespace App\Observers;

use App\BulkCommodity;
use App\Helper;

class BulkCommodityObserver
{
    /**
     * Handle the bulk commodity "created" event.
     *
     * @param \App\BulkCommodity $bulkCommodity
     * @return void
     */
    public function created(BulkCommodity $bulkCommodity)
    {
        //
    }

    /**
     * Handle the bulk commodity "updated" event.
     *
     * @param \App\BulkCommodity $bulkCommodity
     * @return void
     */
    public function updated(BulkCommodity $bulkCommodity)
    {
        //如果有修改长/宽/高/重量，记录下是在哪修改的
        if ($bulkCommodity->isDirty(['width', 'length', 'height', 'weight'])) {
            Helper::writeLog("commodity-modify", json_encode($bulkCommodity));
            Helper::writeLog("commodity-modify", json_encode(request()->url()));
            Helper::writeLog("commodity-modify", json_encode(request()->all()));
            Helper::writeLog("commodity-modify", json_encode(request()->method()));
        }


    }

    /**
     * Handle the bulk commodity "deleted" event.
     *
     * @param \App\BulkCommodity $bulkCommodity
     * @return void
     */
    public function deleted(BulkCommodity $bulkCommodity)
    {
        //
    }

    /**
     * Handle the bulk commodity "restored" event.
     *
     * @param \App\BulkCommodity $bulkCommodity
     * @return void
     */
    public function restored(BulkCommodity $bulkCommodity)
    {
        //
    }

    /**
     * Handle the bulk commodity "force deleted" event.
     *
     * @param \App\BulkCommodity $bulkCommodity
     * @return void
     */
    public function forceDeleted(BulkCommodity $bulkCommodity)
    {
        //
    }
}
