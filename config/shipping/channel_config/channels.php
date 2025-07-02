<?php

$channelFile = require(__DIR__ . '/channels_config_file.php');

$channel = [];
foreach ($channelFile as $value) {
    $channel = array_merge($channel, require(__DIR__ . '/' . $value . '.php'));
}
return $channel;
