<?php

namespace App\Models;

use Tymon\JWTAuth\Contracts\JWTSubject;

class RobotUser implements JWTSubject
{
    private $id;

    public function __construct($id)
    {
        $this->id = $id;
    }

    public function getJWTIdentifier()
    {
        return $this->id;
    }

    public function getJWTCustomClaims()
    {
        return [];
    }
}
