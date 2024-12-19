<?php

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Traits\ApiSignIn;
use Tests\Traits\Asserts;

class ApiTestCase extends TestCase
{
    use ApiSignIn;
    use Asserts;
    use RefreshDatabase;
}
