<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2025 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Astroid\Element;

use Astroid\Builder\Mode;
use Astroid\Helper;
use Astroid\Helper\CustomCss;
use Astroid\Helper\Media;
use Astroid\Helper\Style;
use Astroid\Framework;
use Joomla\CMS\Factory;
use Joomla\CMS\Log\Log;
use Joomla\Registry\Registry;
use Joomla\CMS\Uri\Uri;
use ScssPhp\ScssPhp\Exception\SassException;

defined('_JEXEC') or die;

class BaseElement
{
    protected $_data, $_tag = 'div', $_classes = [], $_attributes = [];
    public $id, $unqid, $params, $type, $style, $style_dark, $content = '';
    public int $state = 1;
    public bool $isAssigned = true;
    public array $devices = [];
    public array $options = [];
    public string $role = '';
    public bool $isRoot = false;
    public array $is_loaded = [];
    /**
     * Where the element is in the data of its layout: the indexes of its section, row, column and
     * element, joined by "/". The parent sets it while rendering.
     */
    public string $path = '';
    public function __construct($data, $devices, $options = array(), $role = '')
    {
        $this->_data    = $data;
        $this->devices  = $devices;
        $this->options  = $options;
        $this->role     = $role;
        $this->id       = $data['id'];
        $this->unqid    = $data['id'];
        $this->type     = isset($data['type']) ? $data['type'] : 'element';
        $this->state    = isset($data['state']) ? intval($data['state']) : 1;
        $this->params   = new Registry();
        if (isset($data['params']) && !empty($data['params'])) {
            $params = [];
            foreach ($data['params'] as $param) {
                $params[$param['name']] = $param['value'];
            }
            $this->params->loadArray($params);
        }

        $this->addClass('astroid-' . Helper::slugify($this->type));

        $this->_id();
        $this->_tag         =   $this->params->get('astroid_element_tag', 'div');
        $this->isRoot       =   $this->role === 'root';
        $this->isAssigned   =   $this->_checkAssignments();
        $this->style        =   new Style('#' . $this->getAttribute('id'), '', $this->isRoot);
        $this->style_dark   =   new Style('#' . $this->getAttribute('id'), 'dark', $this->isRoot);
    }

    protected function wrap(): string
    {
        if (empty($this->content) && $this->state && $this->isAssigned && $this instanceof Element && $this->path !== '' && Mode::active() && $this->_blankPlace()) {
            // An element with nothing to show has no place in the page. In the preview of the
            // builder it gets one, so it can be seen, selected and given its content.
            $this->_builderAttributes();
            $this->addAttribute('data-astroid-blank', htmlspecialchars((string) $this->params->get('title', $this->type), ENT_QUOTES, 'UTF-8'));
            return "<div{$this->_attrbs()}></div>";
        }
        if (empty($this->content) || !$this->state || !$this->isAssigned) {
            return '';
        }
        $assignment_type =   $this->params->get('assignment_type', 1);
        if ($assignment_type == 0) {
            return '';
        }
        $app = Factory::getApplication();
        $jinput = $app->input;
        $menuId = $jinput->get('Itemid', 0, 'INT');

        $assignment =   $this->params->get('assignment', "");
        if (($assignment_type == 2 || $assignment_type == 3) && $assignment) {
            $assignment =   \json_decode($assignment, true);
            if (($assignment_type == 2 && (!isset($assignment[$menuId]) || !$assignment[$menuId])) || ($assignment_type == 3 && isset($assignment[$menuId]) && $assignment[$menuId])) {
                return '';
            }
        }
        $astroid_element_visibility =   $this->params->get('astroid_element_visibility', "allPage");
        if ($astroid_element_visibility == "currentPage") {
            $menu = $app->getMenu();
            $item = $menu->getItem($menuId);
            if (empty($item)) {
                return '';
            }
            if ((isset($item->query['option']) && $item->query['option'] != $jinput->get('option', '')) || (isset($item->query['view']) && $item->query['view'] != $jinput->get('view', '')) || (isset($item->query['layout']) && $item->query['layout'] != $jinput->get('layout', ''))) {
                return '';
            }
        }
        $this->_styles();
        $max_width                  =   $this->params->get('max_width','');
        $max_width_breakpoint       =   $this->params->get('max_width_breakpoint','');
        if ($max_width) {
            $class_maxwidth         =   'as-width' . ($max_width_breakpoint ? '-' . $max_width_breakpoint : '') . '-' . $max_width;
        } else {
            $class_maxwidth         =   '';
        }
        Helper::triggerEvent('onAstroidPrepareContent', ['element' => &$this, 'context' => 'layout.element.content']);
        $this->_builderAttributes();
        $content    =   '';
        if ($class_maxwidth) {
            if ($this->type === 'row') {
                $block_align                =   $this->params->get('block_align','');
                $block_align_breakpoint     =   $this->params->get('block_align_breakpoint','');
                $block_align_fallback       =   $this->params->get('block_align_fallback','');

                $block_align_class          =   '';
                if ($max_width && $block_align) {
                    $block_align_class      =   'w-100 d-flex justify-content' . ($block_align_breakpoint ? '-' . $block_align_breakpoint : '') . '-' . $block_align . ($block_align_fallback ? ' justify-content-' . $block_align_fallback : '');
                }
                $content            .=  '<div class="'.$block_align_class.'"><div class="'.$class_maxwidth.'">' . "<{$this->_tag}{$this->_attrbs()}>" . $this->content . "</{$this->_tag}>" . '</div></div>';
            } else {
                $content            .=  "<{$this->_tag}{$this->_attrbs()}>".'<div class="'.$class_maxwidth.'">'. $this->content .'</div>'."</{$this->_tag}>";
            }
        } else {
            $content                .=  "<{$this->_tag}{$this->_attrbs()}>" . $this->content . "</{$this->_tag}>";
        }
        return $content;
    }

    /**
     * Whether an element without content gets a place in the preview of the builder. A widget
     * does: it has nothing to show until it is given its content. A part of the page that is
     * empty on this page does not, or the preview would not look like the page: a module position
     * without modules here, the component, the messages, the banner, the parts of an article.
     */
    protected function _blankPlace(): bool
    {
        if ($this->type === 'module_position') {
            // Only as long as no position or module is chosen.
            return $this->params->get('type', '') === 'module'
                ? empty($this->params->get('module', 0))
                : trim((string) $this->params->get('position', '')) === '';
        }
        return !in_array($this->type, ['component', 'message', 'banner'], true) && !str_starts_with((string) $this->type, 'article_');
    }

    protected function _checkAssignments(): bool
    {
        $assignment_type =   $this->params->get('assignment_type', 1);
        if ($assignment_type == 0) {
            return false;
        }
        $app = Factory::getApplication();
        $jinput = $app->input;
        $menuId = $jinput->get('Itemid', 0, 'INT');

        $assignment =   $this->params->get('assignment', "");
        if (($assignment_type == 2 || $assignment_type == 3) && $assignment) {
            $assignment =   \json_decode($assignment, true);
            if (($assignment_type == 2 && (!isset($assignment[$menuId]) || !$assignment[$menuId])) || ($assignment_type == 3 && isset($assignment[$menuId]) && $assignment[$menuId])) {
                return false;
            }
        }

        return true;
    }

    /**
     * In the preview frame of the builder every part of the page says which part of the layout
     * data it comes from. Ids are not enough for that: layouts made before Astroid 3 repeat them.
     */
    protected function _builderAttributes(): void
    {
        if ($this->path === '' || !Mode::active()) {
            return;
        }
        if ($this instanceof Section) {
            $kind = 'section';
        } elseif ($this instanceof Row) {
            $kind = 'row';
        } elseif ($this instanceof Column) {
            $kind = 'column';
        } else {
            $kind = 'element';
        }
        $escape = static function ($value): string {
            return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        };
        $this->addAttribute('data-astroid-id', $escape($this->unqid));
        $this->addAttribute('data-astroid-kind', $kind);
        $this->addAttribute('data-astroid-type', $kind === 'element' ? $escape($this->type) : $kind);
        $this->addAttribute('data-astroid-path', $escape($this->path));
        $source = (string) ($this->options['source'] ?? '');
        if ($source === '' && ($this->options['layout_type'] ?? '') === 'article_layouts') {
            // An article without a layout of its own uses the article layout named "default".
            $source = 'default';
        }
        if ($source !== '') {
            // The part belongs to a sub layout or an article layout, not to the layout of the page.
            $this->addAttribute('data-astroid-layout', $escape($source));
            $this->addAttribute('data-astroid-layout-type', $escape($this->options['layout_type'] ?? 'layouts'));
        } elseif (Mode::otherPage()) {
            // The page shows another page layout than the one that is being edited.
            $this->addAttribute('data-astroid-layout', 'page');
            $this->addAttribute('data-astroid-layout-type', 'page');
        }
    }

    protected function _attrbs(): string
    {
        $this->_getclasses();
        $attributes = [];
        if (!empty($this->_classes)) {
            $classes = array_unique($this->_classes);
            $attributes[] = 'class="' . implode(' ', $classes) . '"';
        }
        if (!empty($this->_attributes)) {
            foreach ($this->_attributes as $prop => $value) {
                $attributes[] = $prop . '="' . $value . '"';
            }
        }
        return !empty($attributes) ? ' ' . implode(' ', $attributes) : '';
    }

    protected function _id(): void
    {
        $customid = $this->params->get('customid', '');
        if (!empty($customid)) {
            $this->id = $customid;
        } else {
            $prefix = !empty($this->params->get('title')) ? $this->params->get('title') : 'astroid-' . $this->type;
            $this->id = Helper::shortify($prefix) . '-' . $this->id;
        }
        if (!empty($this->id)) {
            $this->addAttribute('id', $this->id);
        }
    }

    public function addClass($class): void
    {
        if (!empty($class)) {
            $this->_classes[] = $class;
        }
    }

    public function addAttribute($prop, $value): void
    {
        $this->_attributes[$prop] = $value;
    }

    protected function getAttribute($prop)
    {
        if (isset($this->_attributes[$prop])) {
            return $this->_attributes[$prop];
        }
        return null;
    }

    protected function _getclasses(): void
    {
        $max_width                  =   $this->params->get('max_width','');
        $block_align                =   $this->params->get('block_align','');
        $block_align_breakpoint     =   $this->params->get('block_align_breakpoint','');
        $block_align_fallback       =   $this->params->get('block_align_fallback','');

        if ($max_width && $block_align && $this->type !== 'row') {
            if ($this->type !== 'column') {
                $this->addClass('w-100');
            }
            $this->addClass('d-flex justify-content' . ($block_align_breakpoint ? '-' . $block_align_breakpoint : '') . '-' . $block_align . ($block_align_fallback ? ' justify-content-' . $block_align_fallback : ''));
        }

        $text_alignment             =   $this->params->get('text_alignment','');
        $text_alignment_breakpoint  =   $this->params->get('text_alignment_breakpoint','');
        $text_alignment_fallback    =   $this->params->get('text_alignment_fallback','');

        if ($text_alignment) {
            $this->addClass('text' . ($text_alignment_breakpoint ? '-' . $text_alignment_breakpoint : '') . '-' . $text_alignment . ($text_alignment_fallback ? ' text-' . $text_alignment_fallback : ''));
        }

        $this->addClass($this->params->get('customclass', ''));
        $this->addClass($this->params->get('hideonxs', 0) ? 'hideonxs' : '');
        $this->addClass($this->params->get('hideonsm', 0) ? 'hideonsm' : '');
        $this->addClass($this->params->get('hideonmd', 0) ? 'hideonmd' : '');
        $this->addClass($this->params->get('hideonlg', 0) ? 'hideonlg' : '');
        $this->addClass($this->params->get('hideonxl', 0) ? 'hideonxl' : '');
        $this->addClass($this->params->get('hideonxxl', 0) ? 'hideonxxl' : '');
    }

    protected function _sticky(): void
    {
        $sticky_effect          =   $this->params->get('astroid_element_sticky_effect','');
        if (!empty($sticky_effect)) {
            $sticky_effect_breakpoint   =   $this->params->get('astroid_element_sticky_effect_breakpoint','');
            $sticky_effect_offset       =   $this->params->get('astroid_element_sticky_effect_offset', '');
            $this->addClass('sticky' . ($sticky_effect_breakpoint ? '-' . $sticky_effect_breakpoint : '') . '-' . $sticky_effect);
            if (!empty($sticky_effect_offset)) {
                $sticky_effect_offset   =   json_decode($sticky_effect_offset, true);
                $this->style->addResponsiveCSS($sticky_effect, $sticky_effect_offset, $sticky_effect_offset['postfix']);
            }
        }
    }

    protected function _styles(): void
    {
        $this->_background();
        $this->_border();
        $this->_marginPadding();
        $this->_sticky();
        $this->_typography();
        $this->_transform();
        $this->_animation();
        $this->_customCSS();
        $this->style->render();
        $this->style_dark->render();
    }

    protected function _customCSS(): void
    {
        $custom_css = trim((string) $this->params->get('custom_css', ''));
        if ($custom_css !== '') {
            try {
                $css = CustomCss::compile((string) $this->id, $custom_css);
            } catch (SassException $e) {
                // Custom CSS with a mistake in it is left out, so the page still shows.
                Log::add('Custom CSS of element "' . $this->id . '" (' . $this->type . ') was skipped: ' . $e->getMessage(), Log::WARNING, 'astroid');
                return;
            }
            // Only spaces or comments compile to nothing, and Joomla refuses an empty inline style.
            if ($css !== '') {
                Framework::getDocument()->getWA()->addInlineStyle($css);
            }
        }
    }

    protected function _border(): void
    {
        $border = json_decode($this->params->get('border_style', ''), true);
        if (!empty($border)) {
            $this->style->addBorder($border, 'global', $this->isRoot);
        }
        $border_radius = $this->params->get('border_radius', '');
        $this->style->addResponsiveCSS('border-radius', $border_radius, 'px');
    }

    protected function _background(): void
    {
        $background = $this->params->get('background_setting', '');
        if (empty($background)) {
            return;
        }
        $enable_background_parallax = $this->params->get('enable_background_parallax', 0);
        switch ($background) {
            case 'color': // if color background
                $background_color   =   Style::getColor($this->params->get('background_color', ''));
                $this->style->addCss('background-color', $background_color['light']);
                $this->style_dark->addCss('background-color', $background_color['dark']);
                break;
            case 'image': // if image background
                $background_color   =   Style::getColor($this->params->get('img_background_color', ''));
                $this->style->addCss('background-color', $background_color['light']);
                $this->style_dark->addCss('background-color', $background_color['dark']);
                $image = $this->params->get('background_image', '');
                $image_dark = $this->params->get('background_image_dark', '');
                if (!empty($image) || !empty($image_dark)) {
                    if (!empty($image)) {
                        $this->style->addCss('background-image', 'url(' . Uri::base(true) . '/' . Media::getPath() . '/' . $image . ')');
                    }
                    if (!empty($image_dark)) {
                        $this->style_dark->addCss('background-image', 'url(' . Uri::base(true) . '/' . Media::getPath() . '/' . $image_dark . ')');
                    }
                    $this->style->addCss('background-repeat', $this->params->get('background_repeat', ''));
                    $this->style->addCss('background-size', $this->params->get('background_size', ''));
                    $this->style->addCss('background-attachment', $this->params->get('background_attchment', ''));
                    $this->style->addCss('background-position', $this->params->get('background_position', ''));
                    if ($enable_background_parallax) {
                        $this->addParallax('image');
                    }
                    $this->addOverlayColor();
                }
                break;
            case 'video': // if video background
                $video = $this->params->get('background_video', '');
                $poster = $this->params->get('background_image', '');
                if (!empty($video)) {
                    $this->addAttribute('data-as-video-bg', Uri::base(true) . '/' . Media::getPath() . '/' . $video);
                    $this->addAttribute('data-as-video-poster', Uri::base(true) . '/' . Media::getPath() . '/' . $poster);
                    foreach (['data-as-video-bg-dark' => 'background_video_dark', 'data-as-video-poster-dark' => 'background_image_dark'] as $attribute => $name) {
                        $file = $this->params->get($name, '');
                        if (!empty($file)) {
                            $this->addAttribute($attribute, htmlspecialchars(Uri::base(true) . '/' . Media::getPath() . '/' . $file, ENT_QUOTES, 'UTF-8'));
                        }
                    }
                    if ($enable_background_parallax) {
                        $this->addParallax('video');
                    }
                    Framework::getDocument()->loadVideoBG();
                    $this->addOverlayColor();
                }
                break;
            case 'gradient': // if gradient background
                $this->style->addCss('background-image', Style::getGradientValue($this->params->get('background_gradient', '')));
                $this->style_dark->addCss('background-image', Style::getGradientValue($this->params->get('background_gradient_dark', '')));
                break;
        }
    }

    protected function addParallax($type): void
    {
        $parallax_speed = $this->params->get('background_parallax_speed', 0.3);
        $parallax_scrub = $this->params->get('background_parallax_scrub', 2);
        $parallax = [];
        $parallax['type'] = $type;
        $parallax['speed'] = $parallax_speed;
        $parallax['scrub'] = $parallax_scrub;
        $this->addAttribute('data-parallax', htmlspecialchars(json_encode($parallax), ENT_QUOTES, 'UTF-8'));
        $document = Framework::getDocument();
        $document->loadGSAP('ScrollTrigger');
        if ($type == 'image') {
            $document->getWA()->useScript('astroid.parallax');
        }
    }

    protected function addOverlayColor(): void {
        $overlay_type   =   $this->params->get('background_image_overlay', '');
        if (!empty($overlay_type)) {
            $background = $this->params->get('background_setting', '');
            $overlay_style_cls      =   '.astroid-element-overlay';
            if ($background == 'video') {
                $this->addClass('position-relative');
                $overlay_style_cls  =   ' > ' . $overlay_style_cls;
            } else {
                $this->addClass('position-relative astroid-element-overlay');
            }

            switch ($overlay_type) {
                case 'color':
                    $background_image_overlay_color     =   Style::getColor($this->params->get('background_image_overlay_color', ''));
                    if (!empty($background_image_overlay_color)) {
                        $overlay_style   =   new Style('#' . $this->getAttribute('id') . $overlay_style_cls . ':before', '', $this->isRoot);
                        $overlay_style->addCss('background-color', $background_image_overlay_color['light']);
                        $overlay_style->render();

                        $overlay_style   =   new Style('#' . $this->getAttribute('id') . $overlay_style_cls . ':before', 'dark', $this->isRoot);
                        $overlay_style->addCss('background-color', $background_image_overlay_color['dark']);
                        $overlay_style->render();
                    }
                    break;
                case 'gradient':
                    $background_image_overlay_gradient  =   $this->params->get('background_image_overlay_gradient', '');
                    if (!empty($background_image_overlay_gradient)) {
                        $overlay_style   =   new Style('#' . $this->getAttribute('id') . $overlay_style_cls . ':before', '', $this->isRoot);
                        $overlay_style->addCss('background-image', Style::getGradientValue($background_image_overlay_gradient));
                        $overlay_style->render();
                    }
                    break;
                case 'pattern':
                    $background_image_overlay_pattern   =   $this->params->get('background_image_overlay_pattern', '');
                    $background_image_overlay_color     =   Style::getColor($this->params->get('background_image_overlay_color', ''));
                    if (!empty($background_image_overlay_pattern)) {
                        $overlay_style   =   new Style('#' . $this->getAttribute('id') . $overlay_style_cls . ':before', '', $this->isRoot);
                        if ($background_image_overlay_color) {
                            $overlay_style_dark   =   new Style('#' . $this->getAttribute('id') . $overlay_style_cls . ':before', 'dark', $this->isRoot);
                            $overlay_style->addCss('background-color', $background_image_overlay_color['light']);
                            $overlay_style_dark->addCss('background-color', $background_image_overlay_color['dark']);
                            $overlay_style_dark->render();
                        }
                        $overlay_style->addCss('background-image', 'url(' . Uri::root() . Media::getPath() . '/' . $background_image_overlay_pattern . ')');
                        $overlay_style->render();
                    }
                    break;
            }
        }
    }

    protected function _marginPadding(): void
    {
        $margin = $this->params->get('margin', '');
        $padding = $this->params->get('padding', '');
        Style::setSpacingStyle($this->style, $margin, 'margin');
        Style::setSpacingStyle($this->style, $padding, 'padding');
    }

    protected function _typography(): void
    {
        if (!$this->params->get('custom_colors', 0)) {
            return;
        }
        $text_color =   Style::getColor($this->params->get('text_color', ''));
        $this->style->addCss('color', $text_color['light']);
        $this->style_dark->addCss('color', $text_color['dark']);

        $link_color         =   Style::getColor($this->params->get('link_color', ''));
        $link_hover_color   =   Style::getColor($this->params->get('link_hover_color', ''));
        $link = $this->style->addChild('a');
        $linkHover = $this->style->addChild('a:hover');
        $link->addCss('color', $link_color['light']);
        $linkHover->addCss('color', $link_hover_color['light']);

        $link_dark      = $this->style_dark->addChild('a');
        $linkHover_dark = $this->style_dark->addChild('a:hover');
        $link_dark->addCss('color', $link_color['dark']);
        $linkHover_dark->addCss('color', $link_hover_color['dark']);
    }

    protected function _transform(): void
    {
        $transform = new Helper\Transform($this);
        $this->is_loaded['transform'] =   $transform->isLoaded();
    }

    protected function _animation(): void
    {
        $animation = $this->params->get('animation', '');
        if (empty($animation) || !empty($this->is_loaded['transform'])) {
            return;
        }
        $document = Framework::getDocument();

        $this->addAttribute('data-animation', $animation);

        $delay = $this->params->get('animation_delay', '');
        if (!empty($delay)) {
            $this->addAttribute('data-animation-delay', $delay);
        }

        $duration = $this->params->get('animation_duration', '');
        if (!empty($duration)) {
            $this->addAttribute('data-animation-duration', $duration);
        }

        $this->addAttribute('style', 'visibility: hidden;');
        if (Helper::isPro()) {
            $animation_element = $this->params->get('animation_element', '');
            if (!empty($animation_element)) {
                $this->addAttribute('data-animation-element', $animation_element);
            }
            $this->addAttribute('data-animation-loop', $this->params->get('animation_loop', 0));
            $this->addAttribute('data-animation-stagger', $this->params->get('animation_stagger', 200));
        }
        $document->loadAnimation();
    }

    protected function _setColumnHeight($object = ''): void
    {
        if (empty($object)) {
            return;
        }
        $astroid_element_height_type = $this->params->get('astroid_element_height_type', '');
        if ($astroid_element_height_type == 'basic') {
            $astroid_element_height =  $this->params->get('astroid_element_height','');
            if (!empty($astroid_element_height)) {
                $astroid_element_height   =   json_decode($astroid_element_height, true);
                $this->style->child($object)->addResponsiveCSS('min-height', $astroid_element_height, $astroid_element_height['postfix']);
            }
        } elseif ($astroid_element_height_type == 'custom') {
            $astroid_element_custom_height =  $this->params->get('astroid_element_custom_height','');
            if (!empty($astroid_element_custom_height)) {
                $this->style->child($object)->addCss('min-height', $astroid_element_custom_height);
            }
        }
    }
}
