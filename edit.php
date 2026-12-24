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
 * Edit page for custom pages
 *
 * @package     local_page
 * @author      Marcin Czaja RoseaThemes
 * @copyright   2025 Marcin Czaja RoseaThemes
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Include the Moodle configuration file.
require_once(dirname(dirname(dirname(__FILE__))) . '/config.php'); // Include the Moodle configuration file.
// Include the local page library.
require_once($CFG->dirroot . '/local/page/lib.php'); // Include the local page library.

// Get parameters from URL.
$pageid = optional_param('id', 0, PARAM_INT); // Get page ID parameter.
$categoryid = optional_param('category', 0, PARAM_INT); // Course category, for a new category page.

/*
 * The login check comes before any page or category is looked up: an anonymous request for a
 * category that does not exist would otherwise die on the lookup below while one that exists meets
 * the login page, which tells a visitor which category ids exist. Called with no course,
 * require_login() sets no course and no context on $PAGE for a request it lets through, so
 * set_category_by_id() below is still the first set_*() call.
 *
 * The guest account is refused here too, with the answer require_login() gives a visitor who is not
 * logged in: require_login() lets a guest session through (and, without its second argument, logs
 * a visitor in as the guest when autologinguests is on), and a guest would then reach the lookups
 * and meet the same oracle. No guest can edit a page anyway: has_capability() never grants a guest
 * local/page:addpages (RISK_XSS) or local/page:managecategorypages (a write capability).
 */
require_login(null, false);
if (isguestuser()) {
    $SESSION->wantsurl = qualified_me();
    redirect(get_login_url());
}

/*
 * Which context this edit is in, decided and authorised before set_category_by_id() puts anything about
 * it on the page (the body class, the debugging footer). For an existing page the stored live row
 * decides, whatever the URL says, and a missing, deleted or foreign row is "not found" alike; for a new
 * page the ?category= parameter does, refused as the pages list refuses it
 * ({@see \local_page\local\scope::require_editable()}, require_manageable()).
 * local_page_require_editable_page() below repeats the check on the row the save path will use.
 */
if ($pageid > 0) {
    $editrow = \local_page\local\scope::require_editable($pageid);
    $context = \local_page\local\scope::context($editrow);
    $categoryid = (int) ($editrow->categoryid ?? 0);
} else if ($categoryid > 0) {
    $context = \local_page\local\scope::require_manageable_category($categoryid);
} else {
    $context = \local_page\local\scope::require_manageable(0);
}

// Set PAGE variables.
if ($context->contextlevel == CONTEXT_COURSECAT) {
    /*
     * set_category_by_id() sets the course to the site and the context to the category itself, and
     * throws once a course or a category has been set (see moodle_page::set_category_by_id()), so it
     * has to come before every other set_*() call, and it replaces set_context() rather than following
     * it.
     */
    $PAGE->set_category_by_id((int) $context->instanceid);
} else {
    $PAGE->set_context($context); // Set the context for the page.
}
$editurlparams = ['id' => $pageid];
if ($pageid <= 0 && $categoryid > 0) {
    $editurlparams['category'] = $categoryid;
}
$PAGE->set_url(new moodle_url('/local/page/edit.php', $editurlparams)); // Set the URL for the page.
$PAGE->set_pagelayout('standard'); // Set the page layout to standard.
$PAGE->set_title(get_string('pagesetup_title', 'local_page')); // Set the page title.
$PAGE->set_heading(get_string('pluginname', 'local_page')); // Set the page heading.

// Get the renderer for this page.
$renderer = $PAGE->get_renderer('local_page'); // Get the renderer for the local_page plugin.

// Load the page to edit and save if form submitted.
$pagetoedit = \local_page\custompage::load($pageid, true); // Load the page to edit.

/*
 * load(..., true) deliberately skips the deleted filter, so without this guard a soft-deleted page
 * could still be opened in the editor and saved back into existence. A new page (id 0) is
 * unaffected: there is no row to read and only the capability is checked — at the context the new
 * page would be created in, which is the one this screen was opened for.
 */
local_page_require_editable_page($pageid, \local_page\local\scope::stored_contextid($context));

$renderer->save_page($pagetoedit, $context); // Save the page using the renderer.

// Theme XY Simple Content Builder: only when theme_xy is installed and builder templates exist (hero overlay, snippets).
$contentbuildersupplement = '';
if (local_page_xy_simple_content_builder_is_available()) {
    require_once($CFG->dirroot . '/theme/xy/lib.php');
    if (function_exists('theme_xy_require_simple_content_builder')) {
        theme_xy_require_simple_content_builder();
    }
    if (function_exists('theme_xy_simple_content_builder_template_context')) {
        $contentbuildersupplement = $OUTPUT->render_from_template(
            'theme_xy/contentbuilder/builder',
            theme_xy_simple_content_builder_template_context()
        );
    }
}

echo $OUTPUT->header(); // Output the page header.

// Display page title with back link.
$backlink = local_page_list_url($context); // Create a URL for the back link.
$backtext = get_string('backtolist', 'local_page'); // Get the back link text.
$previewlink = new moodle_url('/local/page/index.php', ['id' => $pageid]); // Create a URL for the preview link.

// Output the page title and back link.
echo html_writer::tag(
    'h3',
    html_writer::link($backlink, html_writer::tag(
        'i',
        '',
        ['class' => 'fas fa-arrow-left me-1']
    ) . ' ' .
        $backtext, ['class' => 'btn btn-sm btn-secondary me-3']),
    ['class' => 'd-inline-flex align-items-center']
);

// Preview button, once there is a stored page to show.
if ($pageid > 0) {
    echo html_writer::link(
        $previewlink,
        html_writer::tag('i', '', ['class' => 'fas fa-eye me-1']) . ' ' . get_string('preview', 'editor'),
        ['class' => 'btn btn-sm btn-success', 'target' => '_blank', 'rel' => 'noopener noreferrer']
    );
}

if ($contentbuildersupplement !== '') {
    echo $contentbuildersupplement;
}

// Display the edit form.
echo $renderer->edit_page($pagetoedit, $context); // Output the edit form for the page.

echo $OUTPUT->footer(); // Output the page footer.
