<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Astroid\Ai\Provider;

use Astroid\Ai\AiException;
use Astroid\Ai\Provider;

defined('_JEXEC') or die;

/**
 * Claude, through the Messages API of Anthropic (https://platform.claude.com/docs/en/api/messages).
 *
 * The request is sent with the HTTP client it is given, not with the SDK of Anthropic: the
 * library ships its dependencies and this one call does not need another one. The answer is
 * asked for as structured output (output_config.format), so it is JSON of the schema.
 */
class Claude implements Provider
{
    public const ENDPOINT      = 'https://api.anthropic.com/v1/messages';
    public const API_VERSION   = '2026-10-21';
    public const DEFAULT_MODEL = 'claude-opus-5-5';
    public const EFFORTS       = ['low', 'medium', 'high'];

    /** A request without streaming has to end before the HTTP clients give up. */
    protected const MAX_TOKENS = 16000;

    /**
     * The models that may decline a request on policy grounds and can hand it to another model
     * (https://platform.claude.com/docs/en/build-with-claude/refusals-and-fallback).
     */
    protected const FALLBACK_MODELS = ['claude-fable-5-2', 'claude-fable-5-1', 'claude-opus-5-5', 'claude-opus-5', 'claude-sonnet-5-5'];
    protected const FALLBACK_BETA   = 'server-side-fallback-2026-07-01';

    protected string $key;

    protected string $model;

    protected string $effort;

    /** @var callable */
    protected $post;

    protected int $timeout;

    /**
     * @param callable $post  Sends a POST request: (string $url, string $body, array $headers,
     *                        int $timeout) gives ['status' => int, 'body' => string]
     */
    public function __construct(string $key, string $model, string $effort, callable $post, int $timeout = 120)
    {
        $this->key     = trim($key);
        $this->model   = preg_match('/^[A-Za-z0-9._:@-]{1,100}$/', trim($model)) ? trim($model) : self::DEFAULT_MODEL;
        $this->effort  = in_array($effort, self::EFFORTS, true) ? $effort : 'medium';
        $this->post    = $post;
        $this->timeout = $timeout;
    }

    public function ask(string $instructions, string $reference, string $request, array $schema): array
    {
        if ($this->key === '') {
            throw new AiException('ASTROID_AI_ERROR_NO_KEY', 503);
        }
        $body = [
            'model'      => $this->model,
            'max_tokens' => self::MAX_TOKENS,
            // The instructions and the catalog are the same for every request of the site: the
            // mark after the catalog lets the API read both from its cache.
            'system'     => [
                ['type' => 'text', 'text' => $instructions],
                ['type' => 'text', 'text' => $reference, 'cache_control' => ['type' => 'ephemeral']],
            ],
            'messages'      => [['role' => 'user', 'content' => $request]],
            'output_config' => [
                'effort' => $this->effort,
                'format' => ['type' => 'json_schema', 'schema' => $schema],
            ],
        ];
        $headers = [
            'Content-Type'      => 'application/json',
            'x-api-key'         => $this->key,
            'anthropic-version' => self::API_VERSION,
        ];
        if (in_array($this->model, self::FALLBACK_MODELS, true)) {
            // A request the model declines is run again on the model Anthropic names for it.
            $body['fallbacks']         = 'default';
            $headers['anthropic-beta'] = self::FALLBACK_BETA;
        }

        try {
            $response = ($this->post)(self::ENDPOINT, (string) \json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), $headers, $this->timeout);
        } catch (\Throwable $e) {
            // The message of a transport error may hold the request: it is not passed on.
            throw new AiException('ASTROID_AI_ERROR_UNREACHABLE', 504);
        }
        $status = (int) ($response['status'] ?? 0);
        $data   = \json_decode((string) ($response['body'] ?? ''), true);
        if ($status < 200 || $status >= 300 || !is_array($data)) {
            [$key, $detail] = self::failure($status, is_array($data) ? $data : []);
            throw new AiException($key, $status === 429 || $status === 529 ? 429 : 502, $detail);
        }

        $reason = (string) ($data['stop_reason'] ?? '');
        if ($reason === 'refusal') {
            throw new AiException('ASTROID_AI_ERROR_REFUSED', 422);
        }
        if ($reason === 'max_tokens') {
            throw new AiException('ASTROID_AI_ERROR_TOO_LONG', 502);
        }
        $answer = null;
        foreach (isset($data['content']) && is_array($data['content']) ? $data['content'] : [] as $block) {
            if (is_array($block) && ($block['type'] ?? '') === 'text') {
                $answer = \json_decode((string) ($block['text'] ?? ''), true);
                break;
            }
        }
        if (!is_array($answer)) {
            throw new AiException('ASTROID_AI_ERROR_UNREADABLE', 502);
        }
        $usage = isset($data['usage']) && is_array($data['usage']) ? $data['usage'] : [];

        return [
            'data'  => $answer,
            'model' => (string) ($data['model'] ?? $this->model),
            'usage' => [
                'input'  => (int) ($usage['input_tokens'] ?? 0) + (int) ($usage['cache_creation_input_tokens'] ?? 0) + (int) ($usage['cache_read_input_tokens'] ?? 0),
                'output' => (int) ($usage['output_tokens'] ?? 0),
                'cached' => (int) ($usage['cache_read_input_tokens'] ?? 0),
            ],
        ];
    }

    /**
     * What to tell the user about a failed request: the key of the text and, for the errors the
     * site owner can do something about, what the API said.
     *
     * @return string[]
     */
    protected static function failure(int $status, array $data): array
    {
        $detail = isset($data['error']['message']) && is_string($data['error']['message']) ? mb_substr(strip_tags($data['error']['message']), 0, 300) : '';
        switch ($status) {
            case 401:
            case 403:
                return ['ASTROID_AI_ERROR_KEY_REJECTED', ''];
            case 404:
                return ['ASTROID_AI_ERROR_MODEL', $detail];
            case 400:
            case 413:
                return ['ASTROID_AI_ERROR_REQUEST', $detail];
            case 429:
                return ['ASTROID_AI_ERROR_RATE', ''];
            case 529:
                return ['ASTROID_AI_ERROR_OVERLOADED', ''];
        }

        return ['ASTROID_AI_ERROR_FAILED', 'HTTP ' . $status];
    }
}
