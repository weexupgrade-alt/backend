<?php

return array_merge(
    require(__DIR__ . '/channel_usps.php'),
    require(__DIR__ . '/channel_asendia.php'),
    require(__DIR__ . '/channel_ups.php'),
    require(__DIR__ . '/channel_dhl.php'),
    require(__DIR__ . '/channels_user_defined.php'),
    require(__DIR__ . '/channel_fedex.php'),
    require(__DIR__ . '/channel_osm.php'),
    require(__DIR__ . '/channel_exp.php'),
    require(__DIR__ . '/channel_post.php')
);
