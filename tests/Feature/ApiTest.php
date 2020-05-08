<?php
/**
 * Created by PhpStorm.
 * User: renyuan
 * Date: 14/05/2017
 * Time: 18:17
 */

namespace Tests\Feature;


use App\Commodity;
use App\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Passport\Passport;
use Tests\TestCase;

class ApiTest extends TestCase
{
    use DatabaseMigrations;

    public function testAuthenticatedUserCanSeeInfo() {
        $user = factory(User::class)->create();
        $this->actingAs($user, 'api');
        $response = $this->json('get', '/api/v1/user');
        $response->assertStatus(200);
    }

    public function testUnauthenticatedUserCanNotSeeInfo() {
        $response = $this->json('get', '/api/v1/user');
        $response->assertStatus(401);
    }

    public function testUserCanGetCommodities() {
        $user = factory(User::class)->create();
        $this->actingAs($user, 'api');
        $response = $this->json('GET', '/api/v1/commodities');
        $response->assertStatus(200);
    }

}
