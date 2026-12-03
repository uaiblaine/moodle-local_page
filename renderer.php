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
 * Local Pages Renderer
 *
 * @package     local_page
 * @author      Marcin Czaja RoseaThemes
 * @copyright   2025 Marcin Czaja RoseaThemes
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die;

require_once($CFG->dirroot . '/local/page/forms/edit.php');

// Temporary fix: manually include output classes until cache is cleared.
require_once($CFG->dirroot . '/local/page/classes/output/page_card.php');
require_once($CFG->dirroot . '/local/page/classes/output/pages_list.php');
require_once($CFG->dirroot . '/local/page/classes/output/page_content.php');

use local_page\output\page_card;
use local_page\output\pages_list;
use local_page\output\page_content;

/**
 *
 * Class local_page_renderer
 *
 * @copyright   2025 Marcin Czaja RoseaThemes
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class local_page_renderer extends plugin_renderer_base {
    /**
     * @var array
     */
    public $errorfields = [];

    /**
     * Render a page card using the Output API
     *
     * @param page_card $pagecard Page card output object
     * @return string The rendered HTML
     */
    public function render_page_card(page_card $pagecard): string {
        return $this->render_from_template('local_page/page_card', $pagecard->export_for_template($this));
    }

    /**
     * Render pages list using the Output API
     *
     * @param pages_list $pageslist Pages list output object
     * @return string The rendered HTML
     */
    public function render_pages_list(pages_list $pageslist): string {
        return $this->render_from_template('local_page/pages_list', $pageslist->export_for_template($this));
    }

    /**
     * Render page content using the Output API
     *
     * @param page_content $pagecontent Page content output object
     * @return string The rendered HTML
     */
    public function render_page_content(page_content $pagecontent): string {
        return $this->render_from_template('local_page/page_content', $pagecontent->export_for_template($this));
    }

    /**
     * Get the submenu item
     *
     * This function generates the HTML for displaying a single page card in the pages list.
     * Each card shows the page status (live/draft/archived), title, edit button, URLs,
     * and action buttons for viewing and deleting the page.
     *
     * @param int $parent The ID of the page
     * @param string $name The name/title of the page
     * @param string $status The current status of the page (live, draft, archived)
     * @param int $pagedate The timestamp when the page becomes active
     * @param int $enddate The timestamp when the page expires
     * @param string|null $menuname Optional menu name for clean URLs
     * @return string The generated HTML for the page card
     */
    public function get_allpages($parent, $name, $status, $pagedate, $enddate, $menuname = null): string {
        $pagecard = new page_card($parent, $name, $status, $pagedate, $enddate, $menuname);
        return $this->render_page_card($pagecard);
    }

    /**
     *
     * List the pages for the user to view
     *
     * The listing is per context: the site-wide screen shows the pages stored with contextid 0 and
     * a category's screen shows that category's. The parameter carries a context object rather
     * than the stored value so that callers cannot get the 0-means-system convention wrong; see
     * {@see \local_page\local\scope}.
     *
     * @param \core\context $context Context whose pages are listed
     * @return string
     */
    public function list_pages(\core\context $context) {
        global $DB;

        // Get all non-deleted pages of this context, ordered by name.
        $records = $DB->get_records_sql(
            "SELECT id, pagename, pagedata, status, menuname, pagedate, enddate
             FROM {local_page}
             WHERE deleted = 0 AND contextid = :contextid
             ORDER BY pagename",
            ['contextid' => \local_page\local\scope::stored_contextid($context)]
        );

        $pageslist = new pages_list($records, $context);
        return $this->render_pages_list($pageslist);
    }

    /**
     *
     * Show the page based on users rights
     *
     * @param mixed $page
     * @return mixed
     */
    public function showpage($page) {
        global $CFG;
        require_once($CFG->dirroot . '/local/page/lib.php');

        if (!local_page_user_can_view_page($page)) {
            // Return a no access message if the user does not have permission.
            $noaccessmsg = get_string('noaccess', 'local_page');
            $pagecontentobj = new page_content(false, '', $noaccessmsg);
            return $this->render_page_content($pagecontentobj);
        }

        $form = '';

        /*
         * A site-wide page keeps upstream's trusted, uncleaned rendering; a category page goes
         * through core's trusttext rules. See local_page_render_content(), which a test can reach
         * without a renderer.
         */
        $iscategory = \local_page\local\scope::is_category($page);
        $pagecontent = local_page_render_content($page, $this->placeholders($page, (string) $page->pagecontent));
        // Add content HTML if available (raw HTML content). Avoid PHP empty() — it treats "0" as empty.
        $contenthtml = '';
        if ($page->contenthtml !== null && $page->contenthtml !== '') {
            $contenthtml = $this->placeholders($page, (string) $page->contenthtml);
            /*
             * In a category the raw block is not raw: it goes through the same call as the editor
             * content, so it is cleaned on the same terms and filtered as well. A site-wide page
             * keeps the concatenation upstream wrote, which is what every existing page relies on.
             */
            if ($iscategory) {
                $contenthtml = local_page_render_content($page, (string) $contenthtml);
            }
        }
        // Replace placeholders in the page content with the actual form content.
        $content = str_replace(["#form#", "{form}"], [$form, $form], $pagecontent);
        // Combine regular content with raw HTML content.
        $finalcontent = $content . $contenthtml;
        $pagecontentobj = new page_content(true, $finalcontent);
        return $this->render_page_content($pagecontentobj);
    }

    /**
     * One stored HTML field of a page with the reader's placeholders substituted where the page allows it.
     *
     * Never on a category page. The substitution runs before the text is cleaned, because the cleaner
     * percent-encodes the braces of a placeholder inside an attribute, so the reader's own values
     * would land in whatever the author wrote around them: an image whose address carries {email}
     * sends every reader's address to the author's server with no script at all. A category page's
     * author holds local/page:managecategorypages, which carries no RISK_XSS, and is not trusted
     * with that. A site-wide page's author holds local/page:addpages (RISK_XSS), who could take the
     * same values with a script anyway, so those pages keep the feature.
     *
     * @param object $page Row from {local_page} (stdClass) or {@see \local_page\custompage}
     * @param string $text The field's stored text
     * @return string The text, substituted for a site-wide page and untouched for a category page
     * @throws \dml_missing_record_exception When the row's stored context id names no context
     */
    private function placeholders(object $page, string $text): string {
        if (\local_page\local\scope::is_category($page)) {
            return $text;
        }

        return $this->adduserdata($text);
    }

    /**
     * Replaces user data placeholders in content with actual user information
     *
     * Only an explicit allow-list of placeholders is supported (e.g. {firstname}, {email});
     * Logged-out and guest sessions use {@see guest_user()} (configured via $CFG->siteguest), never a hard-coded user id.
     * The text is read once, so a value that itself spells a placeholder is written as it is.
     *
     * @param string $data The content containing user data placeholders
     * @return string The content with placeholders replaced with actual user data
     */
    public function adduserdata($data) {
        global $USER;

        $allowedfields = ['firstname', 'lastname', 'email', 'username', 'idnumber', 'city', 'country'];

        if (isloggedin() && !isguestuser()) {
            $usr = $USER;
        } else {
            $usr = guest_user();
            if (!$usr) {
                return $data;
            }
        }

        $replacements = [];
        foreach ($allowedfields as $key) {
            if (!isset($usr->$key) || !is_scalar($usr->$key)) {
                continue;
            }
            $replacements['{' . $key . '}'] = s($usr->$key);
        }
        $replacements['{fullname}'] = s(fullname($usr));

        return strtr((string) $data, $replacements);
    }

    /**
     *
     * Save the page to the database and redirect the user
     *
     * @param bool $page
     * @param \core\context|null $context Context the editor is working in; the system context by default
     */
    public function save_page($page = false, ?\core\context $context = null) {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/local/page/lib.php');
        $formcontext = $context ?? context_system::instance();
        $mform = new pages_edit_product_form($page, $formcontext);
        if ($mform->is_cancelled()) {
            // Back to the listing of the context being edited: the site-wide listing refuses a
            // category author.
            redirect(local_page_list_url($formcontext));
        } else if ($data = $mform->get_data()) {
            require_once($CFG->libdir . '/formslib.php');

            /*
             * Re-check before anything is written: the id travels in a hidden field and the row may
             * have been deleted since the form was rendered. The id written below comes from the
             * returned row, never from the post. The context is never the posted one either: an
             * existing page is written in its stored row's context (local_page_save_target_context()),
             * and a new page in the context this form was built for, which edit.php derived from
             * its own URL and checked the capability in. The form carries no context field: a posted
             * contextid is ignored, since honouring it would create a page in a category the form
             * never named.
             */
            $formcontextid = \local_page\local\scope::stored_contextid($formcontext);
            $editable = local_page_require_editable_page((int) $data->id, $formcontextid);
            $writecontext = local_page_save_target_context($editable, $formcontextid);
            $iscategory = $writecontext->contextlevel == CONTEXT_COURSECAT;
            $itemid = (int) ($editable->id ?? 0);

            $draftitemid = file_get_submitted_draft_itemid('pagecontent');
            $pagecontenttext = '';
            if (isset($data->pagecontent) && is_array($data->pagecontent) && array_key_exists('text', $data->pagecontent)) {
                $pagecontenttext = $data->pagecontent['text'];
            }

            // The draft still holds every file the author removed from the text; drop those before
            // the save makes the page's area equal to the draft. See \local_page\local\files.
            \local_page\local\files::prune_draft(
                $draftitemid,
                (string) $pagecontenttext,
                (string) ($data->contenthtml ?? ''),
                $itemid
            );

            /*
             * Where the embedded files live: see pages_edit_product_form::pagecontent_itemid(). A
             * new page has no id yet, so its text is stored raw and rewritten right after the
             * insert, below. An existing page's files are written inside the lock, below.
             */
            $newpage = $itemid <= 0;

            $data->pagedata = '';

            $recordpage = new stdClass();
            $recordpage->id = $editable === null ? 0 : (int) $editable->id;
            $recordpage->pagename = $data->pagename;
            /*
             * A category page never stores head HTML (see local_page_head_html()). The form omits
             * the field under the same two conditions, so $data->meta is not even set for one.
             */
            if (!$iscategory && get_config('local_page', 'additionalhead')) {
                $recordpage->meta = $data->meta;
            }
            $recordpage->menuname = strtolower(trim((string) $data->menuname));
            $recordpage->accesslevel = $data->accesslevel;
            $recordpage->pagedate = $data->pagedate;
            $recordpage->enddate = $data->enddate;
            $recordpage->status = $data->status;
            $recordpage->metadescription = $data->metadescription;
            $recordpage->metakeywords = $data->metakeywords;
            $recordpage->metaauthor = $data->metaauthor;
            $recordpage->metatitle = $data->metatitle;
            $recordpage->metarobots = $data->metarobots;
            $recordpage->onlyloggedin = $data->onlyloggedin;
            $recordpage->hidetitle = $data->hidetitle;
            $recordpage->contenthtml = $data->contenthtml;

            $recordpage->pagecontent = $pagecontenttext;

            // The context the page belongs to, in the stored convention (0 is the system scope).
            $recordpage->contextid = \local_page\local\scope::stored_contextid($writecontext);
            $recordpage->categoryid = $iscategory ? (int) $writecontext->instanceid : null;

            /*
             * Whether this author may store unclean HTML here, recorded on every save. Only a
             * category page reads it back, in the viewer and the editor.
             */
            $recordpage->contenttrust = local_page_content_trust($writecontext);

            // The form only freezes the publish field; this is what enforces it. See local_page_apply_publish_gate().
            $recordpage = local_page_apply_publish_gate($recordpage, $writecontext);

            /*
             * The uniqueness of a friendly URL is decided by a read followed by a write, so two
             * editors saving the same slug at the same moment would both pass the form's check and
             * both store it. Serialise the whole write on one named lock and re-read inside it.
             * A lock we cannot take within the timeout means another save is in flight, which is
             * the same situation as losing the race, so it is reported the same way.
             */
            $lockfactory = \core\lock\lock_config::get_lock_factory('local_page');
            $lock = $lockfactory->get_lock('menuname', 10);
            if (!$lock) {
                throw new \moodle_exception('menuname_taken', 'local_page');
            }

            try {
                /*
                 * The row and its context were read before the lock. A category delete that moves
                 * pages to the parent ({@see \local_page\local\lifecycle::category_moved()}) writes
                 * under this same lock, so a save that waited for it would otherwise put the page back
                 * in the context it just left and write its files there. Read the row again: still
                 * live, still where the capability was asked. A move to the bin takes no lock; one
                 * made before this point is refused here, one made after it keeps the row deleted,
                 * since the save writes no deleted flag.
                 */
                if (!$newpage) {
                    $current = $DB->get_record('local_page', ['id' => $itemid, 'deleted' => 0], 'id, contextid');
                    if (!$current || (int) $current->contextid !== (int) $recordpage->contextid) {
                        throw new \moodle_exception('pagechangedwhilesaving', 'local_page');
                    }
                }

                if (
                    $recordpage->menuname !== ''
                    && \local_page\local\slug::is_taken(
                        $recordpage->menuname,
                        (int) $recordpage->id,
                        (int) $recordpage->contextid
                    )
                ) {
                    throw new \moodle_exception('menuname_taken', 'local_page');
                }

                /*
                 * Only now, with the lock held and the slug re-checked: the save makes the live area
                 * equal to the draft, so a save refused above must not have touched it, or the page
                 * would keep its old text over files that text no longer finds.
                 */
                if (!$newpage) {
                    $recordpage->pagecontent = file_save_draft_area_files(
                        $draftitemid,
                        $writecontext->id,
                        'local_page',
                        'pagecontent',
                        $itemid,
                        ['subdirs' => true],
                        $pagecontenttext
                    );
                }

                $result = $page->update($recordpage);

                /*
                 * A page saved with no slug would be reachable only by id, so it is named
                 * page-<id> now, the name slug::normalise_all() gives such a row at upgrade. An
                 * author may already have typed that name into another live page of the context,
                 * so it goes through the same uniqueness rule as every other slug.
                 */
                if ($result && $result > 0 && $recordpage->menuname === '') {
                    $autoslug = \local_page\local\slug::unique_in_context(
                        'page-' . (int) $result,
                        (int) $result,
                        (int) $recordpage->contextid
                    );
                    $DB->set_field('local_page', 'menuname', $autoslug, ['id' => (int) $result]);
                }
            } finally {
                $lock->release();
            }

            if ($result && $result > 0 && $newpage) {
                /*
                 * The itemid of a page's files is its own id, which exists only now. Save
                 * the draft area under it and store the rewritten text over the raw one, so the
                 * @@PLUGINFILE@@ placeholders point at the area the files actually landed in.
                 */
                $rewritten = file_save_draft_area_files(
                    $draftitemid,
                    $writecontext->id,
                    'local_page',
                    'pagecontent',
                    (int) $result,
                    ['subdirs' => true],
                    $pagecontenttext
                );
                $DB->set_field('local_page', 'pagecontent', $rewritten, ['id' => (int) $result]);
            }

            if ($result && $result > 0) {
                $options = local_page_ogimage_filemanager_options();
                if (isset($data->ogimage_filemanager)) {
                    file_postupdate_standard_filemanager(
                        $data,
                        'ogimage',
                        $options,
                        $writecontext,
                        'local_page',
                        'ogimage',
                        $result
                    );
                }

                /*
                 * A category page gets its public short address the first time it is saved, so an
                 * author has something to share from then on. This is the one place codes are
                 * minted — never on a GET — and share() is idempotent: an existing code is reused.
                 * Only while the router is configured, because without it core would spell the code
                 * under /r.php/, a longer address than the page's own.
                 */
                if ($iscategory && \local_page\local\links::routing_enabled()) {
                    \local_page\local\links::share($DB->get_record('local_page', ['id' => (int) $result], '*', MUST_EXIST));
                }
                redirect(new moodle_url($CFG->wwwroot . '/local/page/edit.php', ['id' => $result]));
            }
        }
    }

    /**
     *
     * Show the page information to edit
     *
     * @param bool $page
     * @param \core\context|null $context Context the editor is working in; the system context by default
     */
    public function edit_page($page = false, ?\core\context $context = null) {
        $editcontext = $context ?? context_system::instance();
        $mform = new pages_edit_product_form($page, $editcontext);
        $forform = new stdClass();
        /*
         * Both HTML fields come back through local_page_editable_content(), which is core's
         * trusttext_pre_edit() rule: a category page written by a trusted author is cleaned before
         * an untrusted one may see — and re-save — it. A site-wide page is handed back unchanged,
         * as upstream has it.
         */
        $forform->pagecontent['text'] = local_page_editable_content($page, 'pagecontent', $editcontext);
        $forform->pagename = $page->pagename;
        $forform->meta = $page->meta;
        $forform->accesslevel = $page->accesslevel;
        $forform->menuname = $page->menuname;
        $forform->status = $page->status;
        $forform->metadescription = $page->metadescription;
        $forform->metakeywords = $page->metakeywords;
        $forform->metaauthor = $page->metaauthor;
        $forform->metatitle = $page->metatitle;
        $forform->metarobots = $page->metarobots;
        $forform->id = $page->id;
        // The hidden transport carries the stored convention, which is what the save path re-checks.
        $forform->contextid = \local_page\local\scope::stored_contextid($editcontext);
        $forform->pagedate = $page->pagedate;
        $forform->enddate = $page->enddate;
        $forform->onlyloggedin = $page->onlyloggedin;
        $forform->hidetitle = $page->hidetitle;
        $forform->contenthtml = local_page_editable_content($page, 'contenthtml', $editcontext);
        $mform->set_data($forform);
        $mform->display();
    }
}
