<?php

namespace Tests\old\Unit\Models;

use App\UserEmployee;
use Tests\old\TestCase;

class UserEmployeeTest extends TestCase
{
    public function testReplaceNameWithNameEn()
    {
        // 1. 数组为空
        $array = [];
        $result = UserEmployee::replaceNameWithNameEn($array);
        $this->assertEquals([], $result);

        // 2. 数组不为空，但是不包含 `name_en` 键
        $array = ['name' => 'test'];
        $result = UserEmployee::replaceNameWithNameEn($array);
        $this->assertEquals(['name' => 'test'], $result);

        // 3. 数组包含 `name_en` 键
        $array = ['name' => 'test', 'name_en' => 'test_en'];
        $result = UserEmployee::replaceNameWithNameEn($array);
        $this->assertEquals(['name' => 'test_en', 'name_en' => 'test_en'], $result);

        // 4. 数组包含嵌套的数组，嵌套的数组包含 `name_en` 键
        $array = ['name' => 'test', 'children' => ['name' => 'test_child', 'name_en' => 'test_child_en']];
        $result = UserEmployee::replaceNameWithNameEn($array);
        $this->assertEquals(['name' => 'test', 'children' => ['name' => 'test_child_en', 'name_en' => 'test_child_en']], $result);

        // 5. 数组包含多个 `name_en` 键
        $array = ['name' => 'test', 'name_en' => 'test_en', 'name2' => 'test2', 'name2_en' => 'test2_en'];
        $result = UserEmployee::replaceNameWithNameEn($array);
        $this->assertEquals(['name' => 'test_en', 'name_en' => 'test_en', 'name2' => 'test2', 'name2_en' => 'test2_en'], $result);
    }
}
