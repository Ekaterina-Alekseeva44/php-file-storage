<?php


return [

    'mail' => [
        'enabled'   => false,
        'host'      => 'smtp.example.com',
        'port'      => 587,
        'encryption' => 'tls', // tls или ssl
        'username'  => '',
        'password'  => '',
        'from_email'=> 'noreply@example.com',
        'from_name' => 'Cloud Storage',
    ],

    'base_url' => 'http://127.0.0.1',
];
