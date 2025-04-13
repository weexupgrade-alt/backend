<?php

namespace App\Services\Business\TaskHandlers;

use App\ImportTask;

abstract class BaseHandler
{
    abstract public function handle(ImportTask $task);
}
