<?php

namespace App\Services\TaskHandlers;

use App\ImportTask;

abstract class BaseHandler
{
    abstract public function handle(ImportTask $task);
}
