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
 * Local pages plugin - Core library functions
 *
 * This file contains the core functions used by the local_page plugin
 * for handling file serving, navigation menu building, and metadata generation.
 *
 * @package     local_page
 * @author      Marcin Czaja RoseaThemes
 * @copyright   2025 Marcin Czaja RoseaThemes
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Whether theme_xy Simple Content Builder (overlay, snippets incl. hero) can be wired on local page edit.
 *
 * Requires theme_xy installed and all builder assets present, and the {@see moodle_page} theme to actually be xy
 * (default / user theme chain resolved for this page). If xy is installed but another theme such as a child theme
 * is active, returns false — the overlay is omitted.
 *
 * @return bool
 */
function local_page_xy_simple_content_builder_is_available(): bool {
    global $PAGE;

    if (($PAGE->theme->name ?? '') !== 'xy') {
        return false;
    }

    $dir = core_component::get_component_directory('theme_xy');
    if (!$dir) {
        return false;
    }
    if (!is_readable($dir . '/lib.php')) {
        return false;
    }
    return is_readable($dir . '/templates/contentbuilder/builder.mustache');
}

/**
 * Shared options for the Open Graph image file manager (form definition, set_data, save).
 * SVG is excluded because an ogimage URL is served inline, to visitors too, and image/svg+xml can execute script.
 * The file manager applies accepted_types to the file NAME only; \local_page\local\ogimage::is_image()
 * holds the content to the same list, in the editor's validation, the file route and the head tags.
 * The 600 KB cap is what WhatsApp accepts for a link preview; a larger image is silently dropped
 * from the card rather than refused.
 *
 * @return array
 */
function local_page_ogimage_filemanager_options(): array {
    return [
        'subdirs' => 0,
        'maxbytes' => 614400,
        'maxfiles' => 1,
        'accepted_types' => ['jpg', 'jpeg', 'png', 'webp'],
    ];
}

/**
 * The listing screen's address for a context.
 *
 * Every screen and every redirect builds the address here, because the contextid parameter is what
 * keeps an author inside the category they were authorised in: a link that loses it lands on the
 * site-wide screen, where pages.php requires local/page:addpages and refuses them.
 *
 * A system context adds no parameter, so the site-wide address stays upstream's.
 *
 * @param \core\context $context Context whose pages are listed
 * @return \moodle_url
 * @throws \coding_exception When the context is neither the system nor a course category
 */
function local_page_list_url(\core\context $context): \moodle_url {
    $params = [];

    // The stored convention is 0 for the system context, which is exactly the case that carries no
    // parameter; reading it here rather than the context level keeps the mapping in one class.
    if (\local_page\local\scope::stored_contextid($context) > 0) {
        $params['contextid'] = (int) $context->id;
    }

    return new \moodle_url('/local/page/pages.php', $params);
}

/**
 * The recycle bin's address for a context, with the same context convention as the listing.
 *
 * @param \core\context $context Context whose bin is shown
 * @param array $params Further query parameters (an action, a page id)
 * @return \moodle_url
 */
function local_page_bin_url(\core\context $context, array $params = []): \moodle_url {
    if (\local_page\local\scope::stored_contextid($context) > 0) {
        $params['contextid'] = (int) $context->id;
    }

    return new \moodle_url('/local/page/bin.php', $params);
}

/**
 * The editor's address for a page, or for a new page in a context.
 *
 * An existing page is named by its id alone: edit.php takes the context from the stored row, so a
 * context parameter beside the id would only be a second opinion. A new page has no row, so its
 * category travels in the URL as edit.php's ?category= parameter, a category id (not a context id).
 *
 * @param \core\context $context Context the page belongs to, or is to be created in
 * @param int $pageid Existing page id, or 0 for a new page
 * @return \moodle_url
 * @throws \coding_exception When the context is neither the system nor a course category
 */
function local_page_edit_url(\core\context $context, int $pageid = 0): \moodle_url {
    // Refuse a context level the plugin cannot author in, through the class that owns that rule.
    $storedcontextid = \local_page\local\scope::stored_contextid($context);

    $params = [];
    if ($pageid > 0) {
        $params['id'] = $pageid;
    } else if ($storedcontextid > 0) {
        $params['category'] = (int) $context->instanceid;
    }

    return new \moodle_url('/local/page/edit.php', $params);
}

/**
 * Adds the category's own pages to its administration menu.
 *
 * Core calls this for every plugin declaring it, from
 * {@see \core\navigation\settings_navigation::load_category_settings()}. It is the only link a
 * category manager has to the category screens: the admin tree's "Manage pages" page is gated on
 * local/page:addpages and lists the site's pages.
 *
 * The capability is read at the category, never at the system context, so a manager of one
 * category gets the node there and in no other.
 *
 * @param \core\navigation\navigation_node $navigation The category settings node to extend
 * @param \core\context $context The course category context the menu is being built for
 * @return void
 */
function local_page_extend_navigation_category_settings(
    \core\navigation\navigation_node $navigation,
    \core\context $context
): void {
    // Core only ever calls this with a category context, but scope::capability() throws for any
    // other level, so the guard comes first and the callback stays harmless if that ever changes.
    if ($context->contextlevel != CONTEXT_COURSECAT) {
        return;
    }

    if (!has_capability(\local_page\local\scope::capability($context), $context)) {
        return;
    }

    $navigation->add(
        get_string('categorypages', 'local_page'),
        local_page_list_url($context),
        \core\navigation\navigation_node::TYPE_SETTING,
        null,
        'local_page_pages',
        new \core\output\pix_icon('i/edit', '')
    );
}

/**
 * Soft-deletes the pages of a category core is deleting with all its content.
 *
 * Core calls this for every plugin declaring it, from core_course_category::delete_full(), before it
 * deletes anything. What it deletes afterwards is why only rows (the pages and their short links)
 * are touched here: the category's children (each through its own delete_full(), which calls this
 * again for that child), its courses and content, the category row and finally the category's
 * CONTEXT, which purges every file stored in it — the pages' files included.
 *
 * @param \stdClass $category The category's record, as core_course_category::get_db_record() returns it
 * @return void
 */
function local_page_pre_course_category_delete(\stdClass $category): void {
    \local_page\local\lifecycle::category_deleted((int) $category->id);
}

/**
 * Carries the pages of a category to the category its content is being moved to.
 *
 * Core calls this for every plugin declaring it, from core_course_category::delete_move(), before it
 * moves anything. Afterwards it re-parents the children, moves the courses and the content bank,
 * then deletes the category row and the category's CONTEXT, which purges every file still stored in
 * it — so the pages' files are moved out by the time this returns, and the rows follow them.
 *
 * @param \core_course_category $category The category being deleted
 * @param \core_course_category $newparentcat The category its content moves to; the root pseudo-category has id 0
 * @return void
 * @throws \moodle_exception When the move cannot carry the pages, see lifecycle::category_moved()
 */
function local_page_pre_course_category_delete_move(
    \core_course_category $category,
    \core_course_category $newparentcat
): void {
    \local_page\local\lifecycle::category_moved((int) $category->id, (int) $newparentcat->id);
}

/**
 * Whether $now falls inside a page's publish window.
 *
 * A bound of 0 (or missing) means "no bound", so a row with neither date set is always inside its
 * window. Both local_page_user_can_view_page() and local_page_ogimage_is_servable() call it, so the
 * public page and its Open Graph image cannot disagree about when a page is published.
 *
 * It answers about the window only: status, access level and onlyloggedin are each caller's
 * business.
 *
 * @param object $page Row from {local_page} (stdClass) or an object exposing pagedate and enddate
 * @param int $now Unix timestamp to test the window against
 * @return bool
 */
function local_page_publish_window_is_open(object $page, int $now): bool {
    $start = (int) ($page->pagedate ?? 0);
    $end = (int) ($page->enddate ?? 0);

    if ($start > 0 && $start > $now) {
        return false;
    }
    if ($end > 0 && $end < $now) {
        return false;
    }

    return true;
}

/**
 * Whether a page's Open Graph image is published: the state half of the image's gate.
 *
 * True only for a persisted, not soft-deleted, 'live' row that is inside its publish window, so a
 * draft, archived, expired, not-yet-started or deleted page has no published image, whoever asks,
 * an editor previewing it included.
 *
 * It reads no capability and no session. The reader half is local_page_user_can_view_page(), which
 * the file route asks as well: the image of a page reaches only somebody who may read the page.
 * That costs no legitimate preview, because local_page_render_view() registers the og:image tag
 * only for such a viewer, and a scraper with no session is handed the tag only for a page a
 * visitor may read. \local_page\local\ogimage::file() asks this half alone, because its one caller
 * has already applied the other.
 *
 * @param object $page Row from {local_page} (stdClass)
 * @return bool
 */
function local_page_ogimage_is_servable(object $page): bool {
    if ((int) ($page->id ?? 0) <= 0) {
        return false;
    }

    if ((int) ($page->deleted ?? 0) !== 0) {
        return false;
    }

    if (($page->status ?? '') !== 'live') {
        return false;
    }

    return local_page_publish_window_is_open($page, time());
}

/**
 * Loads the page a write is about and checks the caller may edit it.
 *
 * For a positive id the row is read with deleted = 0 and a missing or soft-deleted row raises
 * pagenotfound, so a delete that landed between rendering the edit form and posting it cannot be
 * resurrected by replaying the form. For an id of 0 or less — a new page — there is no row to read
 * and only the capability is checked.
 *
 * The capability is the one that governs the page's own context: local/page:addpages for a
 * site-wide page, local/page:managecategorypages for a page belonging to a course category. For an
 * existing page that context comes from the STORED row and the $contextid argument is ignored
 * entirely — a posted context may not move a page, and the row is returned rather than a bare bool
 * so that every caller writes to the context the row actually has.
 *
 * @param int $pageid Page id as posted, or 0 for a new page
 * @param int $contextid Stored contextid the new page is to be created in; 0 is the system scope
 * @return \stdClass|null The stored row, or null when creating a new page
 * @throws \moodle_exception When the id names no live page
 * @throws \coding_exception When the context is neither the system nor a course category
 * @throws \required_capability_exception When the caller may not edit pages there
 */
function local_page_require_editable_page(int $pageid, int $contextid = 0): ?\stdClass {
    global $DB;

    if ($pageid <= 0) {
        $context = \local_page\local\scope::context((object) ['contextid' => $contextid]);
        require_capability(\local_page\local\scope::capability($context), $context);
        return null;
    }

    $row = $DB->get_record('local_page', ['id' => $pageid, 'deleted' => 0]);
    if (!$row) {
        throw new \moodle_exception('pagenotfound', 'local_page');
    }

    $context = \local_page\local\scope::context($row);
    require_capability(\local_page\local\scope::capability($context), $context);

    return $row;
}

/**
 * The context a save writes to.
 *
 * For an existing page it is the stored row's context, whatever the form posted: the hidden field
 * travels through the browser, and honouring it would let a page be moved between contexts — and
 * with it, out of the reach of the capability that was checked when the form was rendered. For a
 * new page there is no row yet, so the caller passes the context the form was opened in (never the
 * posted field); it has already been through local_page_require_editable_page(), which is what
 * establishes that the caller may write there.
 *
 * @param \stdClass|null $editable The stored row, or null when creating a new page
 * @param int $contextid Stored contextid of the form's own context; 0 is the system scope
 * @return \core\context
 */
function local_page_save_target_context(?\stdClass $editable, int $contextid): \core\context {
    if ($editable !== null) {
        return \local_page\local\scope::context($editable);
    }

    return \local_page\local\scope::context((object) ['contextid' => $contextid]);
}

/**
 * Whether the author writing in a context is trusted with unclean HTML, in core's sense.
 *
 * Core's rule, {@see trusttext_trusted()}: true only when $CFG->enabletrusttext is on AND the user
 * holds moodle/site:trustcontent at the context being written in. The setting is off by default, so
 * on an ordinary site this answers 0 for everybody, the administrator included, and every category
 * page is cleaned.
 *
 * The context is the page's own: somebody trusted in one category is trusted there and nowhere else.
 *
 * The answer is stored in {local_page}.contenttrust at save time rather than recomputed at render
 * time, as mod_forum stores messagetrust: what matters is whether the person who wrote the HTML was
 * trusted, not who reads it later.
 *
 * @param \core\context $context Context the page is being written in
 * @return int 1 when the current user may store unclean HTML there, 0 otherwise
 */
function local_page_content_trust(\core\context $context): int {
    return trusttext_trusted($context) ? 1 : 0;
}

/**
 * Renders one stored HTML field of a page for the public viewer.
 *
 * A site-wide page keeps upstream's rendering: trusted and not cleaned. Its author holds
 * local/page:addpages, declared RISK_XSS because a site page carries editor HTML, raw Content HTML
 * and optional head markup, so cleaning it would break pages a site already serves.
 *
 * A category page goes through core's trusttext rules: the text is cleaned unless its author was
 * trusted when they saved it. Two core rules apply on top, and cannot be worked around here:
 *
 * - with $CFG->enabletrusttext off (the default) nothing is trusted, so the content is cleaned
 *   even when the stored flag says its author was trusted;
 * - $CFG->forceclean cleans everything, the site-wide branch included.
 *
 * The category branch passes the page's own context, so the filters configured where the page
 * lives run over the text. A category page's Content HTML block comes through this same call, so
 * it is filtered as well as cleaned: in a category there is no unfiltered channel.
 *
 * @param object $page Row from {local_page} (stdClass) or {@see \local_page\custompage}
 * @param string $text The field's stored text, with placeholders already substituted
 * @return string HTML ready to be written into the page
 * @throws \dml_missing_record_exception When the row's stored context id names no context
 */
function local_page_render_content(object $page, string $text): string {
    if (!\local_page\local\scope::is_category($page)) {
        return format_text($text, FORMAT_HTML, ['trusted' => true, 'noclean' => true]);
    }

    return format_text($text, FORMAT_HTML, [
        'trusted' => (bool) ($page->contenttrust ?? 0),
        'context' => \local_page\local\scope::context($page),
    ]);
}

/**
 * The text of one stored field as it may be handed back to an editor.
 *
 * The pre-edit half of the trusttext contract: a category page is cleaned before it reaches the
 * editor unless it was stored as trusted and the current editor is trusted too, so an untrusted
 * editor is never handed the uncleaned markup a trusted colleague stored. It calls core's
 * {@see trusttext_pre_edit()}, as mod_forum does before editing a post, so core's rule (including
 * its FORMAT_MARKDOWN exception) cannot drift. The ad-hoc object exists because that function
 * reads sibling columns named after the field ({$field}trust, {$field}format), while this plugin
 * stores one contenttrust flag for both HTML fields, written by the same author in the same save.
 *
 * A site-wide page is returned unchanged, as upstream does: its author is trusted by construction.
 *
 * @param object $page Row from {local_page} (stdClass) or {@see \local_page\custompage}
 * @param string $field Name of the stored field, 'pagecontent' or 'contenthtml'
 * @param \core\context $context The page's own context, which is where trust is evaluated
 * @return string The text to put in the form
 * @throws \dml_missing_record_exception When the row's stored context id names no context
 */
function local_page_editable_content(object $page, string $field, \core\context $context): string {
    $text = (string) ($page->$field ?? '');

    if (!\local_page\local\scope::is_category($page)) {
        return $text;
    }

    $adhoc = (object) [
        $field => $text,
        $field . 'trust' => (int) ($page->contenttrust ?? 0),
        $field . 'format' => FORMAT_HTML,
    ];

    return (string) trusttext_pre_edit($adhoc, $field, $context)->$field;
}

/**
 * The per-page HTML a page contributes to the document head.
 *
 * Site-wide pages only, because no sanitiser exists for head markup: clean_text() judges body HTML,
 * while a <head> fragment can carry a script element, a meta refresh or a base tag. So the field is
 * not offered to a category author, and a category row that holds one anyway (stored earlier, or a
 * site-wide page moved by hand) is ignored rather than rendered.
 *
 * The site setting is read here too, so that \local_page\output\opengraph::for_page() asks one
 * question and a test can reach the whole decision.
 *
 * @param object $page Row from {local_page} (stdClass) or {@see \local_page\custompage}
 * @return string The stored head HTML, or an empty string when it must not be emitted
 * @throws \dml_missing_record_exception When the row's stored context id names no context
 */
function local_page_head_html(object $page): string {
    if (!get_config('local_page', 'additionalhead')) {
        return '';
    }

    if (\local_page\local\scope::is_category($page)) {
        return '';
    }

    return (string) ($page->meta ?? '');
}

/**
 * Renders a page the viewer's request class decided to render, for every address that serves one.
 *
 * Two entry points serve a page: index.php and \local_page\route\controller\page, the routed
 * category address. Both hand the request's answer here, so the two addresses cannot render
 * different pages. The body is upstream's index.php rendering moved here, with its html_writer calls.
 * Upstream's require_login() for a page with an access level is gone: it read the access level through
 * empty() on a custompage, which answered true until custompage::__isset() existed, so it never ran,
 * and the access level is local_page_user_can_view_page()'s to apply.
 *
 * It performs the side effects on $PAGE the page needs before the header is printed — the layout,
 * the title and heading, the body classes, the page type and the head tags, which it registers
 * with \local_page\output\opengraph for the before_standard_head_html_generation hook to write —
 * and RETURNS the body: the side-pre blocks, the page itself and, for somebody who may edit it, the
 * edit button. The caller prints the header, the body and the footer, in that order.
 *
 * @param \local_page\local\request $answer An answer that renders: a page and whether the viewer may read it
 * @return string The body HTML
 * @throws \coding_exception When the answer is a redirect, which has nothing to render
 */
function local_page_render_view(\local_page\local\request $answer): string {
    global $OUTPUT, $PAGE;

    if ($answer->page === null) {
        throw new \coding_exception('A redirect answer has no page to render.');
    }

    $custompage = $answer->page;
    $canview = $answer->canview;
    $context = \local_page\local\scope::context($custompage);

    // Set the page layout to use.
    $PAGE->set_pagelayout('base'); // Set the page layout.

    // Only expose SEO meta, headings, canonical URL and per-page Additional HTML once access is confirmed.
    $safetitle = get_string('noaccess', 'local_page');

    if (!$canview) {
        // Generic document title — do not leak draft/archived/deleted-page metadata via $PAGE / head.
        $PAGE->set_title($safetitle);
        $PAGE->set_heading('');
    } else {
        $PAGE->set_title($custompage->pagename);
        $statusbadge = $custompage->status;
        $caneditpage = has_capability(\local_page\local\scope::capability($context), $context);

        if ($custompage->hidetitle == 'no') {
            /*
             * Somebody who may edit the page sees its status beside its name. The name is formatted
             * here exactly as set_heading() formats a heading by default, and formatting is then off
             * for the whole heading, so that the badge's markup reaches the page as it was rendered.
             */
            $heading = format_string($custompage->pagename, true, ['context' => $context]);
            if ($caneditpage) {
                $heading .= ' ' . local_page_status_badge((string) $statusbadge);
            }
            $PAGE->set_heading($heading, false, false);
        }

        if ($caneditpage) {
            $PAGE->add_body_class('local-page-status-' . $statusbadge);
        }

        // The viewer may read the page, so the row is stored and not deleted (local_page_user_can_view_page()).
        $PAGE->add_body_class('local-page-id-' . (int) $custompage->id);
    }

    // The page type becomes the body's id, so a page the viewer may not read is named like a page that is not there.
    $PAGE->set_pagetype('local-page-id-' . ($canview ? max(0, (int) $custompage->id) : 0));

    // Obtain the renderer for the local_page plugin to output the page content.
    $renderer = $PAGE->get_renderer('local_page');

    $body = $OUTPUT->blocks('side-pre');
    $body .= $renderer->showpage($custompage); // Render the custom page content.

    // Check if the user has the capability to add pages or is a site admin.
    $editpageid = (int) $custompage->id;
    if ($editpageid > 0 && has_capability(\local_page\local\scope::capability($context), $context)) {
        $footerbtn = html_writer::div(
            html_writer::link(
                new moodle_url('/local/page/edit.php', ['id' => $editpageid]),
                '<i class="fa fa-pencil me-2"></i>' . get_string('edit', 'moodle'),
                ['class' => 'btn btn-primary']
            ),
            'local-page-admin-controls mt-3'
        );
        $body .= $footerbtn;
    }

    /*
     * The head tags, registered LAST: the hook that writes them fires from an error page too, so
     * nothing that can still throw may come after this. A page the viewer may not read registers
     * none — its title, description, image and canonical address stay out of the head. The canonical
     * is the request's: upstream's own for a site-wide page, its category address for a category page.
     */
    $canonicalurl = $answer->canonical ?? \local_page\local\links::legacy((int) $custompage->id);
    \local_page\output\opengraph::set($canview ? \local_page\output\opengraph::for_page($custompage, $canonicalurl) : null);

    return $body;
}

/**
 * The badge naming a page's status, as its editors see it beside the page's heading.
 *
 * The text is the plugin's own status string, so it follows the viewer's language and the site's
 * language customisation. Each arm names its string id literally, and a status the plugin does not
 * know renders no badge.
 *
 * @param string $status The page's stored status: live, draft or archived
 * @return string The badge HTML, or an empty string for an unknown status
 */
function local_page_status_badge(string $status): string {
    global $OUTPUT;

    /*
     * A subtle background carries its own -emphasis text colour: Bootstrap defines both halves for
     * the light and the dark palette, so the pair stays legible in both.
     */
    [$label, $classes] = match ($status) {
        'live' => [get_string('status_live', 'local_page'), 'bg-success-subtle text-success-emphasis'],
        'draft' => [get_string('status_draft', 'local_page'), 'bg-warning-subtle text-warning-emphasis'],
        'archived' => [get_string('status_archived', 'local_page'), 'bg-danger-subtle text-danger-emphasis'],
        default => ['', ''],
    };
    if ($label === '') {
        return '';
    }

    return trim($OUTPUT->render_from_template('local_page/status_badge', ['label' => $label, 'classes' => $classes]));
}

/**
 * Forces a category page to logged-in visitors unless its editor may publish to the open web.
 *
 * Publishing is a separate power from authoring, hence local/page:publishcategorypages: a site may
 * delegate writing a category's pages without letting that author put them in front of visitors
 * who are not logged in.
 *
 * Applied on the save path, not only in the form: the form freezes the field so the reason is
 * visible, but a frozen select is no barrier to a posted value, so the record is corrected here,
 * right before it is written.
 *
 * A site-wide page is returned untouched: it is governed by local/page:addpages alone, as upstream
 * has it.
 *
 * @param \stdClass $record The record about to be written to {local_page}
 * @param \core\context $context Context the page is being saved into
 * @return \stdClass The same record, with onlyloggedin forced to 1 where the gate applies
 */
function local_page_apply_publish_gate(\stdClass $record, \core\context $context): \stdClass {
    if ($context->contextlevel != CONTEXT_COURSECAT) {
        return $record;
    }

    if (has_capability('local/page:publishcategorypages', $context)) {
        return $record;
    }

    $record->onlyloggedin = 1;

    return $record;
}

/**
 * Whether the current user satisfies a page's access level, read at the page's own context.
 *
 * The access level is a comma-separated list of capability names, each optionally prefixed with "!".
 * The positive entries are alternatives: when the list names at least one, the user must hold one
 * of them. The negated entries are exclusions: holding any one of them refuses the user, whatever
 * positive entry they also hold. Order carries no meaning. A list of negations alone admits
 * everybody who holds none of them, anonymous visitors included; the edit form refuses to store
 * one, and this reads the rows stored before it did. An empty entry (a trailing comma, a bare "!")
 * names no capability and is skipped, so it never reaches has_capability(), which would answer it
 * with a debugging notice and a refusal.
 *
 * {@see pages_edit_product_form::validation()} parses an entry the same way.
 *
 * @param string $accesslevel The stored access level
 * @param \core\context $context The page's own context
 * @return bool
 */
function local_page_access_level_allows(string $accesslevel, \core\context $context): bool {
    $positives = 0;
    $holdspositive = false;

    foreach (explode(',', $accesslevel) as $entry) {
        $entry = trim($entry);
        $negated = str_starts_with($entry, '!');
        $capability = trim($negated ? substr($entry, 1) : $entry);
        if ($capability === '') {
            continue;
        }

        if ($negated) {
            if (has_capability($capability, $context)) {
                return false;
            }
            continue;
        }

        $positives++;
        if (!$holdspositive && has_capability($capability, $context)) {
            $holdspositive = true;
        }
    }

    return $positives === 0 || $holdspositive;
}

/**
 * Whether the current user may view a local page under the same rules as the public renderer.
 *
 * Mirrors local_page_renderer::showpage() access checks (status, dates, onlyloggedin, accesslevel,
 * site configuration capability override). Pages without a positive database id or with soft-delete
 * set are never viewable.
 *
 * Every capability it reads (the site configuration override, the accesslevel entries and the
 * editor-preview branch) is evaluated at the page's own context, so a category page is previewed
 * by whoever may author that category's pages, and an accesslevel entry means what it means there.
 *
 * A category page reaches a visitor (nobody logged in, or the guest account) only when
 * \local_page\local\publicaccess says its category is public; that adapter fails closed when
 * local_unlistedcourses is not installed. The clause lives here, not only in the viewer, because
 * the pluginfile route asks this function about a category page's embedded files. It never applies
 * to a logged-in user or to a site-wide page. A logged-in user meets the other half instead: a
 * category page reaches them only where \local_page\local\categoryaccess says the site would name
 * its category to them (core's hidden flag, and local_unlistedcourses' unlisted state when installed).
 *
 * @param object $page Row from {local_page} (stdClass) or {@see \local_page\custompage} with the same fields
 * @param string|null $predicate Public predicate class for the category clause; tests pass a double
 * @return bool
 */
function local_page_user_can_view_page(object $page, ?string $predicate = null): bool {
    global $CFG;

    require_once($CFG->libdir . '/accesslib.php');

    // Not a persisted row (e.g. missing id lookup) — never treat as publicly viewable.
    if (empty((int) ($page->id ?? 0))) {
        return false;
    }

    // Soft-deleted rows must not be viewable on the front (including via pluginfile checks).
    if ((int) ($page->deleted ?? 0) !== 0) {
        return false;
    }

    // Resolved after the two cheap refusals above, because an unsaved row has no context to read.
    $context = \local_page\local\scope::context($page);

    if (has_capability('moodle/site:config', $context)) {
        return true;
    }

    // A category page reaches a visitor only when its category is public; the page's own rules come after.
    if (
        $context->contextlevel == CONTEXT_COURSECAT
        && \local_page\local\publicaccess::is_visitor()
        && !\local_page\local\publicaccess::is_public((int) $context->instanceid, $predicate)
    ) {
        return false;
    }

    // A logged-in user reads it only where the site would name its category to them: not hidden, not unlisted.
    if (
        $context->contextlevel == CONTEXT_COURSECAT
        && !\local_page\local\publicaccess::is_visitor()
        && !\local_page\local\categoryaccess::is_reachable((int) $context->instanceid)
    ) {
        return false;
    }

    $canaccess = true;
    if (!empty($page->accesslevel)) {
        $canaccess = local_page_access_level_allows((string) $page->accesslevel, $context);
    }

    $permissions = true;
    if ((int) $page->onlyloggedin === 1) {
        $permissions = isloggedin() && !isguestuser();
    }

    // Same people who can edit custom pages may preview draft/archived/scheduled content
    // (status and publish window still apply to everyone else).
    if (has_capability(\local_page\local\scope::capability($context), $context)) {
        return $canaccess && $permissions;
    }

    // The window is shared with the og:image gate; see local_page_publish_window_is_open().
    $istimevalid = local_page_publish_window_is_open($page, time()) && $page->status === 'live' && $permissions;

    return $canaccess && $istimevalid;
}

/**
 * Whether a file a page embeds is sent as a download rather than shown in the browser.
 *
 * A category page's files are always sent as attachments. Their authors hold
 * local/page:managecategorypages, which is not RISK_XSS, and the editor accepts any file type, so an
 * HTML, XHTML or XML file shown inline would run its script on this site's origin in the reader's
 * browser. A browser still renders an attachment named by an img, video or audio element, which is
 * how a page shows its files. A site-wide page keeps the address's own choice, as upstream has it:
 * its authors hold local/page:addpages, which is RISK_XSS.
 *
 * @param object $page Row from {local_page} (stdClass): the page the file belongs to
 * @param bool $forcedownload What the address asked for
 * @return bool
 */
function local_page_pagecontent_forcedownload(object $page, bool $forcedownload): bool {
    return \local_page\local\scope::is_category($page) || $forcedownload;
}

/**
 * Retrieves and serves saved files associated with a specific page.
 *
 * This function handles file requests for different file areas, such as
 * page content, Open Graph images. It checks the requested file area
 * and retrieves the corresponding file from the file storage.
 *
 * @param stdClass $course Course object, representing the course context.
 * @param stdClass $birecordorcm Course module object, used for module-specific operations.
 * @param stdClass $context Context object, providing context for file access.
 * @param string $filearea String indicating the area of the file (e.g., 'pagecontent' or 'ogimage').
 * @param array $args Array of arguments used to locate the file within the specified file area.
 * @param bool $forcedownload Flag indicating whether to force the file download.
 * @param array $options Additional options for file serving, such as caching settings.
 * @return bool false if the file not found, just send the file otherwise and do not return anything
 */
function local_page_pluginfile($course, $birecordorcm, $context, $filearea, $args, $forcedownload, array $options = []) {
    global $DB;

    // Check the contextlevel is as expected: a page lives in the system context or in a category.
    if ($context->contextlevel != CONTEXT_SYSTEM && $context->contextlevel != CONTEXT_COURSECAT) {
        return false;
    }

    // Make sure the filearea is one of those used by the plugin.
    if ($filearea !== 'pagecontent' && $filearea !== 'ogimage') {
        return false;
    }

    // Get the file storage instance.
    $fs = get_file_storage();

    // Extract the filename from the arguments.
    $filename = array_pop($args);

    // Handle different file areas.
    $file = false;

    if ($filearea === 'pagecontent') {
        $itemid = array_shift($args);

        // A page id is digits only, as in the ogimage branch below: the cast would read "12abc" as page 12.
        if (!ctype_digit((string) $itemid)) {
            return false;
        }
        $itemid = (int) $itemid;

        // Construct the file path from the remaining arguments.
        $filepath = $args ? '/' . implode('/', $args) . '/' : '/';

        /*
         * Every page keeps its files under its own id in its own context (see
         * pages_edit_product_form::pagecontent_itemid()), so one row lookup authorises the file.
         * Page ids are unique table-wide: without contextid this context would serve another
         * context's page, and without deleted = 0 the files of a deleted page. Item id 0 names no
         * page and is refused here; it was the area every site-wide page shared before upgrade step
         * 2026102800.
         */
        $page = $DB->get_record('local_page', [
            'id' => $itemid,
            'contextid' => \local_page\local\scope::stored_contextid($context),
            'deleted' => 0,
        ]);
        if (!$page || !local_page_user_can_view_page($page)) {
            return false;
        }

        // A category page's files go out as attachments; see the function for why.
        $forcedownload = local_page_pagecontent_forcedownload($page, (bool) $forcedownload);

        // Attempt to retrieve the file from the pagecontent area.
        $file = $fs->get_file($context->id, 'local_page', 'pagecontent', $itemid, $filepath, $filename);

        // Special handling for H5P files - integrate with Moodle's H5P system
        // This allows H5P content uploaded to pages to be properly displayed
        // through Moodle's core H5P embed functionality.
        // This branch guards nothing for H5P: the player at /h5p/embed.php reads the package from the
        // file store and never calls this callback, so it asks only core's context-level rule
        // ({@see \core_h5p\api::can_access_pluginfile_hash()}). Accepted as documented (SEC-01).
        if ($file && !$file->is_directory() && \core_text::strtolower(pathinfo($filename, PATHINFO_EXTENSION)) === 'h5p') {
            // Close the session to prevent locking issues.
            \core\session\manager::write_close();

            // Redirect to Moodle's H5P embed system.
            $embedurl = new moodle_url('/h5p/embed.php', [
                'url' => moodle_url::make_pluginfile_url(
                    $context->id,
                    'local_page',
                    'pagecontent',
                    $itemid,
                    $filepath,
                    $filename
                )->out(false),
            ]);

            redirect($embedurl);
            return true;
        }
    } else if ($filearea === 'ogimage') {
        // For ogimage, we expect the itemid to be in the args.
        $itemid = array_shift($args); // Get the item ID for the Open Graph image.

        // A page id is digits only: the cast below would read "12abc" as page 12.
        if (!ctype_digit((string) $itemid)) {
            return false;
        }
        $itemid = (int) $itemid;

        /*
         * The ogimage itemid is the page id, so the row decides whether the image is published;
         * without it the image of a draft, archived, expired or deleted page would be served to
         * anyone who guessed the id. The row has to be a page of THIS context: page ids are unique
         * across the whole table, so the itemid alone would let one context hand out another's
         * image, and a row whose stored context is gone would reach the read rule, which cannot
         * resolve it. Read in the stored convention, where a site-wide page keeps 0.
         */
        $ogimagepage = $DB->get_record('local_page', [
            'id' => $itemid,
            'contextid' => \local_page\local\scope::stored_contextid($context),
        ]);
        if (!$ogimagepage || !local_page_ogimage_is_servable($ogimagepage)) {
            return false;
        }

        /*
         * ...and only to somebody who may read the page: its access level, onlyloggedin and the
         * category clauses apply to its image as to its body. The flat address names the file by a
         * guessable name, so publication state alone would hand a restricted page's image to anybody.
         */
        if (!local_page_user_can_view_page($ogimagepage)) {
            return false;
        }

        /*
         * The address the head tags hand out carries the file's content hash as one segment before
         * the name (\local_page\local\ogimage::url()), so a replaced image gets a new address and a
         * scraper's cached preview of the old one never stands in for it. The segment is a cache
         * key, not a credential, and is deliberately not compared with the file: the gates above
         * already decided who may have the image, and an old address serving the new image is fine.
         * Upstream's flat address, with no segment, keeps working; any other segment is refused.
         */
        if (count($args) > 1 || ($args && !preg_match('/^[0-9a-f]{40}$/', (string) reset($args)))) {
            return false;
        }

        // Construct the file path (ogimages are typically stored in root path).
        $filepath = '/';

        // Retrieve the Open Graph image file from storage.
        $file = $fs->get_file($context->id, 'local_page', 'ogimage', $itemid, $filepath, $filename);

        /*
         * Served inline, so only a raster whose content is the type its name says: the upload
         * accepted it by its extension alone, and an SVG saved as cover.png would otherwise go out
         * under an image type. The editor refuses one on the way in; this covers a file that got
         * into the area any other way. See \local_page\local\ogimage::is_image().
         */
        if ($file && !\local_page\local\ogimage::is_image($file)) {
            return false;
        }
    }

    // Check if file was found and is not a directory.
    if (!$file || $file->is_directory()) {
        return false;
    }

    // Close the session to prevent locking issues.
    \core\session\manager::write_close();

    // Serve the requested file to the user.
    send_stored_file($file, null, 0, $forcedownload, $options);
}
