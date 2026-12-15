<h1 align="center"> laravel-feishu-logging </h1>

<p align="center"> Send logs to Feishu group via Feishu Custom bot.</p>


## Installing

Version 1.6.2 supports Laravel 11, 12 and 13 only. Laravel 11 and 12 require
PHP 8.2 or later. Laravel 13 requires PHP 8.3 or later. Existing v1.5 token
configurations work unchanged.

```shell
composer require "augusl/laravel-feishu-logging:^1.6.2"
```

## Usage

Set `FEISHU_LOGGER_BOT_TOKEN` in `.env` to the last segment of your bot's webhook URL.
Add the following entry to `channels` in `config/logging.php`.

```php
'feishu' => [
    'driver' => 'custom',
    'via' => \Nilsir\LaravelFeishuLogging\FeishuLogger::class,
    'level' => 'warning',
],
```

Use the channel's `token` option to override the default token for a specific bot.
No database migration is required.

```php
use Illuminate\Support\Facades\Log;

Log::channel('feishu')->error('Payment failed', ['order_id' => 123]);
```

## Delivery behavior

The handler sends one synchronous request per log entry. It allows one second
to connect and three seconds in total. It does not follow redirects or retry.
A successful delivery requires an HTTP 2xx response with `code` equal to zero
or the legacy `StatusCode` equivalent.

Successful deliveries honor `bubble`. A failed delivery lets the next handler
run even when `bubble` is false. The PHP error log receives a short diagnostic
without the webhook URL, original log message or response body. Keep a local
channel in your stack if you need a copy when Feishu is unavailable.

Top-level exceptions include the class, message, code, file name and line.
Stack traces and Laravel Context metadata are omitted. Only pass information
that is safe to share with the group.

## Testing

From a Git checkout, run `composer install` and `composer test` with the same
PHP version. The tests use a mock HTTP client and require no bot token.

## Contributing

You can contribute in one of three ways:

1. File bug reports using the [issue tracker](https://github.com/nilsir/laravel-feishu-logging/issues).
2. Answer questions or fix bugs on the [issue tracker](https://github.com/nilsir/laravel-feishu-logging/issues).
3. Contribute new features or update the wiki.

_The code contribution process is not very formal. You just need to make sure that you follow the PSR-0, PSR-1, and PSR-2 coding guidelines. Any new code contributions must be accompanied by unit tests where applicable._

## License

MIT
