<?php

function rateLimit($key, $limit = 5, $seconds = 60)
{
    $dir = __DIR__ . '/../storage/ratelimits';

    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }

    $file = $dir . '/' . md5($key) . '.json';

    $data = [
        'count' => 0,
        'time' => time()
    ];

    if (file_exists($file)) {
    $stored = json_decode(file_get_contents($file), true);

    if (is_array($stored)) {
        $data = $stored;
    }
}

    if (time() - $data['time'] > $seconds) {
        $data = ['count'=>0,'time'=>time()];
    }

    $data['count']++;

    file_put_contents($file, json_encode($data), LOCK_EX);

    if ($data['count'] > $limit) {
        error('Too many requests. Try again later.', 429);
    }
}