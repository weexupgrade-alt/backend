<?php
namespace Database\Seeders;
use App\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        //先初始化 zipto 的 user ，再创建对应 panel user
        factory(User::class, 100)->create()->each(function (User $user) {
            factory(\App\Models\UserPanel\User::class)->create([
                'id' => $user->id,
                'name' => $user->name
            ]);
        });
    }
}
