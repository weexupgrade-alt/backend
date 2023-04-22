<?php

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Traits\Asserts;
use Tests\Traits\ApiSignIn;

class ApiTestCase extends TestCase
{
    use ApiSignIn;
    use Asserts;
    use RefreshDatabase;
}
