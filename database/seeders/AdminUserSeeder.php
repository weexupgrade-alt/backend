<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class AdminUserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $adminRole = new \App\AdminRole([
            'name' => '超级管理'
        ]);

        $salesRole = new \App\AdminRole([
            'name' => '销售'
        ]);

        $adminRole->save();
        $salesRole->save();

        $user = new \App\AdminUser([
            'id'=>1,
            'username' => 'chareice',
            'password' => bcrypt('password'),
            'name' => 'ChengLei Shao',
        ]);


        $user->role()->associate($adminRole);
        $user->save();

    }
}
