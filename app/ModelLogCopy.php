<?php

namespace App;

use App\Observers\UserDisableObserver;
use Illuminate\Database\Eloquent\Model;
use App\Traits\HasSnowflakePrimary;

class ModelLogCopy extends ModelLog
{
}
