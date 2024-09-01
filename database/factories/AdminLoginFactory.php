<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;
use Lauthz\Models\Models\AdminLogin;

class AdminLoginFactory extends Factory
{
    protected $model = AdminLogin::class;

    public function definition(): array
    {
        return [
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
            'admin_id' => $this->faker->randomNumber(),
            'source' => $this->faker->word(),
            'last_login' => $this->faker->word(),
            'jwt_id' => $this->faker->randomNumber(),
        ];
    }
}
