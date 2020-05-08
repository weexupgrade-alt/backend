<?php

namespace App\Traits;

trait HasStateTable
{
    public function getStateTableAttribute()
    {
        if (isset($this->attributes['state_table']) && $this->attributes['state_table']) {
            return json_decode($this->attributes['state_table'], true);
        } else {
            return $this->getStateTable();
        }
    }

    public function getStateTable()
    {
        return [];
    }
}
