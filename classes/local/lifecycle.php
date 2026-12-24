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
 * What becomes of a category's pages when core deletes the category.
 *
 * @package    local_page
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_page\local;

/**
 * What becomes of a category's pages when core deletes the category.
 *
 * Core deletes a category in one of two ways, and both end with the event course_category_deleted,
 * once the category and its context, with every file of every component stored there, are gone:
 *
 * - {@see \core_course_category::delete_full()} deletes the category's children, courses and content
 *   first, and stops with an exception when it cannot delete one of them, leaving the category in
 *   place. So the pages are touched only by the event, when nothing can stop any more
 *   ({@see self::category_deleted()}). Each child category is deleted by its own delete_full(), with
 *   its own event, so this class never walks the category tree.
 * - {@see \core_course_category::delete_move()} first calls
 *   local_page_pre_course_category_delete_move(), before it has changed anything, then re-parents the
 *   children and moves the courses, cohorts, grades and content bank to the new parent. The context is
 *   deleted afterwards, so the pages, which are to survive, must have their files out of it by the time
 *   the callback returns ({@see self::category_moved()}). The children keep their own contexts, so
 *   their pages stay where they are.
 *
 * A page saved or restored in the category while core was working on it is still in the old context
 * when the event comes. It is treated as the others were: deleted, or carried to the new parent, though
 * its files went with the context.
 *
 * Nothing here writes output, redirects or logs, so tests can call both entry points exactly as core
 * does.
 *
 * @package    local_page
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class lifecycle {
    /** @var array The file areas a category page keeps under its own id: both move with the page. */
    private const FILEAREAS = ['pagecontent', 'ogimage'];

    /**
     * What the event of a deleted category does to the pages still stored in its context.
     *
     * The event's context id is the deleted context's: nothing can resolve it any more. Core reports an
     * exception of an observer to developers only, so a move that cannot take the lock leaves its rows
     * to {@see self::delete_stranded()}.
     *
     * @param \core\event\course_category_deleted $event
     * @return void
     */
    public static function category_gone(\core\event\course_category_deleted $event): void {
        $newparentid = (int) ($event->other['contentmovedcategoryid'] ?? 0);
        if ($newparentid > 0) {
            self::carry((int) $event->contextid, $newparentid);
        } else {
            self::category_deleted((int) $event->contextid);
        }
    }

    /**
     * Soft-delete the pages of a category that core has deleted with all its content.
     *
     * Every live page of the category's context is marked deleted with its friendly URL released and
     * its time recorded — the shape {@see bin::delete()} gives a page deleted by hand — and every row
     * of the context loses its public short codes, which core never deletes on its own. Unlike a page
     * deleted by hand, these can never be restored, since the context goes with the category: the
     * bin's task deletes them for good ({@see bin::purge_expired()}).
     *
     * The files are not touched: core purged the whole context. Nor are the pages of the category's
     * children, which live in contexts of their own and are handed to this method by the event of each.
     *
     * @param int $contextid The context id of the deleted category
     * @return void
     */
    public static function category_deleted(int $contextid): void {
        global $DB;

        if ($contextid <= 0) {
            // 0 is the site's own pages.
            return;
        }

        $rows = $DB->get_records('local_page', ['contextid' => $contextid], 'id ASC', 'id, menuname, deleted');
        self::soft_delete($rows);
    }

    /**
     * Soft-delete the live pages of categories that no longer exist, for the recycle bin's task.
     *
     * The net under {@see self::category_gone()}: a save that began before the deletion can still store
     * its row after the event. Both the context and the category must be gone. A live row whose category
     * still exists is left alone, whatever happened to its context.
     *
     * @return void
     */
    public static function delete_stranded(): void {
        global $DB;

        self::soft_delete($DB->get_records_sql(
            'SELECT p.id, p.menuname, p.deleted
               FROM {local_page} p
          LEFT JOIN {context} c ON c.id = p.contextid
          LEFT JOIN {course_categories} cc ON cc.id = p.categoryid
              WHERE p.deleted = 0 AND p.contextid <> 0 AND c.id IS NULL
                    AND p.categoryid IS NOT NULL AND cc.id IS NULL'
        ));
    }

    /**
     * Mark pages deleted, release their friendly URLs and forget their short codes.
     *
     * @param array $rows Rows with id, menuname and deleted
     * @return void
     */
    private static function soft_delete(array $rows): void {
        global $DB;

        foreach ($rows as $row) {
            $pageid = (int) $row->id;
            if ((int) $row->deleted === 0) {
                $DB->update_record('local_page', (object) [
                    'id' => $pageid,
                    'deleted' => 1,
                    'menuname' => slug::deleted_name((string) $row->menuname, $pageid),
                    'timedeleted' => time(),
                ]);
            }
            links::forget($pageid);
        }
    }

    /**
     * Carry the pages of a category whose content core is moving to a new parent before deleting it.
     *
     * The order is the property, and it runs as one block for each page:
     *
     * 1. the page's files, both areas, into the new parent's context: core deletes the old context
     *    and every file in it once this returns, which is also why it relocates the content bank first;
     * 2. then the row, so that it names the context its files are now in;
     * 3. then its friendly URL, which was unique in the old context and may not be in the new one:
     *    a page the new parent already holds keeps its slug, and the arriving page gains its id,
     *    the way slug::normalise_all() settles a duplicate.
     *
     * The pages are read and moved under the lock the editor's save takes, so a page saved into the new
     * parent at the same moment cannot claim a slug between the check and the write, and a page created
     * or renamed while this waited for the lock is carried as it is now, with the files that save wrote.
     *
     * When core stops after this has run (delete_move() returns false if the courses cannot be moved),
     * the pages stay in the new parent, live and with their short codes, where they were being moved.
     *
     * Deleted rows move too, with their files, so a page deleted by hand can still be restored by hand;
     * their -deleted-<id> slugs are never compared, since uniqueness binds only live pages. The public
     * short codes need nothing: a code holds a page id, and the handler answers the page's current
     * address.
     *
     * A move to the root is refused while the category holds a live page, with the error core's own
     * web service gives for that move: a page belongs to a course category or to the site, never to
     * the root. Core cannot complete that move anyway (delete_move() fails resolving the root's
     * category context, after the callbacks); refusing here fails before core has changed anything.
     * A category holding no live page is not this plugin's to refuse.
     *
     * There is no rollback. The loop opens no transaction, and course/management.php calls
     * delete_move() outside one, so a database failure part-way leaves the pages already handled in the
     * new parent with their files and the rest in the old category with theirs; the exception stops
     * delete_move() before core has changed anything, so the category stays too. Running the move again
     * completes it: a page already carried no longer names the old context, and a page whose files moved
     * before its row finds its old area empty. The exception is a failure inside
     * move_area_files_to_new_context(), which copies an area's files before deleting the originals: the
     * copies left in the new context make the next run stop on that page with a
     * stored_file_creation_exception until they are deleted. The web service core_course_delete_categories
     * wraps the whole deletion in one delegated transaction, so none of this arises through it.
     *
     * @param int $categoryid The category being deleted
     * @param int $newparentid The category its content moves to; 0 is the root
     * @return void
     * @throws \moodle_exception movecatcontentstoroot for a move to the root; categorymovebusy while a save holds the lock
     */
    public static function category_moved(int $categoryid, int $newparentid): void {
        global $DB;

        $oldcontext = \core\context\coursecat::instance($categoryid, IGNORE_MISSING);
        if (!$oldcontext) {
            // Every row is written with its category's context id, so a category without one stores no page.
            return;
        }

        if ($newparentid <= 0) {
            if ($DB->record_exists('local_page', ['contextid' => (int) $oldcontext->id, 'deleted' => 0])) {
                throw new \moodle_exception('movecatcontentstoroot', 'error');
            }
            return;
        }

        self::carry((int) $oldcontext->id, $newparentid);
    }

    /**
     * Carry every page stored in one context to a category, as {@see self::category_moved()} describes.
     *
     * @param int $oldcontextid Context id the pages are stored under; the context may be gone already
     * @param int $newparentid The category they move to
     * @return void
     * @throws \moodle_exception categorymovebusy while a save holds the lock
     */
    private static function carry(int $oldcontextid, int $newparentid): void {
        global $DB;

        $newcontextid = (int) scope::for_category($newparentid)->id;
        $fs = get_file_storage();

        $lock = \core\lock\lock_config::get_lock_factory('local_page')->get_lock('menuname', 10);
        if (!$lock) {
            throw new \moodle_exception('categorymovebusy', 'local_page');
        }

        try {
            $rows = $DB->get_records('local_page', ['contextid' => $oldcontextid], 'id ASC', 'id, menuname, deleted');
            foreach ($rows as $row) {
                $pageid = (int) $row->id;

                foreach (self::FILEAREAS as $filearea) {
                    $fs->move_area_files_to_new_context($oldcontextid, $newcontextid, 'local_page', $filearea, $pageid);
                }

                $DB->update_record('local_page', (object) [
                    'id' => $pageid,
                    'contextid' => $newcontextid,
                    'categoryid' => $newparentid,
                ]);

                if ((int) $row->deleted === 0) {
                    $menuname = slug::unique_in_context((string) $row->menuname, $pageid, $newcontextid);
                    if ($menuname !== (string) $row->menuname) {
                        $DB->set_field('local_page', 'menuname', $menuname, ['id' => $pageid]);
                    }
                }
            }
        } finally {
            $lock->release();
        }
    }
}
