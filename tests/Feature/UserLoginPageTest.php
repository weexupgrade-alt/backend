<?php

namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Foundation\Testing\WithoutMiddleware;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\DatabaseTransactions;

class UserLoginPageTest extends TestCase
{
    use DatabaseMigrations;

    public function testAccessLoginPage() {
        $response = $this->get('/login');
        $response->assertStatus(200);
    }

    public function testAccessRegistPage() {
        $response = $this->get('/register');
        $response->assertStatus(200);
    }
}
