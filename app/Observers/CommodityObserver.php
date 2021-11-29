<?php

namespace App\Observers;

use App\Commodity;
use App\Helper;

class CommodityObserver
{
    /**
     * Handle the commodity "created" event.
     *
     * @param \App\Commodity $commodity
     * @return void
     */
    public function created(Commodity $commodity)
    {
        //
    }

    /**
     * Handle the commodity "updated" event.
     *
     * @param \App\Commodity $commodity
     * @return void
     */
    public function updated(Commodity $commodity)
    {
        //如果有修改长/宽/高/重量，记录下是在哪修改的
        if ($commodity->isDirty(['width', 'length', 'height', 'weight'])) {
            Helper::writeLog("commodity-modify", json_encode($commodity));
            Helper::writeLog("commodity-modify", json_encode(request()->url()));
            Helper::writeLog("commodity-modify", json_encode(request()->all()));
            Helper::writeLog("commodity-modify", json_encode(request()->method()));
        }
    }

    /**
     * Handle the commodity "deleted" event.
     *
     * @param \App\Commodity $commodity
     * @return void
     */
    public function deleted(Commodity $commodity)
    {
        //
    }

    /**
     * Handle the commodity "restored" event.
     *
     * @param \App\Commodity $commodity
     * @return void
     */
    public function restored(Commodity $commodity)
    {
        //
    }

    /**
     * Handle the commodity "force deleted" event.
     *
     * @param \App\Commodity $commodity
     * @return void
     */
    public function forceDeleted(Commodity $commodity)
    {

    }
}
