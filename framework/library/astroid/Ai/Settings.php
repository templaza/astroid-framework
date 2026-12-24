<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Astroid\Ai;

use Astroid\Ai\Provider\Claude;
use Astroid\Ai\Provider\DeepSeek;
use Astroid\Ai\Provider\OpenAi;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Http\HttpFactory;
use Joomla\Registry\Registry;

defined('_JEXEC') or die;

/**
 * The AI options of the Astroid component (Options, tab AI): whether it is on, which provider,
 * its API key and its model, and how many requests a user may send in an hour. The site owner brings the key; it stays on the server and is never
 * part of anything that is sent to the browser or written to a log.
 */
class Settings
{
    public const PERMISSION = 'astroid.ai';

    /** The providers there is an adapter for. */
    public const PROVIDERS = ['claude', 'openai', 'deepseek'];

    /** The requests a user may send in an hour when the options do not say. */
    public const HOURLY_LIMIT = 120;

    public bool $enabled = false;

    public string $provider = 'claude';

    public string $model = '';

    public string $effort = 'medium';

    /** The requests a user may send to the provider in an hour, 0 for any number. */
    public int $limit = self::HOURLY_LIMIT;

    protected string $key = '';

    public function __construct(?Registry $params = null)
    {
        $params = $params ?: new Registry();
        $this->enabled  = (int) $params->get('ai_enabled', 0) === 1;
        $provider       = (string) $params->get('ai_provider', 'claude');
        $this->provider = in_array($provider, self::PROVIDERS, true) ? $provider : 'claude';
        // Each provider has its own key and model, so that changing the provider loses neither.
        $own            = $this->provider === 'claude' ? ['ai_api_key', 'ai_model'] : ['ai_' . $this->provider . '_key', 'ai_' . $this->provider . '_model'];
        $this->key      = trim((string) $params->get($own[0], ''));
        $this->model    = trim((string) $params->get($own[1], ''));
        $this->limit    = max(0, (int) $params->get('ai_hourly_limit', self::HOURLY_LIMIT));
        $this->effort   = (string) $params->get('ai_effort', 'medium');
    }

    public static function load(): self
    {
        try {
            return new self(ComponentHelper::isEnabled('com_astroid') ? ComponentHelper::getParams('com_astroid') : null);
        } catch (\Throwable $e) {
            return new self();
        }
    }

    /** On, and with a key: the AI can be asked. */
    public function ready(): bool
    {
        return $this->enabled && $this->key !== '';
    }

    /**
     * @throws AiException  when the AI is off or has no key
     */
    public function provider(): Provider
    {
        if (!$this->ready()) {
            throw new AiException('ASTROID_AI_ERROR_OFF', 503);
        }
        $post = static function (string $url, string $body, array $headers, int $timeout): array {
            $response = HttpFactory::getHttp()->post($url, $body, $headers, $timeout);

            return ['status' => (int) $response->getStatusCode(), 'body' => (string) $response->getBody()];
        };

        if ($this->provider === 'openai') {
            return new OpenAi($this->key, $this->model !== '' ? $this->model : OpenAi::DEFAULT_MODEL, $this->effort, $post);
        }
        if ($this->provider === 'deepseek') {
            return new DeepSeek($this->key, $this->model !== '' ? $this->model : DeepSeek::DEFAULT_MODEL, $this->effort, $post);
        }

        return new Claude($this->key, $this->model !== '' ? $this->model : Claude::DEFAULT_MODEL, $this->effort, $post);
    }
}
