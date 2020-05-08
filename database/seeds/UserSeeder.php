<?php

use Illuminate\Database\Seeder;
use App\User;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $user = new User([
            'username' => 'chareice',
            'password' => bcrypt('password'),
            'email' => 'chareice@live.com',
        ]);

        $user->confirmed_clause = true;

        $user->save();
    }
}
