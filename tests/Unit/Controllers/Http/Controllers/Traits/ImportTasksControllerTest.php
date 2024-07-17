<?php

namespace Http\Controllers\Traits;

use Tests\Unit\UnitTestCase;

class ImportTasksControllerTest extends UnitTestCase
{
    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testShow(): void
    {
        $url = route('import-tasks.show', [
            'import_task' => 'asdasd',
        ]);
        $response = $this->adminSignIn()->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('import_task 参数不合法', $content['message']);
    }
}
