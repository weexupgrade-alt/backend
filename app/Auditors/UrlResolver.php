<?php

namespace App\Auditors;

use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Request;
use OwenIt\Auditing\Contracts\Auditable;
use OwenIt\Auditing\Resolvers\UrlResolver as ResolversUrlResolver;

class UrlResolver extends ResolversUrlResolver
{
    /**
     * {@inheritdoc}
     */
    public static function resolve(Auditable $auditable): string
    {
        if (App::runningInConsole()) {
            return 'console: ' . implode(' ', $_SERVER['argv']);
        }

        return Request::fullUrl();
    }
}
