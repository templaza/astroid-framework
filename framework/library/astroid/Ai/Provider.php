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
 * A service that writes for Astroid: Claude, and others later. The rest of the AI code only knows
 * this interface, so a provider is one class.
 */
interface Provider
{
    /**
     * Ask for an answer that follows a JSON schema.
     *
     * @param string $instructions  What the model is and how it works: the same for every request
     * @param string $reference     Long material that is the same for many requests (the catalog
     *                              of widgets): the provider may keep it in its prompt cache
     * @param string $request       What is asked now
     * @param array  $schema        The JSON schema of the answer. Every object lists all its
     *                              properties as required and has additionalProperties false
     *
     * @return array  data (the decoded answer), model, and usage: input, output, cached (tokens)
     *
     * @throws AiException  when the provider fails or declines
     */
    public function ask(string $instructions, string $reference, string $request, array $schema): array;
}
