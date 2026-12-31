<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Astroid\Layout;

use Astroid\Helper;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

defined('_JEXEC') or die;

/**
 * The working copy of a layout that is being edited, and the lock that goes with it.
 *
 * #__astroid_drafts holds at most one row per layout, identified by (type, template, name) like
 * the layout itself. Opening a layout for editing checks it out: the row gets the id of the editor
 * in checked_out, the same way Joomla locks an article. While it is checked out nobody else can
 * edit, save or delete that layout. Saving or closing checks it in again. The lock lives here and
 * not in #__astroid_layouts because a layout that only exists as a file has no row there.
 *
 * The two lock columns have Joomla's standard names, so Global Check-in releases stale locks too.
 *
 * The same user can have a layout open in more than one front-end builder, one after the other:
 * a page that is reloaded sends its check-in while it is left, and that request can arrive after
 * the new page has checked the layout out. checked_out_session therefore says which opened
 * builder holds the lock, and a builder that is left gives back only a lock that is still its own.
 * It is empty while Template Options holds the lock, which gives back only such a lock.
 */
class Draft
{
    protected DatabaseInterface $db;

    public function __construct(?DatabaseInterface $db = null)
    {
        $this->db = $db ?: Factory::getContainer()->get(DatabaseInterface::class);
    }

    /**
     * Drafts and locks need the tables of com_astroid.
     */
    public static function available(): bool
    {
        return ComponentHelper::isEnabled('com_astroid');
    }

    /**
     * The draft row of a layout, or null: id, data (JSON), base_hash, checked_out,
     * checked_out_time, checked_out_session (the opened builder that holds the lock, or ''),
     * modified and modified_by (the user who changed the draft last).
     */
    public function find(string $name, string $template, string $type): ?object
    {
        $db    = $this->db;
        $query = $db->getQuery(true)
            ->select($db->quoteName(['id', 'type', 'template', 'name', 'data', 'base_hash', 'checked_out', 'checked_out_time', 'checked_out_session', 'modified', 'modified_by']))
            ->from($db->quoteName('#__astroid_drafts'))
            ->where($db->quoteName('type') . ' = :type')
            ->where($db->quoteName('template') . ' = :template')
            ->where($db->quoteName('name') . ' = :name')
            ->bind(':type', $type)
            ->bind(':template', $template)
            ->bind(':name', $name);

        return $db->setQuery($query)->loadObject() ?: null;
    }

    /**
     * The id of the user who has the layout checked out, or 0.
     */
    public function lockedBy(string $name, string $template, string $type): int
    {
        $row = $this->find($name, $template, $type);

        return $row ? (int) $row->checked_out : 0;
    }

    /**
     * Whether the user has the layout checked out and its working copy is still the saved layout:
     * nothing was changed in the front-end builder. Such a lock is all a page that was closed
     * without checking the layout in leaves behind.
     */
    public function heldUnchanged(string $name, string $template, string $type, int $userId): bool
    {
        $row = $this->find($name, $template, $type);

        return $row !== null && $userId > 0 && (int) $row->checked_out === $userId && self::untouched($row);
    }

    /**
     * Whether somebody other than the given user has the layout checked out.
     */
    public function isLockedForUser(string $name, string $template, string $type, int $userId): bool
    {
        $owner = $this->lockedBy($name, $template, $type);

        return $owner > 0 && $owner !== $userId;
    }

    /**
     * Stop with an error when somebody else is editing the layout. Does nothing when drafts are
     * not available, so the callers need no check of their own.
     *
     * @throws  \Exception  code 423 (Locked)
     */
    public static function assertEditable(string $name, string $template, string $type, ?int $userId = null): void
    {
        if ($name === '' || !self::available()) {
            return;
        }
        $drafts = new self();
        $userId = $userId ?? self::currentUserId();
        try {
            $owner = $drafts->lockedBy($name, $template, $type);
        } catch (\RuntimeException $e) {
            // The table is missing (a half finished update): nothing can be locked.
            return;
        }
        if ($owner > 0 && $owner !== $userId) {
            Helper::loadLanguage('astroid');
            throw new \Exception(Text::sprintf('ASTROID_LAYOUT_CHECKED_OUT', self::userName($owner)), 423);
        }
    }

    /**
     * Check a layout out for the user and return its draft row. An existing draft is kept, so an
     * editor who was interrupted continues where they stopped; otherwise the draft starts from the
     * given layout data.
     *
     * @param   array   $data      The layout data (devices and sections) to start from
     * @param   string  $baseHash  Hash of the saved layout the draft starts from
     * @param   string  $session   The id of the opened front-end builder that takes the lock, or ''
     *
     * @throws  \Exception  code 423 when somebody else has it checked out
     */
    public function checkout(string $name, string $template, string $type, int $userId, array $data, string $baseHash = '', string $session = ''): object
    {
        if ($userId <= 0) {
            throw new \Exception('A user is required to check out a layout', 403);
        }
        $db  = $this->db;
        $now = Factory::getDate()->toSql();
        $row = $this->find($name, $template, $type);

        if ($row && (int) $row->checked_out > 0 && (int) $row->checked_out !== $userId) {
            Helper::loadLanguage('astroid');
            throw new \Exception(Text::sprintf('ASTROID_LAYOUT_CHECKED_OUT', self::userName((int) $row->checked_out)), 423);
        }

        if ($row) {
            $id    = (int) $row->id;
            $query = $db->getQuery(true)
                ->update($db->quoteName('#__astroid_drafts'))
                ->set($db->quoteName('checked_out') . ' = :user')
                ->set($db->quoteName('checked_out_time') . ' = :time')
                ->set($db->quoteName('checked_out_session') . ' = :session')
                ->where($db->quoteName('id') . ' = :id')
                ->bind(':user', $userId, ParameterType::INTEGER)
                ->bind(':time', $now)
                ->bind(':session', $session)
                ->bind(':id', $id, ParameterType::INTEGER);
            $db->setQuery($query)->execute();
        } else {
            $json  = \json_encode($data);
            $query = $db->getQuery(true)
                ->insert($db->quoteName('#__astroid_drafts'))
                ->columns($db->quoteName(['type', 'template', 'name', 'data', 'base_hash', 'checked_out', 'checked_out_time', 'checked_out_session', 'modified', 'modified_by']))
                ->values(':type, :template, :name, :data, :hash, :user, :time, :session, :modified, :author')
                ->bind(':type', $type)
                ->bind(':template', $template)
                ->bind(':name', $name)
                ->bind(':data', $json)
                ->bind(':hash', $baseHash)
                ->bind(':user', $userId, ParameterType::INTEGER)
                ->bind(':time', $now)
                ->bind(':session', $session)
                ->bind(':modified', $now)
                ->bind(':author', $userId, ParameterType::INTEGER);
            try {
                $db->setQuery($query)->execute();
            } catch (\RuntimeException $e) {
                // Somebody checked the same layout out between the read and the insert.
                $row = $this->find($name, $template, $type);
                if (!$row || (int) $row->checked_out !== $userId) {
                    Helper::loadLanguage('astroid');
                    throw new \Exception(Text::sprintf('ASTROID_LAYOUT_CHECKED_OUT', self::userName($row ? (int) $row->checked_out : 0)), 423);
                }
            }
        }

        return $this->find($name, $template, $type);
    }

    /**
     * Store the working copy. Only the user who has the layout checked out can do that.
     *
     * @param   string  $session  The id of the opened front-end builder that stores it. It takes a
     *                            lock that Template Options took over from it while the working
     *                            copy was unchanged, not the lock of another builder.
     *
     * @throws  \Exception  code 423 when the user does not hold the lock
     */
    public function save(string $name, string $template, string $type, int $userId, array $data, string $session = ''): void
    {
        $row = $this->find($name, $template, $type);
        if (!$row || (int) $row->checked_out !== $userId || $userId <= 0) {
            Helper::loadLanguage('astroid');
            throw new \Exception(Text::_('ASTROID_LAYOUT_NOT_CHECKED_OUT'), 423);
        }
        $db    = $this->db;
        $id    = (int) $row->id;
        $json  = \json_encode($data);
        $now   = Factory::getDate()->toSql();
        $query = $db->getQuery(true)
            ->update($db->quoteName('#__astroid_drafts'))
            ->set($db->quoteName('data') . ' = :data')
            ->set($db->quoteName('modified') . ' = :modified')
            ->set($db->quoteName('modified_by') . ' = :author')
            ->where($db->quoteName('id') . ' = :id')
            ->bind(':data', $json)
            ->bind(':modified', $now)
            ->bind(':author', $userId, ParameterType::INTEGER)
            ->bind(':id', $id, ParameterType::INTEGER);
        if ($session !== '' && (string) $row->checked_out_session === '') {
            $query->set($db->quoteName('checked_out_session') . ' = :session')
                ->bind(':session', $session);
        }
        $db->setQuery($query)->execute();
    }

    /**
     * Check a layout in. The draft is removed unless $keepDraft is set, in which case only the
     * lock is released and the next editor continues from the draft.
     *
     * @param   string  $session  The id of an opened front-end builder: the layout is checked in
     *                            only when that builder still holds the lock. '' checks the layout
     *                            in whichever page of the user holds it.
     *
     * @return  bool  false when the user, or with $session that builder, does not hold the lock
     */
    public function checkin(string $name, string $template, string $type, int $userId, bool $keepDraft = false, string $session = ''): bool
    {
        $row = $this->find($name, $template, $type);
        if (!$row) {
            return true;
        }
        if ((int) $row->checked_out > 0 && (int) $row->checked_out !== $userId) {
            return false;
        }
        // The builder that asks is one of several the user opened. A lock of another one is not
        // its to give back; one that was taken without an id (Template Options) is, as before.
        $guard = $session !== '' && (int) $row->checked_out === $userId && (string) $row->checked_out_session !== '';
        if ($guard && (string) $row->checked_out_session !== $session) {
            return false;
        }
        // Another builder can take the lock between the read above and this statement.
        $count = $this->release([(int) $row->id], $keepDraft, $guard ? $session : null);

        return !$guard || $count > 0;
    }

    /**
     * Check a layout in for an editor that keeps no working copy of its own, such as the Layout
     * Builder in Template Options. A working copy that was changed in the front-end builder is
     * kept, only its lock is released; an unchanged one is removed. A front-end builder that was
     * opened meanwhile took the lock over, and keeps it.
     *
     * @return  bool  false when the user, or that page, does not hold the lock
     */
    public function leave(string $name, string $template, string $type, int $userId): bool
    {
        $row = $this->find($name, $template, $type);
        if (!$row) {
            return true;
        }
        if ((int) $row->checked_out !== $userId) {
            return false;
        }
        if ((string) $row->checked_out_session !== '') {
            return false;
        }

        // A builder can take the lock between the read above and this statement.
        return $this->release([(int) $row->id], !self::untouched($row), '') > 0;
    }

    /**
     * After the layout was saved outside the front-end builder: bring the working copy of the
     * user up to date, unless it holds changes of its own. Does nothing when drafts are not
     * available or the user has not checked the layout out.
     *
     * @param   array  $data  The layout data (devices and sections) that was saved
     */
    public static function rebase(string $name, string $template, string $type, array $data, ?int $userId = null): void
    {
        if ($name === '' || !self::available()) {
            return;
        }
        $userId = $userId ?? self::currentUserId();
        try {
            $drafts = new self();
            $row    = $drafts->find($name, $template, $type);
            if (!$row || $userId <= 0 || (int) $row->checked_out !== $userId || !self::untouched($row)) {
                return;
            }
            $db    = $drafts->db;
            $id    = (int) $row->id;
            $json  = (string) \json_encode($data);
            $hash  = md5($json);
            $now   = Factory::getDate()->toSql();
            $query = $db->getQuery(true)
                ->update($db->quoteName('#__astroid_drafts'))
                ->set($db->quoteName('data') . ' = :data')
                ->set($db->quoteName('base_hash') . ' = :hash')
                ->set($db->quoteName('modified') . ' = :modified')
                ->where($db->quoteName('id') . ' = :id')
                ->bind(':data', $json)
                ->bind(':hash', $hash)
                ->bind(':modified', $now)
                ->bind(':id', $id, ParameterType::INTEGER);
            $db->setQuery($query)->execute();
        } catch (\RuntimeException $e) {
            // The table is missing: there is no working copy.
        }
    }

    /**
     * Whether a working copy is still the saved layout it was started from.
     */
    protected static function untouched(object $row): bool
    {
        return (string) $row->base_hash !== '' && md5((string) $row->data) === (string) $row->base_hash;
    }

    /**
     * Release locks by draft id, whoever holds them. For administrators.
     *
     * @param   int[]        $ids        Draft ids; empty for every checked out draft
     * @param   bool         $keepDraft  Keep the working copies and only remove the locks
     * @param   string|null  $session    Only locks that this opened front-end builder holds
     *
     * @return  int  number of drafts affected
     */
    public function release(array $ids = [], bool $keepDraft = true, ?string $session = null): int
    {
        $db  = $this->db;
        $ids = array_values(array_filter(array_map('intval', $ids)));

        if ($keepDraft) {
            $query = $db->getQuery(true)
                ->update($db->quoteName('#__astroid_drafts'))
                ->set($db->quoteName('checked_out') . ' = NULL')
                ->set($db->quoteName('checked_out_time') . ' = NULL')
                ->set($db->quoteName('checked_out_session') . " = ''")
                ->where($db->quoteName('checked_out') . ' > 0');
        } else {
            $query = $db->getQuery(true)->delete($db->quoteName('#__astroid_drafts'));
            if (!$ids) {
                $query->where($db->quoteName('checked_out') . ' > 0');
            }
        }
        if ($ids) {
            $query->whereIn($db->quoteName('id'), $ids);
        }
        if ($session !== null) {
            $query->where($db->quoteName('checked_out_session') . ' = :session')
                ->bind(':session', $session);
        }
        $db->setQuery($query)->execute();

        return (int) $db->getAffectedRows();
    }

    /**
     * Remove the drafts of layouts that were deleted. Does nothing when drafts are not available.
     *
     * @param   string[]  $names  Layout names
     */
    public static function forget(array $names, string $template, string $type): void
    {
        if (!$names || !self::available()) {
            return;
        }
        try {
            $db    = Factory::getContainer()->get(DatabaseInterface::class);
            $query = $db->getQuery(true)
                ->delete($db->quoteName('#__astroid_drafts'))
                ->where($db->quoteName('type') . ' = :type')
                ->where($db->quoteName('template') . ' = :template')
                ->whereIn($db->quoteName('name'), array_values($names), ParameterType::STRING)
                ->bind(':type', $type)
                ->bind(':template', $template);
            $db->setQuery($query)->execute();
        } catch (\RuntimeException $e) {
            // The table is missing: there is nothing to remove.
        }
    }

    /**
     * Every checked out layout: id, type, template, name, checked_out, checked_out_time and the
     * name of the editor.
     */
    public function locks(): array
    {
        $db    = $this->db;
        $query = $db->getQuery(true)
            ->select($db->quoteName(['d.id', 'd.type', 'd.template', 'd.name', 'd.checked_out', 'd.checked_out_time']))
            ->select($db->quoteName('u.name', 'editor'))
            ->from($db->quoteName('#__astroid_drafts', 'd'))
            ->join('LEFT', $db->quoteName('#__users', 'u'), $db->quoteName('u.id') . ' = ' . $db->quoteName('d.checked_out'))
            ->where($db->quoteName('d.checked_out') . ' > 0')
            ->order($db->quoteName('d.checked_out_time') . ' ASC');

        return $db->setQuery($query)->loadObjectList() ?: [];
    }

    protected static function currentUserId(): int
    {
        try {
            $user = Factory::getApplication()->getIdentity();

            return $user ? (int) $user->id : 0;
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * The name of a user, escaped: the messages it goes into may be shown as HTML.
     */
    protected static function userName(int $userId): string
    {
        if ($userId <= 0) {
            return '';
        }
        try {
            $db    = Factory::getContainer()->get(DatabaseInterface::class);
            $query = $db->getQuery(true)
                ->select($db->quoteName('name'))
                ->from($db->quoteName('#__users'))
                ->where($db->quoteName('id') . ' = :id')
                ->bind(':id', $userId, ParameterType::INTEGER);

            return htmlspecialchars((string) ($db->setQuery($query)->loadResult() ?: '#' . $userId), ENT_QUOTES, 'UTF-8');
        } catch (\Throwable $e) {
            return '#' . $userId;
        }
    }
}
