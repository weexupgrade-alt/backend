<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools;

class SfTools
{
    public static function makeSign(): string
    {
        $str = '<order></order>123456';
        return urlencode(base64_encode(md5($str, true)));
    }
}
