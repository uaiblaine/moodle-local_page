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
 * Page for managing custom pages
 *
 * @package     local_page
 * @author      Marcin Czaja RoseaThemes
 * @copyright   2025 Marcin Czaja RoseaThemes
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Include the main configuration file for Moodle.
require_once(dirname(dirname(dirname(__FILE__))) . '/config.php');
// Include the library file for local pages functionality.
require_once($CFG->dirroot . '/local/page/lib.php');

// Get the page ID to delete, posted by the card's confirmation form.
$deletepage = optional_param('pagedel', 0, PARAM_INT);
// Which set of pages this screen lists: the site's, or one course category's.
$contextid = optional_param('contextid', 0, PARAM_INT);

/*
 * The login check, and the refusal of the guest account, come before the context named in the URL is
 * looked up, so that a context id that does not exist and one that does get the same answer. See the
 * login check in edit.php for the rationale, and for why set_category_by_id() below is still the first
 * set_*() call.
 */
require_login(null, false);
if (isguestuser()) {
    $SESSION->wantsurl = qualified_me();
    redirect(get_login_url());
}

/*
 * Authorise before anything about the context reaches the page: set_category_by_id() puts the category
 * in the body class and the debugging footer, and the heading prints its name. Every refusal of an id
 * that is not the system context is the same answer, whether it names nothing, another level or a
 * category the user may not manage ({@see \local_page\local\scope::require_manageable()}).
 */
$context = \local_page\local\scope::require_manageable($contextid);
$listurl = local_page_list_url($context);

// Set PAGE variables for the current page.
if ($context->contextlevel == CONTEXT_COURSECAT) {
    // Sets the course, the category and the context in one call, and throws once a course or a
    // category has been set, so it comes before every other set_*() call.
    $PAGE->set_category_by_id((int) $context->instanceid);
} else {
    $PAGE->set_context($context);
}
$PAGE->set_url($listurl);
$PAGE->set_pagelayout('base');
$PAGE->set_title(get_string('pagesetup_title', 'local_page'));
if ($context->contextlevel == CONTEXT_COURSECAT) {
    /*
     * Say whose pages these are. The category is read with $alwaysreturnhidden, because
     * core_course_category::get() otherwise throws 'cannotviewcategory' for a category the viewer
     * cannot browse; the user was authorised to manage its pages above.
     */
    $PAGE->set_heading(core_course_category::get((int) $context->instanceid, MUST_EXIST, true)->get_formatted_name());
} else {
    $PAGE->set_heading(get_string('pagesetup_heading', 'local_page'));
}

// Handle page deletion, posted by the card's confirmation form; a link followed by GET deletes nothing.
if ($deletepage !== 0 && data_submitted()) {
    require_sesskey();
    // The page goes to this context's recycle bin. Only a page of the context this screen was
    // authorised for: the capability was checked there, and the id is posted, so without the
    // comparison a category manager could delete a site-wide page by typing its id.
    \local_page\local\bin::delete($deletepage, $context);
    // Redirect to the same page to prevent resubmission.
    redirect($listurl);
}

// Get the renderer for this page.
$renderer = $PAGE->get_renderer('local_page');

// Output the page header and content.
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('custompage_title', 'local_page'));
echo $renderer->list_pages($context);

echo $OUTPUT->footer();
