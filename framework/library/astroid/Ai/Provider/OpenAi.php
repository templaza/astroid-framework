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
 * OpenAI, through the Responses API (https://developers.openai.com/api/reference/resources/responses/methods/create).
 *
 * Like the adapter of Claude it sends the request with the HTTP client it is given. The answer
 * is asked for as structured output (text.format with a strict JSON schema), so it is JSON of
 * the schema. OpenAI caches the start of a prompt by itself: the instructions and the catalog
 * come first for that, the request last.
 */
class OpenAi implements Provider
{
    public const ENDPOINT      = 'https://api.openai.com/v1/responses';
    public const DEFAULT_MODEL = 'gpt-6.3-astra';
    public const EFFORTS       = ['low', 'medium', 'high'];

    /**
     * The models OpenAI switched off on 11 December 2026, and the ones it names in their place
     * (https://developers.openai.com/api/docs/deprecations). A dated ID, such as
     * gpt-5-2025-08-07, went with its model. gpt-5.1 and later are other models.
     */
    protected const RETIRED = [
        'gpt-5'      => 'gpt-6.2-sol',
        'gpt-5-mini' => 'gpt-6.1-terra',
        'gpt-5-nano' => 'gpt-6-luna',
        'gpt-5-pro'  => 'gpt-6.2-sol',
        'o3'         => 'gpt-6.2-sol',
        'o3-pro'     => 'gpt-6.2-sol',
    ];

    /** A request without streaming has to end before the HTTP clients give up. */
    protected const MAX_TOKENS = 16000;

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
        // A site that was set up with a model that is gone keeps working.
        $this->model   = self::RETIRED[preg_replace('/-\d{4}-\d{2}-\d{2}$/', '', strtolower($this->model))] ?? $this->model;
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
            'model' => $this->model,
            'input' => [
                ['role' => 'system', 'content' => $instructions . "\n\n" . $reference],
                ['role' => 'user', 'content' => $request],
            ],
            'max_output_tokens' => self::MAX_TOKENS,
            'reasoning'         => ['effort' => $this->effort],
            'text'              => ['format' => ['type' => 'json_schema', 'name' => 'astroid_answer', 'schema' => $schema, 'strict' => true]],
            // The answer is used once: OpenAI need not keep it.
            'store'             => false,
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

        if (($data['status'] ?? '') === 'incomplete') {
            $reason = (string) ($data['incomplete_details']['reason'] ?? '');
            throw new AiException($reason === 'content_filter' ? 'ASTROID_AI_ERROR_REFUSED' : 'ASTROID_AI_ERROR_TOO_LONG', $reason === 'content_filter' ? 422 : 502);
        }
        $answer = null;
        foreach (isset($data['output']) && is_array($data['output']) ? $data['output'] : [] as $item) {
            if (!is_array($item) || ($item['type'] ?? '') !== 'message' || !is_array($item['content'] ?? null)) {
                continue;
            }
            foreach ($item['content'] as $part) {
                if (is_array($part) && ($part['type'] ?? '') === 'refusal') {
                    throw new AiException('ASTROID_AI_ERROR_REFUSED', 422);
                }
                if ($answer === null && is_array($part) && ($part['type'] ?? '') === 'output_text') {
                    $answer = \json_decode((string) ($part['text'] ?? ''), true);
                }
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
                'input'  => (int) ($usage['input_tokens'] ?? 0),
                'output' => (int) ($usage['output_tokens'] ?? 0),
                'cached' => (int) ($usage['input_tokens_details']['cached_tokens'] ?? 0),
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
        if ($status === 400 && ($data['error']['code'] ?? '') === 'model_not_found') {
            $status = 404;
        }
        switch ($status) {
            case 401:
            case 403:
                // What the API says about a key may repeat a part of it.
                return ['ASTROID_AI_ERROR_KEY_REJECTED', ''];
            case 404:
                return ['ASTROID_AI_ERROR_MODEL', $detail];
            case 400:
            case 413:
            case 422:
                return ['ASTROID_AI_ERROR_REQUEST', $detail];
            case 429:
                // No credit left is not a matter of waiting.
                return ($data['error']['code'] ?? '') === 'insufficient_quota' ? ['ASTROID_AI_ERROR_REQUEST', $detail] : ['ASTROID_AI_ERROR_RATE', ''];
            case 503:
                return ['ASTROID_AI_ERROR_OVERLOADED', ''];
        }

        return ['ASTROID_AI_ERROR_FAILED', 'HTTP ' . $status];
    }
}
