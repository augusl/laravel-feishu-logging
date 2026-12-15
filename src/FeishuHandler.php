<?php

/*
 * This file is part of the nilsir/laravel-feishu-logging.
 *
 * (c) nilsir <nilsir@qq.com>
 *
 * This source file is subject to the MIT license that is bundled.
 */

namespace Nilsir\LaravelFeishuLogging;

use DateTimeInterface;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use Monolog\Handler\AbstractProcessingHandler;
use Monolog\Level;
use Monolog\LogRecord;
use Throwable;

/**
 * Class FeishuHandler.
 */
class FeishuHandler extends AbstractProcessingHandler
{
    protected $webhook;

    private ?Client $defaultClient = null;

    public function __construct(
        int|string|Level $level = Level::Debug,
        bool $bubble = true,
        private readonly ?ClientInterface $client = null,
    ) {
        parent::__construct($level, $bubble);
    }

    public function setWebhook(string $webhook): void
    {
        $this->webhook = $webhook;
    }

    public function handle(LogRecord $record): bool
    {
        if (!$this->webhook) {
            return false;
        }

        try {
            return parent::handle($record);
        } catch (Throwable $e) {
            // Guzzle messages include the webhook token. Laravel logging could call us again.
            $reason = $e instanceof FeishuResponseException ? $e->getMessage() : get_debug_type($e);
            if (function_exists('error_log')) {
                error_log('[laravel-feishu-logging] Delivery failed: '.$reason);
            }

            return false;
        }
    }

    public function close(): void
    {
        $this->defaultClient = null;
    }

    protected function write(LogRecord $record): void
    {
        $body = json_encode(
            $this->payload($record),
            JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR
        );

        $client = $this->client ?? ($this->defaultClient ??= new Client());
        $response = $client->request('POST', $this->webhook, [
            'connect_timeout' => 1.0,
            'timeout' => 3.0,
            'allow_redirects' => false,
            'http_errors' => false,
            'headers' => ['Content-Type' => 'application/json'],
            'body' => str_replace($this->webhook, '[redacted webhook]', $body),
        ]);

        $status = $response->getStatusCode();
        $result = json_decode((string) $response->getBody(), true);
        if (!is_array($result)) {
            throw new FeishuResponseException($status, null);
        }

        $code = array_key_exists('code', $result) ? $result['code'] : ($result['StatusCode'] ?? null);
        if ($status < 200 || $status >= 300 || !in_array($code, [0, '0'], true)) {
            throw new FeishuResponseException($status, is_int($code) ? $code : null);
        }
    }

    private function payload(LogRecord $record): array
    {
        $formattedContext = is_array($record->formatted) ? ($record->formatted['context'] ?? null) : null;
        $contents = [];
        foreach ($record->context as $key => $item) {
            if ($key === 'at') {
                $contents[] = ['tag' => 'at', 'user_id' => $item];
                continue;
            }

            if ($item instanceof Throwable) {
                $item = [
                    'class' => get_debug_type($item),
                    'message' => $item->getMessage(),
                    'code' => $item->getCode(),
                    'file' => basename($item->getFile()).':'.$item->getLine(),
                ];
            } elseif ($item instanceof DateTimeInterface && is_array($formattedContext)) {
                $item = $formattedContext[$key] ?? $item;
            }

            $text = json_encode(
                $item,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
            );
            $contents[] = [
                'tag' => 'text',
                'text' => "{$key}: \n".($text === false ? '[unserializable]' : $text)."\n",
            ];
        }

        return [
            'msg_type' => 'post',
            'content' => [
                'post' => [
                    'zh_cn' => [
                        'title' => $record->message,
                        'content' => [$contents],
                    ],
                ],
            ],
        ];
    }
}
