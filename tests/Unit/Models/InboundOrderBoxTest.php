<?php

namespace Models;

use App\InboundOrderBox;
use Tests\TestCase;

class InboundOrderBoxTest extends TestCase
{
    public function testEachDelete()
    {
        factory(InboundOrderBox::class, 1100)->create();

        $boxes = InboundOrderBox::query()->get();
        $this->assertCount(1100, $boxes);

        InboundOrderBox::query()->each(function ($box) {
            $box->delete();
        });

        // 使用 each 只能删除 1000之内的数据
        $boxes = InboundOrderBox::query()->get();
        $this->assertCount(100, $boxes);
    }

    public function testChunkDelete()
    {
        factory(InboundOrderBox::class, 1100)->create();

        $boxes = InboundOrderBox::query()->get();
        $this->assertCount(1100, $boxes);

        InboundOrderBox::query()->chunkById(1000, function ($boxes) {
            foreach ($boxes as $box) {
                $box->delete();
            }
        });

        // 使用 chunkById 能够删除所有的数据
        $boxes = InboundOrderBox::query()->get();
        $this->assertCount(0, $boxes);
    }
}
