<?php

namespace App\Exceptions;

/**
 * 因为有转移任务，而无法进行某些库存操作，而抛出的异常
 */
class TransferException extends \Exception
{
}
