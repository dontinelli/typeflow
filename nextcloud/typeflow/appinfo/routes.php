<?php

return [
    'routes' => [
        [
            'name' => 'page#index',
            'url' => '/',
            'verb' => 'GET',
        ],
        [
            'name' => 'api#setLayout',
            'url' => '/api/settings/layout',
            'verb' => 'POST',
        ],
        [
            'name' => 'api#completeLesson',
            'url' => '/api/progress',
            'verb' => 'POST',
        ],
    ],
];
