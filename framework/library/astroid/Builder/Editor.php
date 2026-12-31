<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Astroid\Builder;

use Astroid\Helper;
use Astroid\Helper\CustomCss;
use Astroid\Layout\Draft;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\User\UserFactoryInterface;

defined('_JEXEC') or die;

/**
 * A builder session on one layout: open (check out), update the draft, save (publish and check
 * in) and close. The callers check the permission and the request token; this class enforces the
 * lock.
 */
class Editor
{
    protected Target $target;

    protected int $userId;

    protected Draft $drafts;

    /** @var string The id of the opened builder that sends the request, or '' */
    protected string $session;

    /**
     * @param   string  $session  An id that the opened builder made up for itself. With it the
     *                            lock is known to be held by that page, and close() gives back
     *                            only a lock that is still held by it.
     */
    public function __construct(Target $target, int $userId, ?Draft $drafts = null, string $session = '')
    {
        if ($userId <= 0) {
            throw new \Exception('A user is required to edit a layout', 403);
        }
        if (!Draft::available()) {
            throw new \Exception('The Astroid component is required to edit a layout in the builder', 503);
        }
        $this->target = $target;
        $this->userId = $userId;
        $this->drafts = $drafts ?: new Draft();
        $this->session = $session;
    }

    /**
     * Check the layout out and return what the builder needs to start.
     *
     * @return  array  token, layout (the draft), resumed (the draft differs from the saved layout),
     *                 author and modified (who else left the resumed draft, and when: plain text)
     *                 and conflict (the saved layout changed since the draft was started)
     *
     * @throws  \Exception  code 423 when somebody else is editing the layout
     */
    public function open(): array
    {
        $saved = $this->target->read();
        $hash  = Target::hash($saved);
        $row   = $this->drafts->checkout($this->target->name, $this->target->template, $this->target->type, $this->userId, $saved, $hash, $this->session);
        $draft = \json_decode((string) $row->data, true);
        if (!is_array($draft) || !isset($draft['sections'])) {
            // A broken draft is of no use to anybody: start again from the saved layout.
            $this->drafts->save($this->target->name, $this->target->template, $this->target->type, $this->userId, $saved);
            $draft = $saved;
        }

        $resumed = Target::hash($draft) !== $hash;
        $author  = $resumed ? (int) ($row->modified_by ?? 0) : 0;
        $other   = $author > 0 && $author !== $this->userId;

        return [
            'token'    => Token::create($this->userId, $this->target),
            'lifetime' => Token::LIFETIME,
            'target'   => ['type' => $this->target->type, 'template' => $this->target->template, 'name' => $this->target->name],
            'layout'   => $draft,
            'resumed'  => $resumed,
            'author'   => $other ? (string) Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById($author)->name : '',
            'modified' => $other ? (string) HTMLHelper::_('date', $row->modified, Text::_('DATE_FORMAT_LC2')) : '',
            'conflict' => (string) $row->base_hash !== '' && (string) $row->base_hash !== $hash,
        ];
    }

    /**
     * Store the working copy. The site shows it in the preview frame from now on.
     */
    public function update(array $layout): void
    {
        if (!isset($layout['sections']) || !is_array($layout['sections'])) {
            throw new \Exception('Invalid layout data', 400);
        }
        if ($this->drafts->find($this->target->name, $this->target->template, $this->target->type) === null) {
            // The working copy is gone: Template Options, open in another window of the same
            // user, took over the lock of the unchanged copy and checked the layout in. Take it
            // again; somebody else who has it meanwhile stops the save. A lock an administrator
            // released keeps its working copy, and is not taken again here.
            $saved = $this->target->read();
            $this->drafts->checkout($this->target->name, $this->target->template, $this->target->type, $this->userId, $saved, Target::hash($saved), $this->session);
        }
        $this->drafts->save($this->target->name, $this->target->template, $this->target->type, $this->userId, $layout, $this->session);
    }

    /**
     * Write the draft to the layout, and check the layout in.
     *
     * @param   bool  $force  Save even though the layout was changed elsewhere since the draft started
     *
     * @return  string  a message about Custom CSS that the page leaves out, or ''
     *
     * @throws  \Exception  code 423 without the lock, 409 when the saved layout changed meanwhile
     */
    public function save(bool $force = false): string
    {
        $row = $this->drafts->find($this->target->name, $this->target->template, $this->target->type);
        if (!$row || (int) $row->checked_out !== $this->userId) {
            Helper::loadLanguage('astroid');
            throw new \Exception(Text::_('ASTROID_LAYOUT_NOT_CHECKED_OUT'), 423);
        }
        $layout = \json_decode((string) $row->data, true);
        if (!is_array($layout) || empty($layout['sections'])) {
            throw new \Exception('Invalid layout data. Sections is empty', 400);
        }
        if (!$force && (string) $row->base_hash !== '' && Target::hash($this->target->read()) !== (string) $row->base_hash) {
            Helper::loadLanguage('astroid');
            throw new \Exception(Text::_('ASTROID_LAYOUT_CHANGED_ELSEWHERE'), 409);
        }
        $this->target->write($layout);
        $this->drafts->checkin($this->target->name, $this->target->template, $this->target->type, $this->userId);
        Mode::clearCss($this->userId, $this->target);

        return CustomCss::warning($layout);
    }

    /**
     * Check the layout in without saving. A request that names its builder (see the constructor)
     * does nothing when another builder of the user holds the lock meanwhile: a page that is
     * reloaded sends its close while it is left, and that can arrive after the new page opened.
     *
     * @param   bool  $keepDraft  Keep the working copy for the next editor
     */
    public function close(bool $keepDraft = false): void
    {
        if ($this->drafts->checkin($this->target->name, $this->target->template, $this->target->type, $this->userId, $keepDraft, $this->session)) {
            Mode::clearCss($this->userId, $this->target);
        }
    }
}
