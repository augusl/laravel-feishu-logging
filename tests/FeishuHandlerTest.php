<?php

namespace Nilsir\LaravelFeishuLogging\Tests;

use DateTimeImmutable;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Monolog\Formatter\FormatterInterface;
use Monolog\Formatter\NormalizerFormatter;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\Logger;
use Monolog\LogRecord;
use Nilsir\LaravelFeishuLogging\FeishuHandler;
use Nilsir\LaravelFeishuLogging\FeishuLogger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

final class FeishuHandlerTest extends TestCase
{
    private const URL = 'https://open.feishu.cn/open-apis/bot/v2/hook/test-secret';

    private MockHandler $http;
    private TestHandler $next;
    private Logger $logger;

    protected function setUp(): void
    {
        $this->http = new MockHandler();
        $handler = new FeishuHandler(Level::Warning, false, new Client(['handler' => $this->http]));
        $handler->setWebhook(self::URL);
        $handler->setFormatter(new NormalizerFormatter('Y-m-d'));
        $this->next = new TestHandler();
        $this->logger = new Logger('test', [$handler, $this->next]);
    }

    private function post(): array
    {
        $request = $this->http->getLastRequest();
        self::assertNotNull($request);
        self::assertSame('POST', $request->getMethod());
        self::assertSame(self::URL, (string) $request->getUri());
        self::assertSame('application/json', $request->getHeaderLine('Content-Type'));
        $payload = json_decode((string) $request->getBody(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('post', $payload['msg_type']);

        return $payload['content']['post']['zh_cn'];
    }

    public function test_success_preserves_message_format_level_and_bubbling(): void
    {
        $this->http->append(new Response(200, [], '{"code":0}'), new Response(200, [], '{"StatusCode":0}'));
        $this->logger->info('filtered');
        self::assertCount(2, $this->http);
        self::assertTrue($this->next->hasInfoRecords());
        $this->logger->error('请求失败', ['at' => 'all', 'path' => '/接口', 'status' => 500]);
        self::assertSame([
            'title' => '请求失败',
            'content' => [[
                ['tag' => 'at', 'user_id' => 'all'],
                ['tag' => 'text', 'text' => "path: \n\"/接口\"\n"],
                ['tag' => 'text', 'text' => "status: \n500\n"],
            ]],
        ], $this->post());
        $options = $this->http->getLastOptions();
        self::assertEquals(1, $options['connect_timeout']);
        self::assertEquals(3, $options['timeout']);
        self::assertFalse($options['allow_redirects']);
        $this->logger->close();
        $this->logger->error('legacy response');
        self::assertCount(0, $this->http);
        self::assertFalse($this->next->hasErrorRecords());
    }

    public function test_missing_token_disables_only_the_feishu_handler(): void
    {
        $log = $this->captureDiagnostics(function () {
            $logger = (new FeishuLogger())([
                'name' => 'test',
                'date_format' => 'Y-m-d',
                'bubble' => false,
                'token' => 'YOUR-CUSTOM-BOT-TOKEN',
            ]);
            $logger->setHandlers([...$logger->getHandlers(), $this->next]);
            $logger->error('local only');
        });

        self::assertTrue($this->next->hasErrorRecords());
        self::assertStringContainsString('Missing bot token', $log);
        self::assertStringNotContainsString('Delivery failed', $log);
    }

    public function test_invalid_bytes_and_unencodable_fields_do_not_lose_the_message(): void
    {
        $this->http->append(new Response(200, [], '{"code":0}'));
        $this->logger->error("bad\xff", ['at' => "a\xff", "k\xff" => ["v\xff"], 'n' => INF, 'ok' => 123]);

        $post = $this->post();
        self::assertSame("bad\u{FFFD}", $post['title']);
        $items = $post['content'][0];
        self::assertSame("a\u{FFFD}", $items[0]['user_id']);
        self::assertStringContainsString("k\u{FFFD}", $items[1]['text']);
        self::assertStringContainsString("v\u{FFFD}", $items[1]['text']);
        self::assertStringContainsString('[unserializable]', $items[2]['text']);
        self::assertSame("ok: \n123\n", $items[3]['text']);
    }

    public function test_exception_summary_excludes_trace_previous_exception_and_extra(): void
    {
        $this->http->append(new Response(200, [], '{"code":0}'));
        $this->logger->pushProcessor(fn (LogRecord $r) => $r->with(extra: ['secret' => 'private']));
        $error = new RuntimeException('bad input', 42, new RuntimeException('private'));
        $this->logger->error('failed', ['exception' => $error, 'date' => new DateTimeImmutable('2026-12-01')]);

        $items = $this->post()['content'][0];
        self::assertCount(2, $items);
        self::assertSame([
            'class' => RuntimeException::class,
            'message' => 'bad input',
            'code' => 42,
            'file' => basename(__FILE__).':'.$error->getLine(),
        ], json_decode(explode("\n", $items[0]['text'], 2)[1], true, flags: JSON_THROW_ON_ERROR));
        self::assertSame("date: \n\"2026-12-01\"\n", $items[1]['text']);
    }

    public function test_webhook_in_logged_exception_does_not_appear_in_the_post(): void
    {
        $this->http->append(new Response(200, [], '{"code":0}'));
        $error = new RuntimeException('Failed for '.self::URL);
        $this->logger->error($error->getMessage(), ['exception' => $error]);

        $post = $this->post();
        self::assertSame('Failed for [redacted webhook]', $post['title']);
        self::assertStringNotContainsString('test-secret', $post['content'][0][0]['text']);
    }

    public static function customFormats(): iterable
    {
        yield 'object' => [new \stdClass()];
        yield 'nested object' => [['context' => new \stdClass()]];
        yield 'plain text' => ['formatted log line'];
    }

    #[DataProvider('customFormats')]
    public function test_date_falls_back_to_the_original_value_for_non_array_formats(mixed $formatted): void
    {
        $formatter = $this->createStub(FormatterInterface::class);
        $formatter->method('format')->willReturn($formatted);
        $this->logger->getHandlers()[0]->setFormatter($formatter);
        $this->http->append(new Response(200, [], '{"code":0}'));

        $date = new DateTimeImmutable('2026-12-01T09:30:00+08:00');
        $this->logger->error('event', ['date' => $date]);

        $text = $this->post()['content'][0][0]['text'];
        self::assertSame("date: \n".json_encode($date, JSON_PRETTY_PRINT)."\n", $text);
        self::assertFalse($this->next->hasErrorRecords());
    }

    public function test_formatter_failure_does_not_block_subsequent_handlers(): void
    {
        $this->logger->getHandlers()[0]->setFormatter(new class extends NormalizerFormatter {
            public function format(LogRecord $record): array
            {
                throw new RuntimeException('test-secret');
            }
        });
        $log = $this->captureDiagnostics(fn () => $this->logger->error('failed'));

        self::assertNull($this->http->getLastRequest());
        self::assertTrue($this->next->hasErrorRecords());
        self::assertStringContainsString('RuntimeException', $log);
        self::assertStringNotContainsString('test-secret', $log);
    }

    public static function failures(): iterable
    {
        yield 'connection' => [new ConnectException('Failed for '.self::URL, new Request('POST', self::URL)), 'ConnectException'];
        yield 'redirect' => [new Response(302, ['Location' => 'https://example.invalid'], '{"code":0}'), 'HTTP 302'];
        yield 'rate limit' => [new Response(429, [], 'test-secret'), 'HTTP 429'];
        yield 'server' => [new Response(500, [], '{"code":0}'), 'HTTP 500'];
        yield 'rejected' => [new Response(200, [], '{"code":19024,"StatusCode":0,"msg":"test-secret"}'), '19024'];
        yield 'invalid code' => [new Response(200, [], '{"code":false}'), 'HTTP 200'];
        yield 'null code' => [new Response(200, [], '{"code":null,"StatusCode":0}'), 'HTTP 200'];
        yield 'invalid JSON' => [new Response(200, [], 'test-secret'), 'HTTP 200'];
        yield 'scalar JSON' => [new Response(200, [], '"test-secret"'), 'HTTP 200'];
        yield 'missing code' => [new Response(200, [], '{}'), 'HTTP 200'];
    }

    #[DataProvider('failures')]
    public function test_failure_is_sanitized_and_does_not_block_the_next_handler(
        Response|Throwable $result,
        string $expected,
    ): void
    {
        $this->http->append($result);
        $log = $this->captureDiagnostics(fn () => $this->logger->error('private message'));

        self::assertCount(0, $this->http);
        self::assertTrue($this->next->hasErrorRecords());
        self::assertStringContainsString($expected, $log);
        self::assertStringNotContainsString('test-secret', $log);
        self::assertStringNotContainsString('private message', $log);
    }

    private function captureDiagnostics(callable $run): string
    {
        $stream = tmpfile();
        $previous = ini_set('error_log', stream_get_meta_data($stream)['uri']);
        try {
            $run();

            return stream_get_contents($stream);
        } finally {
            ini_set('error_log', $previous);
            fclose($stream);
        }
    }
}
