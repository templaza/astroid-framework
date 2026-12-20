<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Astroid\Ai;

defined('_JEXEC') or die;

/**
 * The AI could not do what was asked. The message is the key of a text of the language file of
 * the library (ASTROID_AI_ERROR_…), detail is what the provider said about it, and the code is
 * the HTTP status the request ends with. Neither ever holds the API key.
 */
class AiException extends \RuntimeException
{
    public string $detail = '';

    public function __construct(string $key, int $code = 500, string $detail = '')
    {
        parent::__construct($key, $code);
        $this->detail = $detail;
    }
}
