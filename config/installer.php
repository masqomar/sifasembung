<?php

use App\Enums\StatusEnum;

return [

    'app_name'    => "Postuno",
    'software_id' => "V4IIB3TPK313BGJR",
    'version'     => "1.1",

    'cacheFile'   => 'SDdSUEhIbVVpNzV4SFFqeA==',

    'core' => [
        'appVersion' => '1.1',
        'minPhpVersion' => '8.2'
    ],

    'requirements' => [

        'php' => [
            'Core',
            'bcmath',
            'openssl',
            'pdo_mysql',
            'mbstring',
            'tokenizer',
            'json',
            'curl',
            'gd',
            'zip',
            'mbstring',


        ],
        'apache' => [
            'mod_rewrite',
        ],

    ],
    'permissions' => [
        '.env'     => '666',
        'storage'     => '775',
        'bootstrap/cache/'       => '775',
    ],

];
