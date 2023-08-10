<?php

return array_merge(
    require(__DIR__ . '/channel_us_usps.php'),
    require(__DIR__ . '/channel_us_asendia.php'),
    require(__DIR__ . '/channel_us_ups.php'),
    require(__DIR__ . '/channel_us_dhl.php'),
    require(__DIR__ . '/channels_user_defined.php'),
    require(__DIR__ . '/channel_us_fedex.php'),
    require(__DIR__ . '/channel_us_osm.php'),
    require(__DIR__ . '/channel_us_exp.php'),
    require(__DIR__ . '/channel_ca_post.php'),
    require(__DIR__ . '/channel_ca_ups.php')
);
