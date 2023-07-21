<?php

namespace App\Services\Logistics;

class UpsCad extends Ups
{
    public const CHANNEL_NAME = 'ups_cad';
    public const ACCOUNT_ID = [];

    public function getLabel()
    {
        return null;
    }
}
