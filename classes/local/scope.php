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
 * Context resolution for local_page.
 *
 * @package    local_page
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_page\local;

/**
 * Which context a page belongs to, and which capability governs it there.
 *
 * A page carries its own context in {local_page}.contextid, and this class decides what a stored
 * value means, so that supporting another context level later changes this file rather than every
 * call site.
 *
 * A stored contextid of 0 means the system context. Context ids are row ids in {context}: they are
 * assigned at install time and differ between sites, so no column default or XMLDB file can name
 * the system context id. The column defaults to 0 and 0 is resolved here, which is also why rows
 * created before the column existed read as site-wide pages without a data migration.
 *
 * stored_contextid() is the inverse mapping: the system context stores 0, a category context its
 * own id. It and capability() accept only those two levels and throw a coding_exception for any
 * other, which is a programming error rather than a state a site can reach.
 *
 * @package    local_page
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class scope {
    /**
     * The context a page lives in.
     *
     * @param object $page Row from {local_page} (stdClass) or {@see \local_page\custompage}
     * @return \core\context System context for a legacy or system row, the stored one otherwise
     * @throws \dml_missing_record_exception When the stored id names no context
     */
    public static function context(object $page): \core\context {
        $contextid = (int) ($page->contextid ?? 0);

        if ($contextid <= 0) {
            return \core\context\system::instance();
        }

        return \core\context::instance_by_id($contextid, MUST_EXIST);
    }

    /**
     * Whether a page belongs to a course category rather than to the site as a whole.
     *
     * Answered through context() rather than from the column, so there is one place that decides
     * what a stored value means.
     *
     * @param object $page Row from {local_page} (stdClass) or {@see \local_page\custompage}
     * @return bool
     */
    public static function is_category(object $page): bool {
        return self::context($page)->contextlevel == CONTEXT_COURSECAT;
    }

    /**
     * The capability that governs authoring a page in a context.
     *
     * Editing a site-wide page and editing a category's page are different powers held by
     * different people, which is why they are different capabilities rather than one checked at
     * two contexts.
     *
     * @param \core\context $context Context the page lives in
     * @return string Capability name
     * @throws \coding_exception When the context is neither the system nor a course category
     */
    public static function capability(\core\context $context): string {
        if ($context->contextlevel == CONTEXT_SYSTEM) {
            return 'local/page:addpages';
        }

        if ($context->contextlevel == CONTEXT_COURSECAT) {
            return 'local/page:managecategorypages';
        }

        throw new \coding_exception('local_page has no capability for context level ' . $context->contextlevel);
    }

    /**
     * The value the contextid column carries for a context.
     *
     * The inverse of context(): the system context stores 0, a category context stores its own id.
     *
     * @param \core\context $context Context the page lives in
     * @return int Value to store in {local_page}.contextid
     * @throws \coding_exception When the context is neither the system nor a course category
     */
    public static function stored_contextid(\core\context $context): int {
        if ($context->contextlevel == CONTEXT_SYSTEM) {
            return 0;
        }

        if ($context->contextlevel == CONTEXT_COURSECAT) {
            return (int) $context->id;
        }

        throw new \coding_exception('local_page cannot store a page in context level ' . $context->contextlevel);
    }

    /**
     * The context of a course category, refusing a category that does not exist.
     *
     * @param int $categoryid Course category id
     * @return \core\context\coursecat
     * @throws \dml_missing_record_exception When the category does not exist
     */
    public static function for_category(int $categoryid): \core\context\coursecat {
        return \core\context\coursecat::instance($categoryid, MUST_EXIST);
    }

    /**
     * The context a pages screen (the listing, the bin, a new page's editor) may manage, or a refusal.
     *
     * The screens name their context by id in the URL, so this runs before anything about that
     * context reaches the page: the category, its heading, the body class, the debugging footer.
     * Everything that is not the system context and not a category the user may author in gets one
     * answer, {@see self::refusal()}, whether the id names nothing, a context of another level or a
     * category held by somebody else, hidden or not; any difference would tell the requester which.
     * The system context, named by 0 or by its id, is asked local/page:addpages through core's own
     * refusal, which names that capability: its existence is no secret.
     *
     * @param int $contextid Context id from the URL; 0 or less is the system context
     * @return \core\context The system context or a course category's, managed by the current user
     * @throws \required_capability_exception The same one for every refusal of a non-system id
     */
    public static function require_manageable(int $contextid): \core\context {
        $system = \core\context\system::instance();
        if ($contextid <= 0 || $contextid === (int) $system->id) {
            require_capability(self::capability($system), $system);
            return $system;
        }

        $context = \core\context::instance_by_id($contextid, IGNORE_MISSING);
        if (!$context) {
            throw self::refusal();
        }
        if ($context->contextlevel != CONTEXT_COURSECAT) {
            throw self::refusal();
        }
        if (!has_capability(self::capability($context), $context)) {
            throw self::refusal();
        }

        return $context;
    }

    /**
     * The context of a category whose pages the user may author, for the editor's ?category= form.
     *
     * Answers a category that does not exist exactly as {@see self::require_manageable()} answers any
     * other refusal.
     *
     * @param int $categoryid Course category id from the URL
     * @return \core\context The category's context
     * @throws \required_capability_exception The same one as require_manageable()
     */
    public static function require_manageable_category(int $categoryid): \core\context {
        $context = \core\context\coursecat::instance($categoryid, IGNORE_MISSING);
        if (!$context) {
            throw self::refusal();
        }

        return self::require_manageable((int) $context->id);
    }

    /**
     * The live row of a page the user may edit, for the editor's ?id= form.
     *
     * An id names no context until its row is read, so every refusal is "not found": a missing row, a
     * deleted one, a row whose context is gone and a row the user may not author give the same
     * answer, and none of them says where the page lives.
     *
     * @param int $pageid Page id from the URL
     * @return \stdClass The {local_page} row
     * @throws \moodle_exception pagenotfound for every refusal
     */
    public static function require_editable(int $pageid): \stdClass {
        global $DB;

        $notfound = new \moodle_exception('pagenotfound', 'local_page');
        $row = $DB->get_record('local_page', ['id' => $pageid, 'deleted' => 0]);
        if (!$row) {
            throw $notfound;
        }

        try {
            $context = self::context($row);
        } catch (\dml_missing_record_exception $exception) {
            throw $notfound;
        }
        if ($context->contextlevel != CONTEXT_SYSTEM && $context->contextlevel != CONTEXT_COURSECAT) {
            throw $notfound;
        }
        if (!has_capability(self::capability($context), $context)) {
            throw $notfound;
        }

        return $row;
    }

    /**
     * The one answer a pages screen gives to a context id it will not manage.
     *
     * Core's own exception for a missing capability, so a refused id reads like any other capability
     * refusal; built at the system context, whose link is the site's front page for every id, and
     * naming the category capability, which is what a non-system id asks for.
     *
     * @return \required_capability_exception
     */
    private static function refusal(): \required_capability_exception {
        return new \required_capability_exception(
            \core\context\system::instance(),
            'local/page:managecategorypages',
            'nopermissions',
            ''
        );
    }
}
