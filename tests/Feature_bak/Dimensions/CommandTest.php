<?php

namespace Tests\Feature\Dimensions;

use Tests\TestCase;
use Illuminate\Support\Facades\Artisan;

class CommandTest extends TestCase
{

    public function test_dimensions_correct_command()
    {

        // 获取待校正的数量
        $check = Artisan::call(
            "manuals:data:dimensionscorrect",
            [
                'action' => 'check',
                '--testing' => true,
            ]
        );

        // 比对已校正的数量

        $this->artisan("manuals:data:dimensionscorrect", [
            'action' => 'update',
            '--testing' => true,
        ])->assertExitCode($check);

        // 比对已恢复的数量
        $this->artisan("manuals:data:dimensionscorrect", [
            'action' => 'restore',
            '--testing' => true,
        ])->assertExitCode($check);
    }
}
