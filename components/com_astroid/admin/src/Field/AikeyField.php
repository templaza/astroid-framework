<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Joomla\Component\Astroid\Administrator\Field;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Form\Field\PasswordField;
use Joomla\CMS\Language\Text;
use Joomla\Registry\Registry;

\defined('_JEXEC') or die;

/**
 * An API key in the options of the component. The key that is stored is not sent to the browser: the
 * field only tells that there is one. Left empty it keeps the key, a checkbox removes it. The system
 * plugin takes the keys out of the request and stores them (Astroid\Ai\Keys).
 */
class AikeyField extends PasswordField
{
    protected $type = 'Aikey';

    protected bool $stored = false;

    public function setup(\SimpleXMLElement $element, $value, $group = null)
    {
        $return       = parent::setup($element, $value, $group);
        $this->stored = is_string($this->value) && trim($this->value) !== '';
        $this->value  = '';
        if ($this->stored) {
            $this->hint = 'COM_ASTROID_CONFIG_AI_KEY_STORED';
        }

        return $return;
    }

    protected function getInput()
    {
        $html = parent::getInput();
        if ($this->stored) {
            $name = $this->fieldname . '_remove';
            $id   = $this->id . '_remove';
            $html .= '<div class="form-check mt-2">'
                . '<input type="checkbox" class="form-check-input" value="1" id="' . htmlspecialchars($id, ENT_QUOTES, 'UTF-8') . '" name="' . htmlspecialchars($this->getName($name), ENT_QUOTES, 'UTF-8') . '">'
                . '<label class="form-check-label" for="' . htmlspecialchars($id, ENT_QUOTES, 'UTF-8') . '">' . Text::_('COM_ASTROID_CONFIG_AI_KEY_REMOVE') . '</label>'
                . '</div>';
        }

        return $html;
    }

    public function filter($value, $group = null, ?Registry $input = null)
    {
        $value = parent::filter($value, $group, $input);
        // Without the system plugin of Astroid nothing puts the stored key back.
        if (!\defined('_ASTROID') && (!is_string($value) || trim($value) === '')) {
            return (string) ComponentHelper::getParams('com_astroid')->get($this->fieldname, '');
        }

        return $value;
    }
}
