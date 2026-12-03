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
 * Resolves this plugin's public short codes for core's /p/{shortcode} route.
 *
 * @package    local_page
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_page;

use local_page\local\links;

/**
 * Resolves this plugin's public short codes for core's /p/{shortcode} route.
 *
 * Core finds this class by name — \core\shortlink::get_shortlink_handler() asks the dependency
 * injection container for "<component>\shortlink_handler" — so nothing registers it. It answers the
 * one link type this plugin mints, with the page's canonical address: a row holds a page id, never
 * an address, so a code minted while the site had no router opens the routed page the day the
 * router is configured.
 *
 * Core sends its answer as a Location header to whoever holds the code, and a code is minted at the
 * first save of every category page, drafts and pages kept for logged-in readers included. So the
 * page's canonical address, which spells its category id and its slug, goes only to somebody who may
 * read the page (local_page_user_can_view_page(), the viewer's own rule). Anybody else is sent to the
 * neutral ?id= address, which names nothing: there a visitor meets the one login refusal every id
 * gets, and after logging in lands on the page if it is theirs to read. A code whose page is gone
 * (deleted, or no longer in a context that exists) answers null, core's "not found".
 *
 * @package    local_page
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class shortlink_handler implements \core\shortlink_handler_interface {
    /**
     * Constructor; core's container builds the handler with no argument.
     *
     * @param string|null $predicate Public predicate class for the read rule; tests pass a double
     */
    public function __construct(
        /** @var string|null Public predicate class for the read rule; null asks the real one. */
        private readonly ?string $predicate = null,
    ) {
    }

    #[\Override]
    public function get_valid_linktypes(): array {
        return [links::LINKTYPE];
    }

    #[\Override]
    public function process_shortlink(string $type, string $identifier): ?\core\url {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/local/page/lib.php');

        if ($type !== links::LINKTYPE) {
            return null;
        }
        if (!ctype_digit($identifier) || (int) $identifier <= 0) {
            return null;
        }

        $row = $DB->get_record('local_page', ['id' => (int) $identifier, 'deleted' => 0]);
        if (!$row) {
            return null;
        }

        try {
            // Somebody the page is withheld from is not told where it lives.
            if (!local_page_user_can_view_page($row, $this->predicate)) {
                return links::legacy((int) $row->id);
            }
            return links::page($row);
        } catch (\dml_missing_record_exception $exception) {
            // The row names a context that no longer exists: its category was deleted under it.
            return null;
        }
    }
}
