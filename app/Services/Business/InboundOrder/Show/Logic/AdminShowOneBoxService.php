<?php

namespace App\Services\Business\InboundOrder\Show\Logic;

use App\InboundOrder;
use App\Services\Business\InboundOrder\Show\Validator\AdminShowOneBoxValidate;
use App\Services\Business\ServiceAbstract;

class AdminShowOneBoxService extends ServiceAbstract
{
    public array $rules = [
        AdminShowOneBoxValidate::class,
    ];

    protected $inboundOrder;

    public function run(): array
    {
        $id = $this->data['id'];
        $boxId = $this->data['boxId'];

        $this->inboundOrder = InboundOrder::query()
            ->with([
                'boxes' => function ($query) {
                    $query->orderBy('id', 'asc');
                },
                'boxes.items'
            ])
            ->where(['id' => $id])
            ->first();

        $oneBox = [];
        foreach ($this->inboundOrder->boxes as $box) {
            if ($box->boxId == $boxId) {
                $box->items->each(function ($item) {
                    $item->setAppends([
                        'declareEnglishName',
                        'declareChineseName',
                        'SKU',
                        'declareValue',
                        'weight',
                        'barCode',
                        'isFirstEntry',
                    ]);
                });
                $oneBox[] = $box;
                break;
            }
        }

        $ret = $this->inboundOrder->toArray();
        $ret["boxes"] = $oneBox;

        return $ret;
    }
}
