<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Joomla\Component\Astroid\Administrator\Controller;

use Astroid\Builder\Editor;
use Astroid\Builder\Mode;
use Astroid\Builder\Preview;
use Astroid\Builder\Target;
use Astroid\Helper\Client;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Response\JsonResponse;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;

\defined('_JEXEC') or die;

/**
 * The JSON endpoints of the front-end builder. Each one is a POST request with the form token:
 *
 *   task=builder.open    check a layout out, returns the draft and the address of the preview
 *   task=builder.draft   store the working copy (layout = JSON)
 *   task=builder.save    write the working copy to the layout and check it in (force = 1 to
 *                        save over changes made elsewhere)
 *   task=builder.close   check the layout in without saving (keep = 1 to keep the working copy)
 *
 * session = an id that the opened builder made up for itself (8 to 64 letters and digits). open
 * notes which page holds the lock, and so does draft when it has to take the layout again. close
 * with a session checks the layout in only when that page still holds the lock: the builder sends
 * it when the page is left, because that request can arrive after a reload has opened the layout
 * again. close without one always checks the layout in.
 *
 * The layout is named either by style (the id of a site template style: the layout of that
 * style) or by type, template and name. With the second form a style may be sent too: it then
 * only chooses the page design of the preview.
 */
class BuilderController extends BaseController
{
    public function open(): void
    {
        $this->run(function (Editor $editor) {
            $data  = $editor->open();
            // An article layout starts on an article that uses it; everything else on the home page.
            $query = Preview::query($this->target()) + [Mode::PARAMETER => $data['token']];
            $style = $this->input->post->getInt('style', 0);
            if ($style > 0) {
                $query['templateStyle'] = $style;
            }
            // The separator is given because arg_separator.output of a server can be "&amp;".
            $data['preview'] = Uri::root() . 'index.php?' . http_build_query($query, '', '&');

            return $data;
        });
    }

    public function draft(): void
    {
        $this->run(function (Editor $editor) {
            $layout = \json_decode((string) $this->input->post->get('layout', '', 'RAW'), true);
            if (!is_array($layout)) {
                throw new \Exception('Invalid JSON string', 400);
            }
            $editor->update($layout);

            return null;
        });
    }

    public function save(): void
    {
        $this->run(function (Editor $editor) {
            return ['warning' => $editor->save($this->input->post->getInt('force', 0) === 1)];
        });
    }

    public function close(): void
    {
        $this->run(function (Editor $editor) {
            $editor->close($this->input->post->getInt('keep', 0) === 1);

            return null;
        });
    }

    /**
     * Check the request, run the action on the layout it names and answer in JSON.
     */
    protected function run(callable $action): void
    {
        $status = 200;
        try {
            if ($this->input->getMethod() !== 'POST' || !Session::checkToken('post')) {
                throw new \Exception(Text::_('JINVALID_TOKEN_NOTICE'), 403);
            }
            $user = $this->app->getIdentity();
            if (!$user->authorise('astroid.layout.edit', 'com_astroid') && !$user->authorise('core.admin', 'com_astroid')) {
                throw new \Exception(Text::_('JERROR_ALERTNOAUTHOR'), 403);
            }
            if (!$this->getModel('Dashboard')->isLibraryLoaded()) {
                throw new \Exception(Text::_('COM_ASTROID_CHECK_FRAMEWORK_MISSING'), 503);
            }
            $response = new JsonResponse($action(new Editor($this->target(), (int) $user->id, null, $this->session())));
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
     * The id of the opened builder that sends the request, or ''.
     */
    protected function session(): string
    {
        $session = (string) $this->input->post->get('session', '', 'ALNUM');

        return strlen($session) >= 8 && strlen($session) <= 64 ? $session : '';
    }

    protected function target(): Target
    {
        $type = (string) $this->input->post->get('type', '', 'RAW');
        $name = (string) $this->input->post->get('name', '', 'RAW');
        if ($type === '' && $name === '') {
            return Target::ofStyle($this->input->post->getInt('style', 0));
        }

        // With a named layout the style only says which page design the preview shows.
        return new Target($type, (string) $this->input->post->get('template', '', 'RAW'), $name);
    }
}
