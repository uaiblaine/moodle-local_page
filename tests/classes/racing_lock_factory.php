<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * A lock factory standing in for another save that holds, or has just released, the lock.
 *
 * @package    local_page
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_page\tests;

/**
 * A lock factory standing in for another save that holds, or has just released, the lock.
 *
 * Core's database lock factories are re-entrant within one process, so a test cannot make the save
 * path wait, or lose a race, by taking the lock itself. Set as $CFG->lock_factory, this one runs the
 * "other save" handed to {@see reset()} at the moment the code under test asks for the save path's
 * menuname lock, then either refuses that lock (the other save still holds it: a timeout) or grants
 * it (the other save has committed and released it). Every other lock is granted at once. Locks it
 * grants guard nothing; a test runs in one process.
 *
 * @package    local_page
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class racing_lock_factory implements \core\lock\lock_factory {
    /** @var \Closure|null What the other save writes before this process gets its answer. */
    private static ?\Closure $winner = null;

    /** @var \Closure|null What another process does the moment the lock is given back. */
    private static ?\Closure $follower = null;

    /** @var bool Whether the lock is granted once the other save has run. */
    private static bool $grant = true;

    /**
     * Nothing to set up.
     *
     * @param string $type The lock type
     */
    public function __construct($type) {
    }

    /**
     * Start over: run this when a lock is asked for, then grant it or not.
     *
     * @param \Closure|null $winner The other save's write, or null for none
     * @param bool $grant Whether the lock is granted afterwards
     * @param \Closure|null $follower What a process waiting for the lock does once it is released, or null
     * @return void
     */
    public static function reset(?\Closure $winner = null, bool $grant = true, ?\Closure $follower = null): void {
        self::$winner = $winner;
        self::$grant = $grant;
        self::$follower = $follower;
    }

    /**
     * Waiting is supported.
     *
     * @return bool
     */
    public function supports_timeout() {
        return true;
    }

    /**
     * Locks would be released with the process.
     *
     * @return bool
     */
    public function supports_auto_release() {
        return true;
    }

    /**
     * Always available, so lock_config hands it out.
     *
     * @return bool
     */
    public function is_available() {
        return true;
    }

    /**
     * For the menuname lock, run the other save once, then grant the lock or refuse it.
     *
     * @param string $resource The resource
     * @param int $timeout The wait
     * @param int $maxlifetime The lifetime
     * @return \core\lock\lock|false
     */
    public function get_lock($resource, $timeout, $maxlifetime = 86400) {
        if ($resource !== 'menuname') {
            return new \core\lock\lock($resource, $this);
        }

        $winner = self::$winner;
        self::$winner = null;
        if ($winner !== null) {
            $winner();
        }

        return self::$grant ? new \core\lock\lock($resource, $this) : false;
    }

    /**
     * Nothing is held, so there is nothing to give back; the process waiting for the menuname lock runs once.
     *
     * @param \core\lock\lock $lock The lock
     * @return bool
     */
    public function release_lock(\core\lock\lock $lock) {
        $follower = self::$follower;
        self::$follower = null;
        if ($follower !== null) {
            $follower();
        }

        return true;
    }
}
