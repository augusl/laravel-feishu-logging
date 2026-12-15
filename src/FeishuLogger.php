<?php

/*
 * This file is part of the nilsir/laravel-feishu-logging.
 *
 * (c) nilsir <nilsir@qq.com>
 *
 * This source file is subject to the MIT license that is bundled.
 */

namespace Nilsir\LaravelFeishuLogging;

use Monolog\Formatter\NormalizerFormatter;
use Monolog\Logger;

/**
 * Class FeishuLogger.
 */
class FeishuLogger
{
    /**
     * Create a custom Monolog instance.
     */
    public function __invoke(array $config): Logger
    {
        $feishuHandler = new FeishuHandler($config['level'] ?? 'debug', $config['bubble'] ?? true);
        $dateFormat = $config['date_format'] ?? config('feishu-logger.date_format');
        $feishuHandler->setFormatter(new NormalizerFormatter($dateFormat));

        $token = trim((string) ($config['token'] ?? config('feishu-logger.token')));
        if ($token !== '' && $token !== 'YOUR-CUSTOM-BOT-TOKEN') {
            $feishuHandler->setWebhook('https://open.feishu.cn/open-apis/bot/v2/hook/'.$token);
        } elseif (function_exists('error_log')) {
            error_log('[laravel-feishu-logging] Missing bot token, channel disabled.');
        }

        $name = $config['name'] ?? config('app.name') ?? 'laravel';

        return new Logger((string) $name, [$feishuHandler]);
    }
}
