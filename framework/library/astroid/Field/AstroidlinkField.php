<?php
/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */
namespace Astroid\Field;
defined('_JEXEC') or die;
use Astroid\Helper\Link;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\Uri\Uri;
/**
 * A link: an address that is typed, or a page of the site that is picked from a list
 * (menu item, article, category, and what plugins add). The value is the address as text,
 * like the value of astroidtext, so a field can change its type without losing what is saved.
 *
 * sources="menu,article" limits the lists the field offers.
 */
class AstroidlinkField extends FormField {

   /**
    * The form field type.
    *
    * @var    string
    */
   protected $type = 'astroidlink';
    protected $ordering;

   /**
    * Method to get the field input markup.
    *
    * @return  string  The field input markup.
    */
   protected function getInput() {
       $sources = isset($this->element['sources']) ? explode(',', (string) $this->element['sources']) : [];
       $json =   [
           'id'      =>  $this->id,
           'name'    =>  $this->name,
           'value'   =>  $this->value,
           'hint'    =>  $this->hint,
           'dynamic' => isset($this->element['dynamic']) && (bool)$this->element['dynamic'],
           'sources' =>  Link::sources($sources),
           'ajax'    =>  Uri::root().'administrator/index.php?option=com_ajax&astroid=links',
           'type'    =>  strtolower($this->type),
       ];

       return json_encode($json);
   }
}
