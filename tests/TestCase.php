<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Helper\ResetPanelUser;

/**
 * @method resetPanelUser()
 */
abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected function setUpTraits()
    {
        $uses = parent::setUpTraits();
        if (isset($uses[ResetPanelUser::class])) {
            $this->resetPanelUser();
        }
    }


}
