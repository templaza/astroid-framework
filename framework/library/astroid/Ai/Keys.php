<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Astroid\Ai;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\Registry\Registry;

defined('_JEXEC') or die;

/**
 * The API keys while the options of the Astroid component are saved.
 *
 * When that fails, Joomla keeps everything that was sent in the session of the user, to fill the form
 * again, and the debug bar shows what was sent. A key must not end up in either. So the keys are taken
 * out of the request before Joomla reads it, and put back into the options right before they are stored.
 * The form never holds a stored key (see AikeyField): a field that is sent empty keeps the key.
 */
class Keys
{
    /** The options that hold a key. */
    public const NAMES = ['ai_api_key', 'ai_openai_key', 'ai_deepseek_key'];

    /** Added to the name of an option: the checkbox that removes its key. */
    public const REMOVE = '_remove';

    /** The keys that were sent, by option: '' to remove the key, null to keep it. */
    protected static ?array $sent = null;

    /**
     * Take the keys out of the request that saves the options of the component.
     */
    public static function take(): void
    {
        $input = Factory::getApplication()->input;
        if ($input->getMethod() !== 'POST' || $input->getCmd('option', '') !== 'com_config' || $input->getCmd('component', '') !== 'com_astroid') {
            return;
        }
        $form = $input->post->get('jform', [], 'RAW');
        if (!is_array($form) || !$form) {
            return;
        }
        self::$sent = [];
        foreach (self::NAMES as $name) {
            $key = $form[$name] ?? '';
            $key = is_string($key) ? trim($key) : '';
            self::$sent[$name] = $key !== '' ? $key : (empty($form[$name . self::REMOVE]) ? null : '');
        }
        foreach ([$input, $input->post] as $source) {
            $data = $source->get('jform', [], 'RAW');
            $source->set('jform', self::without(is_array($data) ? $data : []));
        }
        // The debug bar reads these.
        foreach (['_POST', '_REQUEST'] as $global) {
            if (isset($GLOBALS[$global]['jform']) && is_array($GLOBALS[$global]['jform'])) {
                $GLOBALS[$global]['jform'] = self::without($GLOBALS[$global]['jform']);
            }
        }
    }

    /**
     * Put the keys into the options that are about to be stored.
     *
     * @param   object  $table  The row of the component in #__extensions
     */
    public static function put(object $table): void
    {
        if (self::$sent === null || ($table->type ?? '') !== 'component' || ($table->element ?? '') !== 'com_astroid') {
            return;
        }
        $params = new Registry($table->params);
        $stored = ComponentHelper::getParams('com_astroid');
        foreach (self::$sent as $name => $key) {
            $params->set($name, $key ?? (string) $stored->get($name, ''));
        }
        $table->params = $params->toString();
        self::$sent    = null;
    }

    protected static function without(array $form): array
    {
        foreach (self::NAMES as $name) {
            unset($form[$name], $form[$name . self::REMOVE]);
        }

        return $form;
    }
}
