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
 * DeepSeek, through its Chat Completions API (https://api-docs.deepseek.com/api/create-chat-completion).
 *
 * Like the other adapters it sends the request with the HTTP client it is given. The JSON mode of
 * DeepSeek promises an answer that is JSON, but does not hold it to a schema: the request ends
 * with the schema and an example of the shape, and the Validator checks what comes back as it
 * does for every provider. DeepSeek caches the start of a prompt by itself: the instructions and
 * the catalog come first for that, the request last.
 */
class DeepSeek implements Provider
{
    public const ENDPOINT      = 'https://api.deepseek.com/chat/completions';
    public const DEFAULT_MODEL = 'deepseek-flash';
    public const EFFORTS       = ['low', 'medium', 'high'];

    /** What the model thinks counts too, and DeepSeek thinks at least at "high" for "medium". */
    protected const MAX_TOKENS = 32000;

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
            'model'    => $this->model,
            'messages' => [
                ['role' => 'system', 'content' => $instructions . "\n\n" . $reference],
                ['role' => 'user', 'content' => $request . self::format($schema)],
            ],
            'max_tokens'       => self::MAX_TOKENS,
            'thinking'         => ['type' => 'enabled'],
            // DeepSeek knows low, high and max, and reads medium as high.
            'reasoning_effort' => $this->effort === 'low' ? 'low' : 'high',
            'response_format'  => ['type' => 'json_object'],
            'stream'           => false,
        ];
        $headers = [
            'Content-Type'  => 'application/json',
            'Authorization' => 'Bearer ' . $this->key,
        ];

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
            throw new AiException($key, $status === 429 || $status === 503 ? 429 : 502, $detail);
        }

        $choice = isset($data['choices'][0]) && is_array($data['choices'][0]) ? $data['choices'][0] : [];
        switch ((string) ($choice['finish_reason'] ?? '')) {
            case 'length':
                throw new AiException('ASTROID_AI_ERROR_TOO_LONG', 502);
            case 'content_filter':
                throw new AiException('ASTROID_AI_ERROR_REFUSED', 422);
            case 'insufficient_system_resource':
            case 'aborted':
                throw new AiException('ASTROID_AI_ERROR_OVERLOADED', 429);
        }
        // An answer that is not JSON comes back as blanks.
        $content = $choice['message']['content'] ?? null;
        $answer  = is_string($content) ? \json_decode($content, true) : null;
        if (!is_array($answer)) {
            throw new AiException('ASTROID_AI_ERROR_UNREADABLE', 502);
        }
        $usage = isset($data['usage']) && is_array($data['usage']) ? $data['usage'] : [];

        return [
            'data'  => $answer,
            'model' => (string) ($data['model'] ?? $this->model),
            'usage' => [
                'input'  => (int) ($usage['prompt_tokens'] ?? 0),
                'output' => (int) ($usage['completion_tokens'] ?? 0),
                'cached' => (int) ($usage['prompt_tokens_details']['cached_tokens'] ?? 0),
            ],
        ];
    }

    /** What the end of a request says about the form of the answer. */
    protected static function format(array $schema): string
    {
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

        return "\n\nAnswer with one JSON object and nothing else. It has to follow this JSON schema, with every property given and no other property added:\n"
            . \json_encode($schema, $flags)
            . "\n\nThe shape of the JSON, with stand-ins for the values:\n"
            . \json_encode(self::example($schema), $flags);
    }

    /** A value of the shape a schema describes: one item in every list. */
    protected static function example(array $schema)
    {
        switch ($schema['type'] ?? '') {
            case 'object':
                return (object) array_map([self::class, 'example'], $schema['properties'] ?? []);
            case 'array':
                return [self::example($schema['items'] ?? [])];
            case 'integer':
                return 12;
        }

        return (string) ($schema['enum'][0] ?? '…');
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
                // What the API says about a key may repeat a part of it.
                return ['ASTROID_AI_ERROR_KEY_REJECTED', ''];
            case 404:
                return ['ASTROID_AI_ERROR_MODEL', $detail];
            case 400:
            // No balance left is not a matter of waiting.
            case 402:
            case 413:
            case 422:
                return ['ASTROID_AI_ERROR_REQUEST', $detail];
            case 429:
                return ['ASTROID_AI_ERROR_RATE', ''];
            case 503:
                return ['ASTROID_AI_ERROR_OVERLOADED', ''];
        }

        return ['ASTROID_AI_ERROR_FAILED', 'HTTP ' . $status];
    }
}
