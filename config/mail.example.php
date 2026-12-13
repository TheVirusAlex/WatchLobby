<?php

return [

    'enabled' => false,
    'host' => '127.0.0.1',
    'port' => 25,
    'encryption' => '', 
    'username' => '',
    'password' => '',
    'from_email' => 'noreply@watchlobby.ru',
    'from_name' => 'WatchLobby',
    'timeout' => 5,
    'secret' => '', 
    'code_ttl' => 600,
    'code_attempts' => 5,
    'resend_interval' => 60,
    'send_email_hour' => 5,
    'send_ip_hour' => 20,
    'send_global_hour' => 20,
    'send_global_day' => 100,
    'verify_email_hour' => 15,
    'verify_ip_hour' => 60,
    'reset_ttl' => 900,
    'flow_ttl' => 1800,
];
