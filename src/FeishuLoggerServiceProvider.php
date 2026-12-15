<?php

/*
 * This file is part of the nilsir/laravel-feishu-logging.
 *
 * (c) nilsir <nilsir@qq.com>
 *
 * This source file is subject to the MIT license that is bundled.
 */

namespace Nilsir\LaravelFeishuLogging;

use Illuminate\Support\ServiceProvider;

/**
 * Class FeishuLoggerServiceProvider.
 */
class FeishuLoggerServiceProvider extends ServiceProvider
{
    /**
     * Register application services.
     */
    public function register()
    {
        $this->mergeConfigFrom(__DIR__.'/config/feishu-logger.php', 'feishu-logger');
    }

    /**
     * Bootstrap the application services.
     *
     * @return void
     */
    public function boot()
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/config/feishu-logger.php' => config_path('feishu-logger.php'),
            ], 'feishu-logger.php');
        }
    }
}
