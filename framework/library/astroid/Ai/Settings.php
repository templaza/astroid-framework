<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Astroid\Ai;

use Astroid\Ai\Provider\Claude;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Http\HttpFactory;
use Joomla\Registry\Registry;

defined('_JEXEC') or die;

/**
 * The AI options of the Astroid component (Options, tab AI): whether it is on, which provider,
 * its API key and its model. The site owner brings the key; it stays on the server and is never
 * part of anything that is sent to the browser or written to a log.
 */
class Settings
{
    public const PERMISSION = 'astroid.ai';

    /** The providers there is an adapter for. */
    public const PROVIDERS = ['claude'];

    public bool $enabled = false;

    public string $provider = 'claude';

    public string $model = '';

    public string $effort = 'medium';

    protected string $key = '';

    public function __construct(?Registry $params = null)
    {
        $params = $params ?: new Registry();
        $this->enabled  = (int) $params->get('ai_enabled', 0) === 1;
        $provider       = (string) $params->get('ai_provider', 'claude');
        $this->provider = in_array($provider, self::PROVIDERS, true) ? $provider : 'claude';
        $this->key      = trim((string) $params->get('ai_api_key', ''));
        $this->model    = trim((string) $params->get('ai_model', ''));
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

        return new Claude($this->key, $this->model !== '' ? $this->model : Claude::DEFAULT_MODEL, $this->effort, $post);
    }
}
