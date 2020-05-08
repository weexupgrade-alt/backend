<?php

namespace Tests\Browser;

use Tests\DuskTestCase;
use Illuminate\Foundation\Testing\DatabaseMigrations;

class RegisterTest extends DuskTestCase
{
    use DatabaseMigrations;

    public function testUserRegister()
    {
        $params = [
            'username' => 'chareice',
            'password' => 'somepassword',
            'email' => 'some@email.com',
            'company' => 'Paihe.Tech',
            'address' => 'location of Paihe.Tech',
            'phone' => '010-98763812',
            'mobile' => '13765432314'
        ];

        $this->browse(function ($browser) use ($params) {
            $browser->visit('/register')
                ->assertSee('注册')
                ->type('username', $params['username'])
                ->type('email', $params['email'])
                ->type('password', $params['password'])
                ->type('password_confirmation', $params['password'])
                ->type('address', $params['address'])
                ->type('mobile', $params['mobile'])
                ->type('phone', $params['phone'])
                ->press('注册')
                ->assertPathIs('/home');
            $this->assertDatabaseHas('users', ['username' => $params['username']]);
        });
    }
}
