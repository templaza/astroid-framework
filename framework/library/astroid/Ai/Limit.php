<?php

/**
 * @package   Astroid Framework
 * @author    Astroid Framework Team https://astroidframe.work
 * @copyright Copyright (C) 2026 AstroidFrame.work.
 * @license https://www.gnu.org/licenses/gpl-2.0.html GNU/GPLv2 or Later
 */

namespace Astroid\Ai;

use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;

defined('_JEXEC') or die;

/**
 * How many requests a user may send to the AI provider in an hour. Every request costs the site
 * owner money, so each one is written to #__astroid_ai_usage before it is sent, and a user who
 * has reached the number of the options is told to wait.
 *
 * A site whose table is missing (an update that did not run) is not stopped from using the AI:
 * then nothing is counted.
 */
class Limit
{
    protected DatabaseInterface $db;

    protected int $perHour;

    /**
     * @param int $perHour  The requests a user may send in an hour, 0 for any number
     */
    public function __construct(DatabaseInterface $db, int $perHour)
    {
        $this->db      = $db;
        $this->perHour = max(0, $perHour);
    }

    /**
     * Count this request of the user, or stop when the hour is full.
     *
     * @throws AiException
     */
    public function take(int $userId, string $task): void
    {
        if ($this->perHour < 1 || $userId < 1) {
            return;
        }
        $now  = time();
        $from = gmdate('Y-m-d H:i:s', $now - 3600);
        try {
            $query = $this->db->getQuery(true)
                ->select('COUNT(*)')
                ->from($this->db->quoteName('#__astroid_ai_usage'))
                ->where($this->db->quoteName('user_id') . ' = :user')
                ->where($this->db->quoteName('created') . ' > :from')
                ->bind(':user', $userId, ParameterType::INTEGER)
                ->bind(':from', $from);
            $used = (int) $this->db->setQuery($query)->loadResult();
        } catch (\Throwable $e) {
            return;
        }
        if ($used >= $this->perHour) {
            throw new AiException('ASTROID_AI_ERROR_LIMIT', 429);
        }
        try {
            $task    = substr($task, 0, 20);
            $created = gmdate('Y-m-d H:i:s', $now);
            $query   = $this->db->getQuery(true)
                ->insert($this->db->quoteName('#__astroid_ai_usage'))
                ->columns($this->db->quoteName(['user_id', 'task', 'created']))
                ->values(':user, :task, :created')
                ->bind(':user', $userId, ParameterType::INTEGER)
                ->bind(':task', $task)
                ->bind(':created', $created);
            $this->db->setQuery($query)->execute();
            // Now and then the rows nobody counts any more go.
            if (random_int(1, 50) === 1) {
                $old   = gmdate('Y-m-d H:i:s', $now - 86400);
                $query = $this->db->getQuery(true)
                    ->delete($this->db->quoteName('#__astroid_ai_usage'))
                    ->where($this->db->quoteName('created') . ' < :old')
                    ->bind(':old', $old);
                $this->db->setQuery($query)->execute();
            }
        } catch (\Throwable $e) {
            // Counting must not stand in the way of the request.
        }
    }
}
