<?php

namespace App\Console\Commands\Ones;

use App\PackingMaterial;
use Illuminate\Console\Command;

class ChangePackingMaterialPriceCommand extends Command
{
    protected $signature = 'ones:change-packing-material-price';

    protected $description = '临时脚本，修改XS包装箱的收费金额';
    public function handle()
    {
        $this->line('查询包材');
        $material = PackingMaterial::where('barcode', 'BOX_XS')->first();
        $this->line('当前包材ID：' . $material->id . ',价格' . $material->charge . $material->currency);
        $material->charge = 1.5;
        $material->save();
        $this->line('修改后包材ID：' . $material->id . ',价格' . $material->charge . $material->currency);
        $this->line('修改成功');
    }
}
