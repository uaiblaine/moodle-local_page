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
 * Output class for page card template
 *
 * @package     local_page
 * @author      Marcin Czaja RoseaThemes
 * @copyright   2025 Marcin Czaja RoseaThemes
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_page\output;

use renderable;
use renderer_base;
use templatable;
use stdClass;
use moodle_url;

/**
 * Class representing data for page card template
 *
 * @copyright   2025 Marcin Czaja RoseaThemes
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class page_card implements renderable, templatable {
    /** @var int Page ID */
    protected $id;

    /** @var string Page name */
    protected $name;

    /** @var string Page status */
    protected $status;

    /** @var int Page start date */
    protected $pagedate;

    /** @var int Page end date */
    protected $enddate;

    /** @var string Menu name */
    protected $menuname;

    /** @var \core\context|null Context the page belongs to; null means the system context. */
    protected $context;

    /**
     * Constructor
     *
     * @param int $id Page ID
     * @param string $name Page name
     * @param string $status Page status
     * @param int $pagedate Page start date
     * @param int $enddate Page end date
     * @param string|null $menuname Menu name
     * @param \core\context|null $context Context the page belongs to; the system context by default
     */
    public function __construct($id, $name, $status, $pagedate, $enddate, $menuname = null, ?\core\context $context = null) {
        $this->id = $id;
        $this->name = $name;
        $this->status = $status;
        $this->pagedate = $pagedate;
        $this->enddate = $enddate;
        $this->menuname = $menuname;
        $this->context = $context;
    }
    /**
     * Export data for template
     *
     * @param renderer_base $output
     * @return stdClass
     */
    public function export_for_template(renderer_base $output) {
        global $CFG;

        $context = $this->context ?? \core\context\system::instance();
        $iscategory = $context->contextlevel == CONTEXT_COURSECAT;

        $data = new stdClass();
        $data->id = $this->id;
        // Filtered as the public page shows it, and plain: the template escapes it.
        $fullname = format_string((string) $this->name, true, ['context' => $context, 'escape' => false]);
        $data->name = shorten_text($fullname, 100);
        // What each control is called by a screen reader: the action and the page, in full, since the
        // name above may be cut short.
        $data->editlabel = get_string('pageedit_named', 'local_page', $fullname);
        $data->viewlabel = get_string('pageview_named', 'local_page', $fullname);
        $data->deletelabel = get_string('pagedelete_named', 'local_page', $fullname);
        $data->status = $this->status;

        // Generate card body class based on status.
        $data->cardbodyclass = 'custompages-card-body rounded mb-3';
        if ($this->status === 'draft') {
            $data->cardbodyclass .= ' custompages-card-body--draft';
        } else if ($this->status === 'archived') {
            $data->cardbodyclass .= ' custompages-card-body--archived';
        }

        /*
         * Generate status badge. Each arm names its string id literally, never
         * get_string('status_' . $status): the lang tooling can see every id, and
         * an unknown status renders no badge instead of asking for a missing string.
         *
         * Every bg-* utility is paired with a text utility: Bootstrap 5 defaults
         * badge text to white, which gives 1.95:1 contrast on bg-warning against
         * the 4.5:1 AA minimum.
         */
        $badgeclasses = [
            'live' => 'badge bg-success text-white',
            'draft' => 'badge bg-warning text-dark',
            'archived' => 'badge bg-danger text-white',
        ];
        $statusstring = match ($this->status) {
            'live' => get_string('status_live', 'local_page'),
            'draft' => get_string('status_draft', 'local_page'),
            'archived' => get_string('status_archived', 'local_page'),
            default => '',
        };
        if ($statusstring !== '' && isset($badgeclasses[$this->status])) {
            $data->statusbadge = \html_writer::tag('span', $statusstring, ['class' => $badgeclasses[$this->status]]);
        } else {
            $data->statusbadge = '';
        }

        // Check if page has restrictions.
        $data->restricted = false;
        if ($this->pagedate > 0 && $this->status === 'live' && $this->pagedate > time()) {
            $data->restricted = true;
        } else if ($this->pagedate > 0 && $this->status === 'draft' && $this->pagedate <= time()) {
            $data->restricted = true;
        } else if ($this->enddate > 0 && $this->enddate < time()) {
            $data->restricted = true;
        }

        // Generate URLs.
        $data->editurl = new moodle_url($CFG->wwwroot . '/local/page/edit.php', ['id' => $this->id]);
        $data->pageurl = $CFG->wwwroot . '/local/page/?id=' . $this->id;
        $data->viewurl = new moodle_url($CFG->wwwroot . '/local/page/', ['id' => $this->id]);
        // The deletion is a form posted to pages.php with the session key in its body; a link carrying
        // the key would delete for whoever follows it and leave the key in every log it passes.
        $data->deleteurl = new moodle_url('/local/page/pages.php');
        $data->sesskey = \sesskey();
        $data->deletecontextid = 0;
        if ($iscategory) {
            /*
             * pages.php resolves its context from this field, checks the capability there and
             * refuses a row of any other context. Without it the form would ask the site-wide screen
             * to delete a category's page, which is refused for everybody, administrators included.
             */
            $data->deletecontextid = (int) $context->id;
        }

        /*
         * Add friendly URL if menuname exists. A category page never gets the site-wide form:
         * wwwroot/<slug> is rewritten to site-wide pages only, so it would advertise an address that
         * serves somebody else's page. Its friendly URL is its canonical address instead, plus its
         * public short address once one was minted at save. The listing only reads the code: a GET
         * never mints one.
         */
        if ($this->menuname && !$iscategory) {
            $data->menuname = $this->menuname;
            $data->friendlyurl = $CFG->wwwroot . '/' . $this->menuname;
        } else if ($this->menuname && $iscategory) {
            $row = (object) ['id' => (int) $this->id, 'menuname' => $this->menuname, 'contextid' => (int) $context->id];
            $data->menuname = $this->menuname;
            $data->friendlyurl = \local_page\local\links::page($row)->out(false);
            $shareurl = \local_page\local\links::existing_share((int) $this->id);
            if ($shareurl !== null) {
                $data->shareurl = $shareurl->out(false);
            }
        }

        return $data;
    }
}
