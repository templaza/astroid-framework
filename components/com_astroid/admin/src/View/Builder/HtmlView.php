<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Joomla\Component\Astroid\Administrator\View\Builder;

use Astroid\Ai\Settings;
use Astroid\Builder\Target;
use Astroid\Framework;
use Astroid\Helper;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Version;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

\defined('_JEXEC') or die;

/**
 * The front-end builder: the page that holds the builder app (assets/vendor/builder/dist).
 *
 * index.php?option=com_astroid&view=builder&style={id of a site template style}
 * edits the layout of that style. With type, template and name it edits that sub layout or
 * article layout, and the style only says which page design the preview shows.
 *
 * Like Template Options, the builder is a document of its own, without the administrator
 * template around it: the settings of an element then look the same in both.
 */
class HtmlView extends BaseHtmlView
{
    /**
     * The configuration of the builder app.
     *
     * @var  array
     */
    public $config = [];

    /**
     * What the document needs: title, lang, dir, theme, nonce, styles and scripts.
     *
     * @var  array
     */
    public $page = [];

    public function display($tpl = null)
    {
        $app  = Factory::getApplication();
        $user = $app->getIdentity();
        if (!$user->authorise('astroid.layout.edit', 'com_astroid') && !$user->authorise('core.admin', 'com_astroid')) {
            throw new \Exception(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }
        if (!class_exists(Framework::class)) {
            throw new \Exception(Text::_('COM_ASTROID_CHECK_FRAMEWORK_MISSING'), 503);
        }

        $input = $app->input;
        $style = $input->getInt('style', 0);
        $type  = (string) $input->get('type', '', 'RAW');
        $name  = (string) $input->get('name', '', 'RAW');

        if ($type !== '' && $name !== '') {
            $target  = new Target($type, (string) $input->get('template', '', 'RAW'), $name);
            $style   = $this->styleOf($target->template, $style);
            $request = ['type' => $target->type, 'template' => $target->template, 'name' => $target->name, 'style' => $style];
            // The title the layout was given; its name is only how it is stored.
            $found   = \Astroid\Layout\Repository::get()->find($target->name, $target->template, $target->type);
            $title   = trim((string) ($found['title'] ?? '')) ?: $target->name;
            if ($target->type !== 'main_layouts') {
                // "Default" alone does not say which kind of layout it is.
                $title = Text::sprintf($target->type === 'layouts' ? 'COM_ASTROID_LAYOUTS_SUB_NAMED' : 'COM_ASTROID_LAYOUTS_ARTICLE_NAMED', $title);
            }
        } else {
            $target  = Target::ofStyle($style);
            $request = ['style' => $style];
            if ($target->type === Target::TYPE_STYLE) {
                $title = Text::sprintf('COM_ASTROID_LAYOUTS_STYLE_LAYOUT', $this->styleTitle($style));
            } else {
                // The style points at a main layout: that is what is edited.
                $found = \Astroid\Layout\Repository::get()->find($target->name, $target->template, $target->type);
                $title = trim((string) ($found['title'] ?? '')) ?: $target->name;
            }
        }
        // Fails here, with a clear message, when the layout does not exist.
        $target->read();

        // The forms of the elements are those of the template the layout belongs to.
        $template = Framework::getTemplate($style);
        foreach (['astroid', 'tpl_' . $template->template, $template->template, 'mod_menu'] as $extension) {
            Helper::loadLanguage($extension);
        }

        $this->config = [
            'endpoint' => Uri::base() . 'index.php',
            'token'    => Session::getFormToken(),
            'target'   => $request,
            'title'    => $title,
            'return'   => $this->returnUrl($target, $style),
            // Where a sub layout that the layout includes is edited: Close leads back here.
            'sublayout' => Route::_(
                'index.php?option=com_astroid&view=builder&from=builder&style=' . $style . '&type=layouts&template=' . rawurlencode($target->template)
                . '&name=__NAME__&ptype=' . $target->type . '&pname=' . rawurlencode($target->name) . '&pfrom=' . $input->getCmd('from', ''),
                false
            ),
            'text'     => $this->text(),
            'theme'    => $app->input->cookie->getCmd('astroid_colormode', 'light') === 'dark' ? 'dark' : 'light',
            // Whether the template has a dark colour mode: colour fields then take two colours.
            'colorMode' => (int) $template->getParams()->get('astroid_color_mode_enable', 0) === 1 ? 1 : 0,
            'keepalive' => ['url' => Uri::base() . 'index.php?option=com_ajax&format=json', 'interval' => $this->keepAlive()],
            'constant' => Helper\Constants::manager_configs($target->type === 'article_layouts' ? 'article' : ''),
            'language' => Helper::getLanguageStrings(),
        ];
        // The AI (Beta): for who may use it, when it is set up, and not for an article layout.
        if ($target->type !== 'article_layouts' && Settings::load()->ready()
            && ($user->authorise(Settings::PERMISSION, 'com_astroid') || $user->authorise('core.admin', 'com_astroid'))) {
            $languages = [];
            foreach (LanguageHelper::getKnownLanguages(JPATH_SITE) as $tag => $language) {
                $languages[] = ['tag' => (string) $tag, 'name' => (string) ($language['nativeName'] ?? $language['name'] ?? $tag)];
            }
            $this->config['ai'] = [
                'languages' => $languages,
                // What the plugins of the group astroid add: pages to start from, and actions on a widget.
                'ideas'     => \Astroid\Ai\Extension::ideas(),
                'actions'   => \Astroid\Ai\Extension::actions(),
                'language'  => (string) ComponentHelper::getParams('com_languages')->get('site', 'en-GB'),
                // "New with AI" of the list of layouts: the builder starts with the dialog.
                'open'      => $input->getInt('ai', 0) === 1,
            ];
        }

        $media   = Uri::root(true) . '/media/astroid/assets/';
        $version = '?' . (new Version())->getMediaVersion();
        $this->page = [
            'title'   => Text::sprintf('COM_ASTROID_BUILDER_PAGE_TITLE', $title),
            'lang'    => $app->getLanguage()->getTag(),
            'dir'     => $app->getLanguage()->isRtl() ? 'rtl' : 'ltr',
            'theme'   => $this->config['theme'],
            'nonce'   => (string) $app->get('csp_nonce', ''),
            'icon'    => $media . 'images/favicon.png',
            'styles'  => [
                $media . 'vendor/builder/dist/builder.css' . $version,
                $media . 'vendor/fontawesome/css/all.min.css' . $version,
                $media . 'vendor/linearicons/font.min.css' . $version,
            ],
            'scripts' => [
                ['src' => $media . 'vendor/bootstrap/js/bootstrap.bundle.min.js' . $version, 'module' => false],
                ['src' => $media . 'vendor/builder/dist/builder.js' . $version, 'module' => true],
            ],
        ];

        $html = $this->loadTemplate($tpl);

        $app->setHeader('Content-Type', 'text/html; charset=utf-8', true);
        $app->setHeader('Cache-Control', 'no-store, private', true);
        $app->setHeader('X-Robots-Tag', 'noindex, nofollow', true);
        $app->sendHeaders();
        echo $html;
        $app->close();
    }

    /**
     * How often, in milliseconds, the open builder asks the server to keep the login: a minute
     * before the session would end, and at least once an hour (the rule of Joomla's keep-alive).
     */
    protected function keepAlive(): int
    {
        $life    = (int) Factory::getApplication()->get('lifetime', 15) * 60000;
        $refresh = $life <= 60000 ? 45000 : $life - 60000;

        return $refresh > 3600000 || $refresh <= 0 ? 3600000 : $refresh;
    }

    /**
     * A site style of the template to preview with: the wanted one when it belongs to the
     * template, else its default style, else its first.
     */
    protected function styleOf(string $template, int $wanted): int
    {
        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName(['id', 'home']))
            ->from($db->quoteName('#__template_styles'))
            ->where($db->quoteName('template') . ' = :template')
            ->where($db->quoteName('client_id') . ' = 0')
            ->order($db->quoteName('id'))
            ->bind(':template', $template);
        $styles = $db->setQuery($query)->loadObjectList();
        if (!$styles) {
            throw new \Exception('Template style not found', 404);
        }
        $pick = (int) $styles[0]->id;
        foreach ($styles as $style) {
            if ((int) $style->id === $wanted) {
                return $wanted;
            }
            if ((string) $style->home !== '0') {
                $pick = (int) $style->id;
            }
        }

        return $pick;
    }

    protected function styleTitle(int $style): string
    {
        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName('title'))
            ->from($db->quoteName('#__template_styles'))
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':id', $style, ParameterType::INTEGER);

        return (string) $db->setQuery($query)->loadResult();
    }

    /**
     * Where Close leads: Template Options when the builder was opened there, the layout that
     * includes this sub layout when it was opened from that layout, else the list of the
     * component the layout is in, or the dashboard.
     */
    protected function returnUrl(Target $target, int $style): string
    {
        $input = Factory::getApplication()->input;
        $from  = $input->getCmd('from', '');
        if ($from === 'builder') {
            $from = $input->getCmd('pfrom', '');
            try {
                $type = (string) $input->getCmd('ptype', '');
                $url  = 'index.php?option=com_astroid&view=builder&style=' . $style . ($from !== '' ? '&from=' . $from : '');
                if ($type !== Target::TYPE_STYLE) {
                    $url .= '&type=' . \Astroid\Helper\Validate::layoutType($type) . '&template=' . rawurlencode($target->template)
                        . '&name=' . rawurlencode(\Astroid\Helper\Validate::layoutName($input->get('pname', '', 'RAW'), true));
                }

                return Route::_($url, false);
            } catch (\Throwable $e) {
                // Not a layout to go back to: leave as from a list.
            }
        }
        if ($from === 'options' && $style > 0) {
            return Route::_('index.php?option=com_ajax&astroid=manager&id=' . $style, false);
        }

        return Route::_('index.php?option=com_astroid' . ($from === 'layouts'
            ? '&view=' . (['layouts' => 'sublayouts', 'article_layouts' => 'articlelayouts'][$target->type] ?? 'mainlayouts') : ''), false);
    }

    /**
     * The texts of the builder app.
     */
    protected function text(): array
    {
        $text = [];
        foreach ([
            'addElement', 'addHere', 'addNew', 'addRow', 'addSection', 'aiActionDone', 'aiActionHelp', 'aiActionLanguage', 'aiActionNote',
            'aiActionNoteHint', 'aiActionOption', 'aiActionPrivacy', 'aiActionRun', 'aiActionSame', 'aiActionWorking', 'aiAddSection', 'aiBack', 'aiBeta', 'aiButton', 'aiCancel',
            'aiDone', 'aiFailed', 'aiGenerate', 'aiGenerating', 'aiIdeaCompany', 'aiIdeaCompanyText', 'aiIdeaContact', 'aiIdeaContactText', 'aiIdeaLibrary',
            'aiIdeaPortfolio', 'aiIdeaPortfolioText', 'aiIdeaProduct', 'aiIdeaProductText', 'aiIdeas', 'aiLanguage', 'aiOutline',
            'aiOutlineHelp', 'aiOutlining', 'aiPrivacy', 'aiPrompt', 'aiPromptHint', 'aiRetry', 'aiSectionBrief', 'aiSectionButton', 'aiSectionDone',
            'aiSectionGenerate', 'aiSectionName', 'aiSectionNew', 'aiSectionPrompt', 'aiSectionPromptHint', 'aiSectionTitle',
            'aiStop', 'aiStopped', 'aiTitle', 'close', 'closeConfirm', 'closeDiscard',
            'collapseAll', 'conflict', 'discard', 'discardConfirm', 'dismiss', 'drag', 'duplicate', 'editColumns',
            'elements', 'elementsNone', 'elementsSearch', 'elementsSublayouts', 'emptyColumn', 'error', 'expandAll',
            'foreign', 'foreignPage', 'hidden', 'inlineHint', 'interact', 'interactHint', 'loading', 'lockLost', 'moveDown',
            'moveUp', 'newSection', 'noSettings', 'paddingBottom', 'paddingTop', 'preview', 'previewAlone', 'previewError', 'previewFirst',
            'previewNoArticle', 'previewPage', 'redo', 'reload', 'remove', 'resizeSide', 'resumed', 'resumedBy', 'save', 'saveAnyway', 'saved',
            'saving', 'selectHint', 'structure', 'sublayoutEdit', 'sublayoutHelp', 'sublayoutTitle', 'tabsBack', 'tabsOn',
            'toggle', 'toggleSection', 'undo', 'unsaved', 'updating',
        ] as $key) {
            $text[$key] = Text::_('COM_ASTROID_BUILDER_' . strtoupper(preg_replace('/([a-z])([A-Z])/', '$1_$2', $key)));
        }

        return $text;
    }
}
