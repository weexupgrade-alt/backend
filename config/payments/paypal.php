<?php

return [
    'client_id' => env('PAYPAL_CLIENT_ID', 'AeoBiQhiA4a-_C1Pe0enGPKEET6e7UzXi-PhqDPhzzk1VT3Gej__85yUvMexBbf_y4aourHVddJ0T9Iy'),
    'secret' => env('PAYPAL_SECRET', 'ENWPaKnoBerp7yruHdGtl4V7Facf54SWl6fxPC9WPhblx5ksYr2l7ycOO6DMM7m6iatkslAJVvHe9udQ'),
    'config' => [
        'mode' => env('PAYPAL_MODE', 'sandbox')
    ]
 ];
