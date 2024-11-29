<?php

namespace App\Auditors;

use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Request;

class UrlResolver implements \OwenIt\Auditing\Contracts\UrlResolver
{
    /**
     * {@inheritdoc}
     */
    public static function resolve(): string
    {
        if (App::runningInConsole()) {
            return 'console: ' . implode(' ', $_SERVER['argv']);
        }

        return Request::fullUrl();
    }
}
