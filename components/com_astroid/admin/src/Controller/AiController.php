<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Joomla\Component\Astroid\Administrator\Controller;

use Astroid\Ai\AiException;
use Astroid\Ai\Catalog;
use Astroid\Ai\Content;
use Astroid\Ai\Extension;
use Astroid\Ai\Generator;
use Astroid\Ai\Limit;
use Astroid\Ai\Prompt;
use Astroid\Ai\Provider;
use Astroid\Ai\Schema;
use Astroid\Ai\Settings;
use Astroid\Ai\Validator;
use Astroid\Builder\Target;
use Astroid\Helper;
use Astroid\Helper\Client;
use Astroid\Layout\Draft;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Response\JsonResponse;
use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseInterface;
use Joomla\Filter\InputFilter;

\defined('_JEXEC') or die;

/**
 * The JSON endpoints of the AI of the front-end builder (Beta). Each one is a POST request with
 * the form token and the layout that is being edited, named as for task=builder.*:
 *
 *   task=ai.outline   prompt, language: the sections of the page the prompt describes
 *   task=ai.section   prompt, language, and either outline (JSON: [{name, brief}]) with index
 *                     (which of its sections to build) or nothing more (one section from the
 *                     prompt): the section as layout data
 *   task=ai.run       action, element (JSON: an element of the layout), choice (one of the options
 *                     of the action), language, note:
 *                     an action a plugin adds for the texts of one widget (Astroid\Ai\Extension),
 *                     answered with patch: the texts to change in that element
 *
 * The user needs the permission to use the AI and to edit layouts, and has to have the layout
 * checked out in the builder. Nothing is saved here: the builder puts a section into its draft,
 * through task=builder.draft, where it can be undone. The API key never leaves the server.
 */
class AiController extends BaseController
{
    /** The HTML an editor field of a widget gets from the AI: text, lists and links. */
    protected const TAGS = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 'small', 'ul', 'ol', 'li', 'a', 'blockquote', 'h3', 'h4', 'h5', 'h6', 'span'];

    public function outline(): void
    {
        $this->ask(function (Generator $generator) {
            return $generator->outline($this->prompt(), $this->language());
        });
    }

    public function section(): void
    {
        $this->ask(function (Generator $generator) {
            $outline = \json_decode((string) $this->input->post->get('outline', '', 'RAW'), true);

            return $generator->section($this->prompt(), $this->language(), is_array($outline) ? $outline : [], $this->input->post->getInt('index', 0));
        });
    }

    public function run(): void
    {
        $this->ask(function (Generator $generator, Provider $provider, Catalog $catalog) {
            $action  = (string) $this->input->post->get('action', '', 'RAW');
            $known   = array_column(Extension::actions(), null, 'name');
            $raw     = (string) $this->input->post->get('element', '', 'RAW');
            $element = strlen($raw) <= 400000 ? \json_decode($raw, true) : null;
            if (!isset($known[$action]) || !is_array($element)) {
                throw new AiException('ASTROID_AI_ERROR_NO_ACTION', 400);
            }
            $texts = Content::texts($catalog, $element);
            if ($texts === null) {
                throw new AiException('ASTROID_AI_ERROR_NO_TEXT', 400);
            }
            $option = (string) $this->input->post->get('choice', '', 'RAW');
            $answer = Extension::run($action, [
                'texts'     => $texts,
                'option'    => in_array($option, array_column($known[$action]['options'], 'value'), true) ? $option : '',
                'language'  => $this->language(),
                'note'      => mb_substr(trim(strip_tags((string) $this->input->post->get('note', '', 'RAW'))), 0, 500),
                'reference' => Prompt::reference($catalog),
                'schema'    => Schema::element([$texts['type']]),
            ], $provider);
            if ($answer === null) {
                throw new AiException('ASTROID_AI_ERROR_NO_ACTION', 400);
            }
            $validator = new Validator($catalog, self::htmlFilter());

            return [
                'patch' => Content::patch($texts, $validator->content($answer['data'], $texts['type'])),
                'model' => (string) ($answer['model'] ?? ''),
                'usage' => is_array($answer['usage'] ?? null) ? $answer['usage'] : [],
            ];
        });
    }

    protected function prompt(): string
    {
        return (string) $this->input->post->get('prompt', '', 'RAW');
    }

    /**
     * The language the page is written in: the name of a language of the site, for its tag.
     */
    protected function language(): string
    {
        $tag   = (string) $this->input->post->get('language', '', 'RAW');
        $known = LanguageHelper::getKnownLanguages(JPATH_SITE);
        if (!isset($known[$tag])) {
            $tag = (string) ComponentHelper::getParams('com_languages')->get('site', 'en-GB');
        }

        return isset($known[$tag]['name']) ? $known[$tag]['name'] . ' (' . $tag . ')' : 'English (en-GB)';
    }

    /**
     * Check the request, ask the AI and answer in JSON.
     */
    protected function ask(callable $action): void
    {
        $status = 200;
        try {
            if ($this->input->getMethod() !== 'POST' || !Session::checkToken('post')) {
                throw new \Exception(Text::_('JINVALID_TOKEN_NOTICE'), 403);
            }
            $user  = $this->app->getIdentity();
            $admin = $user->authorise('core.admin', 'com_astroid');
            if ((!$user->authorise('astroid.layout.edit', 'com_astroid') || !$user->authorise(Settings::PERMISSION, 'com_astroid')) && !$admin) {
                throw new \Exception(Text::_('JERROR_ALERTNOAUTHOR'), 403);
            }
            if (!$this->getModel('Dashboard')->isLibraryLoaded()) {
                throw new \Exception(Text::_('COM_ASTROID_CHECK_FRAMEWORK_MISSING'), 503);
            }
            Helper::loadLanguage('astroid');
            $target = $this->target();
            if ($target->type === 'article_layouts') {
                throw new AiException('ASTROID_AI_ERROR_ARTICLE_LAYOUT', 400);
            }
            // Only for a layout the user is editing right now: the answer goes into its draft.
            $row = (new Draft())->find($target->name, $target->template, $target->type);
            if (!$row || (int) $row->checked_out !== (int) $user->id) {
                throw new \Exception(Text::_('ASTROID_LAYOUT_NOT_CHECKED_OUT'), 423);
            }
            // One request for a section takes longer than most servers give a script.
            if (function_exists('set_time_limit')) {
                @set_time_limit(180);
            }
            $settings = Settings::load();
            $provider = $settings->provider();
            // Every request costs the owner of the key: a user has a number of them an hour.
            (new Limit(Factory::getContainer()->get(DatabaseInterface::class), $settings->limit))->take((int) $user->id, (string) $this->input->getCmd('task', ''));
            $started   = microtime(true);
            $catalog   = Catalog::forTemplate($target->template);
            $generator = new Generator($provider, $catalog, self::htmlFilter(), Extension::context($target->template));
            $data      = $action($generator, $provider, $catalog);
            $data['seconds'] = round(microtime(true) - $started, 1);
            $response  = new JsonResponse($data);
        } catch (AiException $e) {
            $status   = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            $response = new JsonResponse(['code' => $status], Text::_($e->getMessage()) . ($e->detail !== '' ? ' (' . $e->detail . ')' : ''), true);
        } catch (\Throwable $e) {
            // An unexpected error can hold a path or a query: the browser gets a general message, the log the rest.
            if (get_class($e) !== \Exception::class) {
                $e = Client::publicException($e, true);
            }
            $status   = $e->getCode() >= 400 && $e->getCode() < 600 ? (int) $e->getCode() : 500;
            $response = new JsonResponse(['code' => $status], $e->getMessage(), true);
        }

        $this->app->setHeader('Status', (string) $status, true);
        $this->app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
        $this->app->setHeader('Cache-Control', 'no-store', true);
        $this->app->sendHeaders();
        echo $response;
        $this->app->close();
    }

    /**
     * The layout the request names, as task=builder.* reads it.
     */
    protected function target(): Target
    {
        $type = (string) $this->input->post->get('type', '', 'RAW');
        $name = (string) $this->input->post->get('name', '', 'RAW');
        if ($type === '' && $name === '') {
            return Target::ofStyle($this->input->post->getInt('style', 0));
        }

        return new Target($type, (string) $this->input->post->get('template', '', 'RAW'), $name);
    }

    /**
     * What cleans the HTML of the AI: a short list of tags without scripts and styles, whoever
     * asks, and then the text filter the groups of the user have in Joomla.
     */
    protected static function htmlFilter(): callable
    {
        $filter = new InputFilter(self::TAGS, ['href', 'title', 'target', 'rel'], InputFilter::ONLY_ALLOW_DEFINED_TAGS, InputFilter::ONLY_ALLOW_DEFINED_ATTRIBUTES);

        return static function (string $html) use ($filter): string {
            return (string) ComponentHelper::filterText((string) $filter->clean($html, 'html'));
        };
    }
}
