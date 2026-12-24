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
 * Tests for the save path: the public short address it mints, the og image it stores, where it writes.
 *
 * @package    local_page
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_page;

use local_page\local\links;
use local_page\local\ogimage;
use local_page\tests\ogimage_fixture;
use local_page\tests\racing_lock_factory;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The save path mints a category page's /p/ code, once, and only while the router is configured,
 * and stores an og image only when its content is the image its name says.
 *
 * The form is submitted with moodleform::mock_submit() and saved through the renderer, the way
 * edit.php saves it. save_page() ends in redirect(), which under PHPUnit throws
 * 'redirecterrordetected' because a CLI script cannot redirect; the tests catch exactly that, which
 * is also the proof that the save reached its end.
 *
 * @package    local_page
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\local_page_renderer::class)]
final class save_page_test extends \advanced_testcase {
    /**
     * Leave no router built under this test's setting behind.
     *
     * @return void
     */
    protected function tearDown(): void {
        \core\di::reset_container();
        racing_lock_factory::reset();
        parent::tearDown();
    }

    /**
     * Declare the site's router configured or not.
     *
     * @param bool $configured Whether the router is configured
     * @return void
     */
    private function set_router(bool $configured): void {
        global $CFG;

        $CFG->routerconfigured = $configured;
        \core\di::reset_container();
    }

    /**
     * Submit the editor for a page in a context and save it, the way edit.php does.
     *
     * @param \core\context $context Context the page belongs to
     * @param int $pageid Existing page id, or 0 for a new page
     * @param string $menuname Friendly URL to submit
     * @param array $extra Further fields to submit
     * @return int The saved page's id; with an empty $menuname, the newest page's
     */
    private function save(\core\context $context, int $pageid, string $menuname, array $extra = []): int {
        global $CFG, $DB, $PAGE;
        require_once($CFG->dirroot . '/local/page/renderer.php');

        $PAGE = new \moodle_page();
        if ($context->contextlevel == CONTEXT_COURSECAT) {
            $PAGE->set_category_by_id((int) $context->instanceid);
        } else {
            $PAGE->set_context($context);
        }
        $PAGE->set_url(new \moodle_url('/local/page/edit.php'));

        \pages_edit_product_form::mock_submit([
            'id' => $pageid,
            'contextid' => \local_page\local\scope::stored_contextid($context),
            'pagename' => 'Handbook',
            'menuname' => $menuname,
            'status' => 'live',
            'onlyloggedin' => 0,
            'hidetitle' => 'no',
            'accesslevel' => '',
            'pagecontent' => ['text' => '<p>Body</p>', 'format' => FORMAT_HTML, 'itemid' => file_get_unused_draft_itemid()],
            'contenthtml' => '',
            'metadescription' => '',
            'metakeywords' => '',
            'metaauthor' => '',
            'metatitle' => '',
            'metarobots' => '',
        ] + $extra);

        try {
            $PAGE->get_renderer('local_page')->save_page(custompage::load($pageid, true), $context);
            $this->fail('save_page() ends in a redirect to the editor.');
        } catch (\moodle_exception $exception) {
            $this->assertSame('redirecterrordetected', $exception->errorcode, $exception->getMessage());
        }

        if ($menuname === '') {
            // The save named the page itself, so it is found as the row it inserted.
            return (int) $DB->get_field_sql('SELECT MAX(id) FROM {local_page}');
        }

        $params = ['menuname' => $menuname, 'contextid' => \local_page\local\scope::stored_contextid($context)];
        return (int) $DB->get_field('local_page', 'id', $params, MUST_EXIST);
    }

    /**
     * A category page is given its code at its first save, and keeps that one code when saved again.
     *
     * @return void
     */
    public function test_a_category_page_gets_its_code_at_the_first_save_and_keeps_it(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $this->set_router(true);
        $context = \core\context\coursecat::instance((int) $this->getDataGenerator()->create_category()->id);

        $pageid = $this->save($context, 0, 'handbook');
        $code = links::existing_code($pageid);
        $this->assertNotNull($code, 'The first save minted a code.');

        $this->assertSame($pageid, $this->save($context, $pageid, 'handbook'), 'The second save edits the same page.');
        $this->assertSame($code, links::existing_code($pageid), 'The same code after the second save.');
        $this->assertSame(1, $DB->count_records('shortlink', ['component' => links::COMPONENT, 'identifier' => (string) $pageid]));
    }

    /**
     * A page saved with no slug is named page-<id>, and page-<id>-2 when a page of its context holds that name.
     *
     * Nothing stops an author typing page-<id> into another page before a new page gets that id, so
     * the name the save gives goes through the same uniqueness rule as a typed one. The first save is
     * the control: with nobody holding the name the page gets page-<id> itself. The blocker is then
     * named after the id the next page will get, one above its own, and the save is asserted to have
     * got exactly that id, so the suffix is the rule at work and not a different id.
     *
     * @return void
     */
    public function test_a_page_saved_without_a_slug_gets_a_name_no_other_page_holds(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $this->set_router(false);
        $category = (int) $this->getDataGenerator()->create_category()->id;
        $context = \core\context\coursecat::instance($category);
        $slug = static fn (int $pageid): string => (string) $DB->get_field('local_page', 'menuname', ['id' => $pageid]);

        $plain = $this->save($context, 0, '');
        $this->assertSame("page-{$plain}", $slug($plain));

        $generator = $this->getDataGenerator()->get_plugin_generator('local_page');
        $blocker = (int) $generator->create_category_page($category, ['menuname' => 'blocker'])->id;
        $nextid = $blocker + 1;
        $DB->set_field('local_page', 'menuname', "page-{$nextid}", ['id' => $blocker]);

        $named = $this->save($context, 0, '');
        $this->assertSame($nextid, $named, 'Precondition: the save got the id the blocker is named after.');
        $this->assertSame("page-{$named}-2", $slug($named));
        $this->assertSame("page-{$named}", $slug($blocker), 'The page that held the name keeps it.');
    }

    /**
     * Nothing is minted without the router, nor for a site-wide page with it.
     *
     * @return void
     */
    public function test_nothing_is_minted_without_the_router_or_for_a_site_page(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $context = \core\context\coursecat::instance((int) $this->getDataGenerator()->create_category()->id);

        $this->set_router(false);
        $this->save($context, 0, 'handbook');

        $this->set_router(true);
        $this->save(\core\context\system::instance(), 0, 'welcome');

        $this->assertSame(0, $DB->count_records('shortlink', ['component' => links::COMPONENT]));
    }

    /**
     * A page saved with an og image finds its size already measured, so the first render states it.
     *
     * save_page() measures nothing itself. Two things measure the draft on the way in, into
     * core/file_imageinfo under the content hash the stored file then has: core's validation of a
     * file manager with restricted types, through file_get_all_files_in_draftarea(), which calls
     * stored_file::get_imageinfo() on every readable file; and the form's content check,
     * {@see \local_page\local\ogimage::is_image()}, through is_valid_image(). This test holds the
     * property whichever of the two provides it.
     *
     * The cache is purged first and asserted cold, so what the save leaves in it can only come from
     * the save; the expected size is the one the PNG was drawn with, never a second measurement.
     *
     * @return void
     */
    public function test_a_saved_og_image_is_already_measured(): void {
        global $USER;

        $this->resetAfterTest();
        $this->setAdminUser();
        $this->set_router(false);
        $context = \core\context\coursecat::instance((int) $this->getDataGenerator()->create_category()->id);

        $png = ogimage_fixture::png(24, 10);
        $draftitemid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string(
            [
                'contextid' => \core\context\user::instance((int) $USER->id)->id,
                'component' => 'user',
                'filearea' => 'draft',
                'itemid' => $draftitemid,
                'filepath' => '/',
                'filename' => 'cover.png',
            ],
            $png
        );

        $cache = \cache::make('core', 'file_imageinfo');
        $cache->purge();
        $this->assertFalse($cache->get(sha1($png)), 'Precondition: nothing measured this image yet.');

        $pageid = $this->save($context, 0, 'handbook', ['ogimage_filemanager' => $draftitemid]);

        $file = ogimage::stored($context, $pageid);
        $this->assertNotNull($file, 'The image was saved into the page\'s own area.');
        $this->assertSame(sha1($png), $file->get_contenthash());
        $this->assertSame(['width' => 24, 'height' => 10, 'mimetype' => 'image/png'], $cache->get(sha1($png)));
    }

    /**
     * An og image whose content is not the picture its name says stops the save, and nothing is stored.
     *
     * This is the form's content check seen from edit.php's side: save_page() writes only what
     * moodleform::get_data() hands it, and get_data() hands over nothing while validation() reports an
     * error. So no page row is written and no file reaches any og image area — which is also why the
     * save never reaches its redirect. The control submits the same fields with a real PNG under the
     * same name, and that save does reach it, so what stopped the first one was the image.
     *
     * @return void
     */
    public function test_an_og_image_that_is_not_the_picture_its_name_says_is_not_saved(): void {
        global $CFG, $DB, $PAGE, $USER;
        require_once($CFG->dirroot . '/local/page/renderer.php');

        $this->resetAfterTest();
        $this->setAdminUser();
        $this->set_router(false);
        $context = \core\context\coursecat::instance((int) $this->getDataGenerator()->create_category()->id);
        $draftitemid = ogimage_fixture::draft((int) $USER->id, ogimage_fixture::svg());

        $PAGE = new \moodle_page();
        $PAGE->set_category_by_id((int) $context->instanceid);
        $PAGE->set_url(new \moodle_url('/local/page/edit.php'));

        \pages_edit_product_form::mock_submit([
            'id' => 0,
            'contextid' => \local_page\local\scope::stored_contextid($context),
            'pagename' => 'Handbook',
            'menuname' => 'handbook',
            'status' => 'live',
            'onlyloggedin' => 0,
            'hidetitle' => 'no',
            'accesslevel' => '',
            'pagecontent' => ['text' => '<p>Body</p>', 'format' => FORMAT_HTML, 'itemid' => file_get_unused_draft_itemid()],
            'contenthtml' => '',
            'metadescription' => '',
            'metakeywords' => '',
            'metaauthor' => '',
            'metatitle' => '',
            'metarobots' => '',
            'ogimage_filemanager' => $draftitemid,
        ]);

        // No redirect: save_page() returns having written nothing.
        $PAGE->get_renderer('local_page')->save_page(custompage::load(0, true), $context);

        $this->assertSame(0, $DB->count_records('local_page', ['menuname' => 'handbook']));
        $this->assertSame(0, $DB->count_records_select('files', "component = 'local_page' AND filearea = 'ogimage'"));

        // Control: the same submission with the picture itself is saved, image included.
        $png = ogimage_fixture::png(4, 3);
        $pageid = $this->save($context, 0, 'handbook', ['ogimage_filemanager' => ogimage_fixture::draft((int) $USER->id, $png)]);
        $this->assertSame(sha1($png), ogimage::stored($context, $pageid)->get_contenthash());
    }

    /**
     * Post the editor for a page, with a draft and a body, and save it the way edit.php does.
     *
     * @param \core\context $formcontext Context the editor was opened in, which edit.php hands the save
     * @param int $pageid Existing page id, or 0 for a new page
     * @param string $menuname Friendly URL to submit
     * @param int $postedcontextid The hidden contextid as it arrives from the browser
     * @param int $draftitemid Draft area the editor posts
     * @param string $text Body the editor posts
     * @param array $extra Further fields to submit, over the defaults
     * @param custompage|null $page The page object handed to the save; the stored one by default
     * @return string The error code the save ended in: 'redirecterrordetected' when it reached its end,
     *     '' when it returned without a redirect (the form refused the post)
     */
    private function submit(
        \core\context $formcontext,
        int $pageid,
        string $menuname,
        int $postedcontextid,
        int $draftitemid,
        string $text,
        array $extra = [],
        ?custompage $page = null
    ): string {
        global $CFG, $PAGE;
        require_once($CFG->dirroot . '/local/page/renderer.php');

        $PAGE = new \moodle_page();
        if ($formcontext->contextlevel == CONTEXT_COURSECAT) {
            $PAGE->set_category_by_id((int) $formcontext->instanceid);
        } else {
            $PAGE->set_context($formcontext);
        }
        $PAGE->set_url(new \moodle_url('/local/page/edit.php'));

        \pages_edit_product_form::mock_submit($extra + [
            'id' => $pageid,
            'contextid' => $postedcontextid,
            'pagename' => 'Handbook',
            'menuname' => $menuname,
            'status' => 'live',
            'onlyloggedin' => 0,
            'hidetitle' => 'no',
            'accesslevel' => '',
            'pagecontent' => ['text' => $text, 'format' => FORMAT_HTML, 'itemid' => $draftitemid],
            'contenthtml' => '',
            'metadescription' => '',
            'metakeywords' => '',
            'metaauthor' => '',
            'metatitle' => '',
            'metarobots' => '',
        ]);

        // The save reads the draft through file_get_submitted_draft_itemid(), which looks in $_REQUEST only.
        $_REQUEST['pagecontent'] = $_POST['pagecontent'];
        try {
            $PAGE->get_renderer('local_page')->save_page($page ?? custompage::load($pageid, true), $formcontext);
            return '';
        } catch (\moodle_exception $exception) {
            return $exception->errorcode;
        } finally {
            unset($_REQUEST['pagecontent']);
        }
    }

    /**
     * A draft area holding one file, uploaded by the current user.
     *
     * @param string $filename File name
     * @return int The draft item id
     */
    private function draft_with(string $filename): int {
        global $USER;

        $draftitemid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string(
            [
                'contextid' => \core\context\user::instance((int) $USER->id)->id,
                'component' => 'user',
                'filearea' => 'draft',
                'itemid' => $draftitemid,
                'filepath' => '/',
                'filename' => $filename,
            ],
            'bytes of ' . $filename
        );

        return $draftitemid;
    }

    /**
     * The names of the files in one page's live pagecontent area.
     *
     * @param \core\context $context The page's context
     * @param int $pageid Page id
     * @return array Sorted file names
     */
    private function area_names(\core\context $context, int $pageid): array {
        $files = get_file_storage()->get_area_files($context->id, 'local_page', 'pagecontent', $pageid, 'filename', false);
        $names = array_values(array_map(static fn (\stored_file $file): string => $file->get_filename(), $files));
        sort($names);
        return $names;
    }

    /**
     * A save refused under the lock leaves the page's live files as they were; the same save accepted replaces them.
     *
     * Two refusals come after the form has validated: the slug taken by another save between the form's
     * check and the lock (the race the lock exists for), and the lock not granted in time, which says
     * nothing about the slug and has a message of its own. Both are produced by
     * {@see racing_lock_factory}, the other save's write running at the moment this save asks for the
     * lock. The draft's file replaces the page's own in the control,
     * so the refusals' unchanged area is the guard at work and not a save that never writes files.
     *
     * @return void
     */
    public function test_a_save_refused_under_the_lock_leaves_the_live_files_alone(): void {
        global $CFG, $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $this->set_router(false);
        $CFG->lock_factory = racing_lock_factory::class;
        $categoryid = (int) $this->getDataGenerator()->create_category()->id;
        $context = \core\context\coursecat::instance($categoryid);
        $contextid = \local_page\local\scope::stored_contextid($context);
        $generator = $this->getDataGenerator()->get_plugin_generator('local_page');
        $oldtext = '<p><img src="@@PLUGINFILE@@/old.png"></p>';
        $page = $generator->create_category_page($categoryid, ['menuname' => 'handbook', 'pagecontent' => $oldtext]);
        $pageid = (int) $page->id;
        get_file_storage()->create_file_from_string(
            [
                'contextid' => $context->id,
                'component' => 'local_page',
                'filearea' => 'pagecontent',
                'itemid' => $pageid,
                'filepath' => '/',
                'filename' => 'old.png',
            ],
            'bytes of old.png'
        );
        $newtext = '<p><img src="@@PLUGINFILE@@/new.png"></p>';

        // The slug lost to another save between the form's check and the lock.
        racing_lock_factory::reset(static function () use ($generator, $categoryid): void {
            $generator->create_category_page($categoryid, ['menuname' => 'handbook-2']);
        });
        $code = $this->submit($context, $pageid, 'handbook-2', $contextid, $this->draft_with('new.png'), $newtext);
        $this->assertSame('menuname_taken', $code, 'Precondition: the save lost the race.');
        $this->assertSame(['old.png'], $this->area_names($context, $pageid), 'lost race: the live area is untouched');
        $this->assertSame($oldtext, $DB->get_field('local_page', 'pagecontent', ['id' => $pageid]));
        $this->assertSame('handbook', $DB->get_field('local_page', 'menuname', ['id' => $pageid]));

        // The lock not granted in time: another save still holds it.
        racing_lock_factory::reset(null, false);
        $code = $this->submit($context, $pageid, 'handbook-3', $contextid, $this->draft_with('new.png'), $newtext);
        $this->assertSame('savebusy', $code, 'The lock was refused, and the slug is not blamed.');
        $this->assertSame(['old.png'], $this->area_names($context, $pageid), 'lock refused: the live area is untouched');

        // Control: the same save, granted the lock and a free slug, replaces the file and the text together.
        racing_lock_factory::reset();
        $code = $this->submit($context, $pageid, 'handbook-3', $contextid, $this->draft_with('new.png'), $newtext);
        $this->assertSame('redirecterrordetected', $code, 'control: the save reached its end');
        $this->assertSame(['new.png'], $this->area_names($context, $pageid), 'control: the draft replaced the area');
        $this->assertStringContainsString('new.png', $DB->get_field('local_page', 'pagecontent', ['id' => $pageid]));
    }

    /**
     * A save that waited for the lock reads the page again and refuses one moved or deleted meanwhile.
     *
     * The other writer runs at the moment this save asks for the lock ({@see racing_lock_factory}):
     * a category delete moving the page to another context, then a move to the bin. Either way the
     * row stays as the other writer left it and the old context's file area is not written. The
     * control, with no other writer, is the save that replaces the file, so the untouched area is
     * the re-read at work and not a save that never writes files.
     *
     * @return void
     */
    public function test_a_save_rereads_the_page_under_the_lock(): void {
        global $CFG, $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $this->set_router(false);
        $CFG->lock_factory = racing_lock_factory::class;
        $categoryid = (int) $this->getDataGenerator()->create_category()->id;
        $context = \core\context\coursecat::instance($categoryid);
        $contextid = \local_page\local\scope::stored_contextid($context);
        $elsewhere = \core\context\coursecat::instance((int) $this->getDataGenerator()->create_category()->id);
        $elsewhereid = \local_page\local\scope::stored_contextid($elsewhere);
        $generator = $this->getDataGenerator()->get_plugin_generator('local_page');
        $page = $generator->create_category_page($categoryid, ['menuname' => 'handbook', 'pagecontent' => '<p>Old</p>']);
        $pageid = (int) $page->id;
        $newtext = '<p><img src="@@PLUGINFILE@@/new.png"></p>';

        // Moved to another context while this save waited for the lock.
        racing_lock_factory::reset(static function () use ($DB, $pageid, $elsewhereid): void {
            $DB->set_field('local_page', 'contextid', $elsewhereid, ['id' => $pageid]);
        });
        $code = $this->submit($context, $pageid, 'handbook', $contextid, $this->draft_with('new.png'), $newtext);
        $this->assertSame('pagechangedwhilesaving', $code, 'moved: the save is refused');
        $this->assertSame($elsewhereid, (int) $DB->get_field('local_page', 'contextid', ['id' => $pageid]));
        $this->assertSame([], $this->area_names($context, $pageid), 'moved: the old context gets no files');
        $this->assertSame('<p>Old</p>', $DB->get_field('local_page', 'pagecontent', ['id' => $pageid]));

        // Moved to the bin while this save waited for the lock.
        $DB->set_field('local_page', 'contextid', $contextid, ['id' => $pageid]);
        racing_lock_factory::reset(static function () use ($DB, $pageid): void {
            $DB->set_field('local_page', 'deleted', 1, ['id' => $pageid]);
        });
        $code = $this->submit($context, $pageid, 'handbook', $contextid, $this->draft_with('new.png'), $newtext);
        $this->assertSame('pagechangedwhilesaving', $code, 'deleted: the save is refused');
        $this->assertSame([], $this->area_names($context, $pageid), 'deleted: no files are written');
        $DB->set_field('local_page', 'deleted', 0, ['id' => $pageid]);

        // Control: nobody else writes, and the same save replaces the file and the text.
        racing_lock_factory::reset();
        $code = $this->submit($context, $pageid, 'handbook', $contextid, $this->draft_with('new.png'), $newtext);
        $this->assertSame('redirecterrordetected', $code, 'control: the save reached its end');
        $this->assertSame(['new.png'], $this->area_names($context, $pageid), 'control: the draft replaced the area');
    }

    /**
     * A new page is created in the context the form was opened for, never in the contextid the browser posts.
     *
     * Two actors: an administrator, who may write in both categories, so only the rule keeps the page
     * out of the posted one; and a manager of the form's category alone. Either save may end in the
     * form's category or in a refusal, never in the other category. The control posts the form's own
     * context and creates the page there, so the absence in the posted category is not a save that
     * writes nowhere.
     *
     * @return void
     */
    public function test_a_new_page_is_created_in_the_forms_context_not_the_posted_one(): void {
        global $DB;

        $this->resetAfterTest();
        $this->set_router(false);
        $formcontext = \core\context\coursecat::instance((int) $this->getDataGenerator()->create_category()->id);
        $posted = \core\context\coursecat::instance((int) $this->getDataGenerator()->create_category()->id);
        $formcontextid = \local_page\local\scope::stored_contextid($formcontext);
        $postedid = \local_page\local\scope::stored_contextid($posted);

        $manager = $this->getDataGenerator()->create_user();
        $roleid = $this->getDataGenerator()->create_role();
        $this->getDataGenerator()->create_role_capability(
            $roleid,
            ['local/page:managecategorypages' => 'allow'],
            $formcontext
        );
        role_assign($roleid, $manager->id, $formcontext->id);
        accesslib_clear_all_caches_for_unit_testing();

        foreach (['administrator' => get_admin(), 'category manager' => $manager] as $who => $user) {
            $this->setUser($user);
            $menuname = 'tampered-' . (int) $user->id;
            $this->submit($formcontext, 0, $menuname, $postedid, file_get_unused_draft_itemid(), '<p>Body</p>');

            $this->assertSame(
                0,
                $DB->count_records('local_page', ['menuname' => $menuname, 'contextid' => $postedid]),
                "{$who}: nothing is created in the posted context"
            );
            $this->assertSame(
                $DB->count_records('local_page', ['menuname' => $menuname]),
                $DB->count_records('local_page', ['menuname' => $menuname, 'contextid' => $formcontextid]),
                "{$who}: whatever was created is in the form's context"
            );
        }

        // Control: the administrator's save, posting the form's own context, creates the page there.
        $this->setAdminUser();
        $code = $this->submit($formcontext, 0, 'honest', $formcontextid, file_get_unused_draft_itemid(), '<p>Body</p>');
        $this->assertSame('redirecterrordetected', $code, 'control: the save reached its end');
        $this->assertSame(1, $DB->count_records('local_page', ['menuname' => 'honest', 'contextid' => $formcontextid]));
    }

    /**
     * A category page holding old.png, and the text and draft of a save that replaces it with new.png.
     *
     * @return array The category's context, the page id and the stored text
     */
    private function page_with_old_file(): array {
        $categoryid = (int) $this->getDataGenerator()->create_category()->id;
        $context = \core\context\coursecat::instance($categoryid);
        $oldtext = '<p><img src="@@PLUGINFILE@@/old.png"></p>';
        $generator = $this->getDataGenerator()->get_plugin_generator('local_page');
        $page = $generator->create_category_page($categoryid, ['menuname' => 'handbook', 'pagecontent' => $oldtext]);
        get_file_storage()->create_file_from_string(
            [
                'contextid' => $context->id,
                'component' => 'local_page',
                'filearea' => 'pagecontent',
                'itemid' => (int) $page->id,
                'filepath' => '/',
                'filename' => 'old.png',
            ],
            'bytes of old.png'
        );

        return [$context, (int) $page->id, $oldtext];
    }

    /**
     * A row the database refuses to write leaves the page's live files as they were.
     *
     * The page object handed to the save throws in place of the UPDATE. The control is the same save
     * with the real one, which replaces the file and the text together.
     *
     * @return void
     */
    public function test_a_row_the_database_refuses_leaves_the_live_files_alone(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $this->set_router(false);
        [$context, $pageid, $oldtext] = $this->page_with_old_file();
        $contextid = \local_page\local\scope::stored_contextid($context);
        $newtext = '<p><img src="@@PLUGINFILE@@/new.png"></p>';
        $refusing = new class ($DB->get_record('local_page', ['id' => $pageid])) extends custompage {
            /**
             * The database's refusal.
             *
             * @param \stdClass $data The row
             * @return int|bool Never returns
             */
            public function update(\stdClass $data) {
                throw new \dml_write_exception('value too long');
            }
        };

        $code = $this->submit($context, $pageid, 'handbook', $contextid, $this->draft_with('new.png'), $newtext, [], $refusing);
        $this->assertSame('dmlwriteexception', $code, 'Precondition: the row was refused.');
        $this->assertSame(['old.png'], $this->area_names($context, $pageid), 'refused: the live area is untouched');
        $this->assertSame($oldtext, $DB->get_field('local_page', 'pagecontent', ['id' => $pageid]));

        $code = $this->submit($context, $pageid, 'handbook', $contextid, $this->draft_with('new.png'), $newtext);
        $this->assertSame('redirecterrordetected', $code, 'control: the save reached its end');
        $this->assertSame(['new.png'], $this->area_names($context, $pageid), 'control: the draft replaced the area');
        $this->assertSame($newtext, $DB->get_field('local_page', 'pagecontent', ['id' => $pageid]));
    }

    /**
     * An access level list its column cannot hold is refused by the form, before anything is written.
     *
     * Every capability of the list exists and one entry is positive, so the length is the only thing
     * wrong with it; the control is the list without its last entry.
     *
     * @return void
     */
    public function test_an_access_level_longer_than_its_column_is_refused_by_the_form(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $this->set_router(false);
        [$context, $pageid] = $this->page_with_old_file();
        $contextid = \local_page\local\scope::stored_contextid($context);
        $newtext = '<p><img src="@@PLUGINFILE@@/new.png"></p>';
        $short = 'moodle/category:viewhiddencategories, moodle/course:viewhiddencourses';
        $long = $short . ', !local/page:managecategorypages';
        $this->assertGreaterThan(100, strlen($long));

        $draft = $this->draft_with('new.png');
        $code = $this->submit($context, $pageid, 'handbook', $contextid, $draft, $newtext, ['accesslevel' => $long]);
        $this->assertSame('', $code, 'The form refused the post.');
        $this->assertSame(['old.png'], $this->area_names($context, $pageid));

        $draft = $this->draft_with('new.png');
        $code = $this->submit($context, $pageid, 'handbook', $contextid, $draft, $newtext, ['accesslevel' => $short]);
        $this->assertSame('redirecterrordetected', $code, 'control: the save reached its end');
        $this->assertSame($short, $DB->get_field('local_page', 'accesslevel', ['id' => $pageid]));
    }

    /**
     * An image embedded in a new page is stored under the page's id, with the text naming its placeholder.
     *
     * @return void
     */
    public function test_a_new_page_stores_its_text_with_placeholders(): void {
        global $CFG, $DB, $USER;

        $this->resetAfterTest();
        $this->setAdminUser();
        $this->set_router(false);
        $context = \core\context\system::instance();
        $draftitemid = $this->draft_with('new.png');
        $usercontextid = \core\context\user::instance((int) $USER->id)->id;
        $text = '<p><img src="' . $CFG->wwwroot . "/draftfile.php/{$usercontextid}/user/draft/{$draftitemid}/new.png" . '"></p>';

        $this->assertSame('redirecterrordetected', $this->submit($context, 0, 'about', 0, $draftitemid, $text));

        $row = $DB->get_record('local_page', ['menuname' => 'about'], '*', MUST_EXIST);
        $this->assertSame('<p><img src="@@PLUGINFILE@@/new.png"></p>', $row->pagecontent);
        $this->assertSame(['new.png'], $this->area_names($context, (int) $row->id));
    }

    /**
     * A category move that waited for a new page's save carries the page with its files.
     *
     * The move runs the moment the save releases the lock. Files the save wrote after that would be
     * left in the old context, which core deletes. The og image is asserted beside the embedded file:
     * both are written by the same save. The precondition is that the page itself moved.
     *
     * @return void
     */
    public function test_a_save_writes_its_files_before_it_releases_the_lock(): void {
        global $CFG, $DB, $USER;

        $this->resetAfterTest();
        $this->setAdminUser();
        $this->set_router(false);
        $CFG->lock_factory = racing_lock_factory::class;
        $category = (int) $this->getDataGenerator()->create_category()->id;
        $target = (int) $this->getDataGenerator()->create_category()->id;
        $context = \core\context\coursecat::instance($category);
        $newcontext = \core\context\coursecat::instance($target);
        $ogdraft = ogimage_fixture::draft((int) $USER->id, ogimage_fixture::png(4, 3));

        racing_lock_factory::reset(null, true, static function () use ($category, $target): void {
            \local_page\local\lifecycle::category_moved($category, $target);
        });
        $text = '<p><img src="@@PLUGINFILE@@/new.png"></p>';
        $draft = $this->draft_with('new.png');
        $code = $this->submit($context, 0, 'handbook', 0, $draft, $text, ['ogimage_filemanager' => $ogdraft]);
        $this->assertSame('redirecterrordetected', $code);

        $row = $DB->get_record('local_page', ['menuname' => 'handbook'], '*', MUST_EXIST);
        $this->assertSame((int) $newcontext->id, (int) $row->contextid, 'Precondition: the page was moved.');
        $this->assertSame(['new.png'], $this->area_names($newcontext, (int) $row->id));
        $this->assertSame([], $this->area_names($context, (int) $row->id));
        $this->assertNotNull(ogimage::stored($newcontext, (int) $row->id), 'The og image moved too.');
    }

    /**
     * A file only the page's head HTML names survives a save, whether or not the form shows that field.
     *
     * With the setting on the field is posted; with it off the stored value still names the file. The
     * control file, named by nothing, is removed by both saves.
     *
     * @return void
     */
    public function test_a_file_the_head_html_names_survives_a_save(): void {
        global $CFG, $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $this->set_router(false);
        $context = \core\context\system::instance();
        $pageid = (int) $this->getDataGenerator()->get_plugin_generator('local_page')->create_page(['menuname' => 'about'])->id;
        $address = $CFG->wwwroot . "/pluginfile.php/{$context->id}/local_page/pagecontent/{$pageid}/custom.css";
        $meta = '<link rel="stylesheet" href="' . $address . '">';

        foreach (['on' => ['meta' => $meta], 'off' => []] as $setting => $extra) {
            set_config('additionalhead', $setting === 'on' ? 1 : 0, 'local_page');
            $draftitemid = $this->draft_with('custom.css');
            $this->add_to_draft($draftitemid, 'unused.css');
            $this->assertSame(
                'redirecterrordetected',
                $this->submit($context, $pageid, 'about', 0, $draftitemid, '<p>Body</p>', $extra)
            );
            $this->assertSame($meta, $DB->get_field('local_page', 'meta', ['id' => $pageid]), $setting);
            $this->assertSame(['custom.css'], $this->area_names($context, $pageid), "setting {$setting}");
        }
    }

    /**
     * Add one more file to a draft area of the current user.
     *
     * @param int $draftitemid The draft item id
     * @param string $filename File name
     * @return void
     */
    private function add_to_draft(int $draftitemid, string $filename): void {
        global $USER;

        get_file_storage()->create_file_from_string(
            [
                'contextid' => \core\context\user::instance((int) $USER->id)->id,
                'component' => 'user',
                'filearea' => 'draft',
                'itemid' => $draftitemid,
                'filepath' => '/',
                'filename' => $filename,
            ],
            'bytes of ' . $filename
        );
    }
}
