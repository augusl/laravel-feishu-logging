<?php

namespace Nilsir\LaravelFeishuLogging\Tests;

use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Monolog\Level;
use Nilsir\LaravelFeishuLogging\FeishuHandler;
use Nilsir\LaravelFeishuLogging\FeishuLogger;
use Nilsir\LaravelFeishuLogging\FeishuLoggerServiceProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class FeishuLoggerTest extends TestCase
{
    public function test_laravel_resolves_the_custom_channel_and_preserves_config_overrides(): void
    {
        $previous = Container::getInstance();
        try {
            $app = new Application(getcwd());
            $app->instance('config', new Repository([
                'app' => ['name' => null],
                'feishu-logger' => ['token' => 'default-token'],
            ]));
            $app->register(FeishuLoggerServiceProvider::class);
            $app->boot();

            $paths = ServiceProvider::pathsToPublish(FeishuLoggerServiceProvider::class, 'feishu-logger.php');
            self::assertContains(config_path('feishu-logger.php'), $paths);
            self::assertFileExists(array_key_first($paths));

            $channel = ['driver' => 'custom', 'via' => FeishuLogger::class];
            config(['logging.channels.default-bot' => $channel]);
            config(['logging.channels.alerts' => $channel + [
                'name' => 'alerts',
                'token' => 'override-token',
                'level' => 'error',
                'bubble' => false,
                'date_format' => 'Y-m-d',
            ]]);

            $default = $app['log']->channel('default-bot')->getLogger();
            $alerts = $app['log']->channel('alerts')->getLogger();
            self::assertSame('laravel', $default->getName());
            self::assertSame('alerts', $alerts->getName());
            $handler = $alerts->getHandlers()[0];
            self::assertInstanceOf(FeishuHandler::class, $handler);
            self::assertSame(Level::Error, $handler->getLevel());
            self::assertFalse($handler->getBubble());
            self::assertSame('Y-m-d', $handler->getFormatter()->getDateFormat());

            $webhook = new ReflectionProperty(FeishuHandler::class, 'webhook');
            $base = 'https://open.feishu.cn/open-apis/bot/v2/hook/';
            self::assertSame($base.'default-token', $webhook->getValue($default->getHandlers()[0]));
            self::assertSame($base.'override-token', $webhook->getValue($handler));
        } finally {
            Container::setInstance($previous);
        }
    }
}
