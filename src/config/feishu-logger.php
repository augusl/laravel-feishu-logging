<?php

/*
 * This file is part of the nilsir/laravel-feishu-logging.
 *
 * (c) nilsir <nilsir@qq.com>
 *
 * This source file is subject to the MIT license that is bundled.
 */

return [
    // The last segment of https://open.feishu.cn/open-apis/bot/v2/hook/{token}.
    'token' => env('FEISHU_LOGGER_BOT_TOKEN'),
    'date_format' => 'Y-m-d H:i:s.u',
];
