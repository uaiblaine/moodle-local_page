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
 * Tests for the recycle bin.
 *
 * @package    local_page
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_page\local;

use local_page\tests\racing_lock_factory;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Deleting, restoring and permanently deleting a page, and the retention.
 *
 * Each refusal is paired with a control that the same call acts on a page it may act on, so a
 * method that had stopped doing anything would not pass the refusals.
 *
 * @package    local_page
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(bin::class)]
#[CoversClass(\local_page\task\purge_deleted_pages::class)]
#[CoversClass(\local_page\event\page_deleted::class)]
#[CoversClass(\local_page\event\page_restored::class)]
#[CoversClass(\local_page\event\page_purged::class)]
final class bin_test extends \advanced_testcase {
    /**
     * Forget what another process was to do.
     *
     * @return void
     */
    protected function tearDown(): void {
        racing_lock_factory::reset();
        parent::tearDown();
    }

    /**
     * The plugin's own data generator.
     *
     * @return \local_page_generator
     */
    private function pages(): \local_page_generator {
        return $this->getDataGenerator()->get_plugin_generator('local_page');
    }

    /**
     * A course category's context.
     *
     * @return \core\context\coursecat
     */
    private function category_context(): \core\context\coursecat {
        return \core\context\coursecat::instance((int) $this->getDataGenerator()->create_category()->id);
    }

    /**
     * A page in a context, with one file in each of its areas and a public short code.
     *
     * @param \core\context $context Context the page belongs to
     * @param array $record Fields to set
     * @return int Page id
     */
    private function page_with_files(\core\context $context, array $record = []): int {
        if ($context->contextlevel == CONTEXT_COURSECAT) {
            $page = $this->pages()->create_category_page((int) $context->instanceid, $record);
        } else {
            $page = $this->pages()->create_page($record);
        }
        $pageid = (int) $page->id;

        $fs = get_file_storage();
        foreach (['pagecontent', 'ogimage'] as $filearea) {
            $fs->create_file_from_string([
                'contextid' => $context->id,
                'component' => 'local_page',
                'filearea' => $filearea,
                'itemid' => $pageid,
                'filepath' => '/',
                'filename' => $filearea . '.png',
            ], 'bytes');
        }
        $this->seed_code($pageid);

        return $pageid;
    }

    /**
     * Give a page a public short code, as links::share() would, without building a router.
     *
     * @param int $pageid Page id
     * @return void
     */
    private function seed_code(int $pageid): void {
        global $DB;

        $DB->insert_record('shortlink', [
            'shortcode' => random_string(12),
            'userid' => 0,
            'component' => links::COMPONENT,
            'linktype' => links::LINKTYPE,
            'identifier' => (string) $pageid,
        ]);
    }

    /**
     * How many files a page holds across both areas.
     *
     * @param \core\context $context The page's context
     * @param int $pageid Page id
     * @return int
     */
    private function file_count(\core\context $context, int $pageid): int {
        $fs = get_file_storage();
        $count = 0;
        foreach (['pagecontent', 'ogimage'] as $filearea) {
            $count += count($fs->get_area_files($context->id, 'local_page', $filearea, $pageid, 'id', false));
        }
        return $count;
    }

    /**
     * The stored row of a page, or false once it is gone.
     *
     * @param int $pageid Page id
     * @return \stdClass|false
     */
    private function row(int $pageid) {
        global $DB;

        return $DB->get_record('local_page', ['id' => $pageid]);
    }

    /**
     * Deleting moves a page to the bin: flag, time, released slug; files and short code stay.
     *
     * @return void
     */
    public function test_delete_moves_a_page_to_the_bin_and_keeps_its_files_and_code(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $context = $this->category_context();
        $pageid = $this->page_with_files($context, ['menuname' => 'contact']);

        $sink = $this->redirectEvents();
        $before = time();
        $this->assertTrue(bin::delete($pageid, $context));
        $events = $sink->get_events();
        $sink->close();

        $row = $this->row($pageid);
        $this->assertSame(1, (int) $row->deleted);
        $this->assertGreaterThanOrEqual($before, (int) $row->timedeleted);
        $this->assertSame('contact-deleted-' . $pageid, $row->menuname);
        $this->assertSame(2, $this->file_count($context, $pageid));
        $this->assertTrue($DB->record_exists('shortlink', ['component' => 'local_page', 'identifier' => (string) $pageid]));
        $this->assertSame(1, bin::count($context));

        $this->assertCount(1, $events);
        $this->assertInstanceOf(\local_page\event\page_deleted::class, $events[0]);
        $this->assertSame($pageid, (int) $events[0]->objectid);
        $this->assertSame((int) $context->id, (int) $events[0]->contextid);
    }

    /**
     * Deleting refuses a page of another context and a page already in the bin.
     *
     * @return void
     */
    public function test_delete_acts_only_on_a_live_page_of_its_context(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $system = \context_system::instance();
        $context = $this->category_context();
        $sitepage = $this->page_with_files($system);
        $categorypage = $this->page_with_files($context);

        $this->assertFalse(bin::delete($sitepage, $context), 'a site page through a category');
        $this->assertFalse(bin::delete($categorypage, $system), 'a category page through the site');
        $this->assertSame(0, (int) $this->row($sitepage)->deleted);
        $this->assertSame(0, (int) $this->row($categorypage)->deleted);

        // Control: each through its own context.
        $this->assertTrue(bin::delete($sitepage, $system));
        $this->assertTrue(bin::delete($categorypage, $context));

        $timedeleted = (int) $this->row($categorypage)->timedeleted;
        $this->assertFalse(bin::delete($categorypage, $context), 'already in the bin');
        $this->assertSame($timedeleted, (int) $this->row($categorypage)->timedeleted);
    }

    /**
     * Restoring gives a page back its slug, its files and its short code.
     *
     * @return void
     */
    public function test_restore_gives_back_the_old_slug(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $context = $this->category_context();
        $pageid = $this->page_with_files($context, ['menuname' => 'contact', 'pagename' => 'Contact']);
        bin::delete($pageid, $context);

        $sink = $this->redirectEvents();
        $restored = bin::restore($pageid, $context);
        $events = $sink->get_events();
        $sink->close();

        $this->assertSame('contact', $restored->menuname);
        $this->assertFalse($restored->renamed);
        $this->assertSame('Contact', $restored->name);

        $row = $this->row($pageid);
        $this->assertSame(0, (int) $row->deleted);
        $this->assertSame(0, (int) $row->timedeleted);
        $this->assertSame('contact', $row->menuname);
        $this->assertSame(2, $this->file_count($context, $pageid));
        $this->assertTrue($DB->record_exists('shortlink', ['component' => 'local_page', 'identifier' => (string) $pageid]));

        $this->assertCount(1, $events);
        $this->assertInstanceOf(\local_page\event\page_restored::class, $events[0]);
        $this->assertSame($pageid, (int) $events[0]->objectid);
    }

    /**
     * A slug another live page took meanwhile stays with that page; the restored one gains its id.
     *
     * @return void
     */
    public function test_restore_leaves_a_taken_slug_to_the_page_that_took_it(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $context = $this->category_context();
        $pageid = $this->page_with_files($context, ['menuname' => 'contact']);
        bin::delete($pageid, $context);
        $successor = $this->page_with_files($context, ['menuname' => 'contact']);

        $restored = bin::restore($pageid, $context);

        $this->assertTrue($restored->renamed);
        $this->assertSame('contact-' . $pageid, $restored->menuname);
        $this->assertSame('contact-' . $pageid, $this->row($pageid)->menuname);
        $this->assertSame('contact', $this->row($successor)->menuname);
    }

    /**
     * Restoring refuses a page of another context and a live page.
     *
     * @return void
     */
    public function test_restore_acts_only_on_a_page_in_its_contexts_bin(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $system = \context_system::instance();
        $context = $this->category_context();
        $sitepage = $this->page_with_files($system);
        $categorypage = $this->page_with_files($context);
        bin::delete($sitepage, $system);

        $refused = [
            [$sitepage, $context, 'through another context'],
            [$categorypage, $context, 'a live page'],
        ];
        foreach ($refused as [$id, $ctx, $why]) {
            try {
                bin::restore($id, $ctx);
                $this->fail('Restored ' . $why);
            } catch (\moodle_exception $exception) {
                $this->assertSame('pagenotfound', $exception->errorcode, $why);
            }
        }
        $this->assertSame(1, (int) $this->row($sitepage)->deleted);

        // Control: through its own context.
        bin::restore($sitepage, $system);
        $this->assertSame(0, (int) $this->row($sitepage)->deleted);
    }

    /**
     * A fresh user holding exactly the given capabilities, at one context and nowhere else.
     *
     * @param array $capabilities Capability names
     * @param \core\context $context Context to grant and assign the role at
     * @return \stdClass The user record
     */
    private function user_holding_at(array $capabilities, \core\context $context): \stdClass {
        $user = $this->getDataGenerator()->create_user();
        $roleid = $this->getDataGenerator()->create_role();
        $this->getDataGenerator()->create_role_capability(
            $roleid,
            array_fill_keys($capabilities, 'allow'),
            $context
        );
        role_assign($roleid, $user->id, $context->id);
        accesslib_clear_all_caches_for_unit_testing();

        return $user;
    }

    /**
     * A restore by an author who may not publish brings a public category page back for logged-in
     * users only, as a save by that author would; a publisher's restore keeps it public.
     *
     * The page was public when a publisher deleted it: the stored onlyloggedin = 0 is the convenient
     * fact, and who restores it is the one the save path's gate reads.
     *
     * @return void
     */
    public function test_restore_applies_the_publish_gate_of_the_save_path(): void {
        $this->resetAfterTest();

        $context = $this->category_context();
        $author = $this->user_holding_at(['local/page:managecategorypages'], $context);
        $publisher = $this->user_holding_at(
            ['local/page:managecategorypages', 'local/page:publishcategorypages'],
            $context
        );

        $this->setAdminUser();
        $byauthor = $this->page_with_files($context, ['onlyloggedin' => 0]);
        $bypublisher = $this->page_with_files($context, ['onlyloggedin' => 0]);
        bin::delete($byauthor, $context);
        bin::delete($bypublisher, $context);

        $this->setUser($author);
        $this->assertFalse(has_capability('local/page:publishcategorypages', $context), 'Precondition: may not publish.');
        bin::restore($byauthor, $context);
        $this->assertSame(0, (int) $this->row($byauthor)->deleted);
        $this->assertSame(1, (int) $this->row($byauthor)->onlyloggedin);

        // Control: a publisher's restore leaves the page as it was.
        $this->setUser($publisher);
        bin::restore($bypublisher, $context);
        $this->assertSame(0, (int) $this->row($bypublisher)->deleted);
        $this->assertSame(0, (int) $this->row($bypublisher)->onlyloggedin);
    }

    /**
     * A site-wide page is governed by local/page:addpages alone: a restore leaves its audience alone.
     *
     * @return void
     */
    public function test_restore_leaves_a_site_wide_pages_audience_alone(): void {
        $this->resetAfterTest();

        $system = \context_system::instance();
        $this->setAdminUser();
        $pageid = $this->page_with_files($system, ['onlyloggedin' => 0]);
        bin::delete($pageid, $system);

        $this->setUser($this->user_holding_at(['local/page:addpages'], $system));
        bin::restore($pageid, $system);

        $this->assertSame(0, (int) $this->row($pageid)->deleted);
        $this->assertSame(0, (int) $this->row($pageid)->onlyloggedin);
    }

    /**
     * Deleting permanently removes the row, both file areas and the short code, and only from the bin.
     *
     * @return void
     */
    public function test_purge_removes_the_row_its_files_and_its_code(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $system = \context_system::instance();
        $context = $this->category_context();
        $pageid = $this->page_with_files($context);
        $live = $this->page_with_files($context);
        $sitepage = $this->page_with_files($system);
        bin::delete($pageid, $context);
        bin::delete($sitepage, $system);

        $this->assertFalse(bin::purge($live, $context), 'a live page');
        $this->assertFalse(bin::purge($sitepage, $context), 'a page of another context');
        $this->assertNotFalse($this->row($live));
        $this->assertNotFalse($this->row($sitepage));
        $this->assertSame(2, $this->file_count($system, $sitepage));

        $sink = $this->redirectEvents();
        $this->assertTrue(bin::purge($pageid, $context));
        $events = $sink->get_events();
        $sink->close();

        $this->assertFalse($this->row($pageid));
        $this->assertSame(0, $this->file_count($context, $pageid));
        $this->assertFalse($DB->record_exists('shortlink', ['component' => 'local_page', 'identifier' => (string) $pageid]));
        $this->assertSame(2, $this->file_count($context, $live), "the live page's files stay");

        $this->assertCount(1, $events);
        $this->assertInstanceOf(\local_page\event\page_purged::class, $events[0]);
        $this->assertSame($pageid, (int) $events[0]->objectid);
        $this->assertSame((int) $context->id, (int) $events[0]->contextid);
    }

    /**
     * Emptying a bin deletes that bin's pages and nothing else.
     *
     * @return void
     */
    public function test_empty_deletes_only_the_pages_in_that_contexts_bin(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $system = \context_system::instance();
        $context = $this->category_context();
        $first = $this->page_with_files($context);
        $second = $this->page_with_files($context);
        $live = $this->page_with_files($context);
        $sitepage = $this->page_with_files($system);
        bin::delete($first, $context);
        bin::delete($second, $context);
        bin::delete($sitepage, $system);

        $this->assertSame([$second, $first], array_map('intval', array_keys(bin::items($context))));

        $this->assertSame(2, bin::empty($context));

        $this->assertFalse($this->row($first));
        $this->assertFalse($this->row($second));
        $this->assertNotFalse($this->row($live));
        $this->assertNotFalse($this->row($sitepage), "the site's bin is another bin");
        $this->assertSame(0, bin::count($context));
        $this->assertSame(1, bin::count($system));
    }

    /**
     * The retention deletes a page once its time is over, and a retention of 0 keeps every page.
     *
     * @return void
     */
    public function test_purge_expired_follows_the_retention(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $context = $this->category_context();
        $now = time();
        $old = $this->page_with_files($context);
        $recent = $this->page_with_files($context);
        $live = $this->page_with_files($context);
        bin::delete($old, $context);
        bin::delete($recent, $context);
        $DB->set_field('local_page', 'timedeleted', $now - 8 * DAYSECS, ['id' => $old]);
        $DB->set_field('local_page', 'timedeleted', $now - 6 * DAYSECS, ['id' => $recent]);

        set_config('binexpiry', 0, 'local_page');
        $this->assertSame(0, bin::purge_expired($now), '0 keeps every page');
        $this->assertNotFalse($this->row($old));

        set_config('binexpiry', 7 * DAYSECS, 'local_page');
        $this->assertSame(1, bin::purge_expired($now));
        $this->assertFalse($this->row($old));
        $this->assertSame(0, $this->file_count($context, $old));
        $this->assertNotFalse($this->row($recent), 'six days is inside seven');
        $this->assertNotFalse($this->row($live), 'a live page is never in the bin');

        $this->assertSame(7 * DAYSECS + $now - 6 * DAYSECS, bin::purge_time($now - 6 * DAYSECS));
    }

    /**
     * Before the setting is ever saved, the retention is seven days.
     *
     * @return void
     */
    public function test_the_retention_defaults_to_seven_days(): void {
        $this->resetAfterTest();

        unset_config('binexpiry', 'local_page');
        $this->assertSame(7 * DAYSECS, bin::expiry());

        set_config('binexpiry', 0, 'local_page');
        $this->assertSame(0, bin::expiry());
        $this->assertNull(bin::purge_time(time()), 'nothing removes a page');
    }

    /**
     * A deleted page whose context is gone is deleted at once, whatever the retention.
     *
     * Its category was deleted with the context, so it can never be restored. A live row under a
     * missing context is left alone: it is not in any bin.
     *
     * @return void
     */
    public function test_purge_expired_removes_pages_whose_context_is_gone(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $context = $this->category_context();
        $orphan = $this->page_with_files($context);
        $control = $this->page_with_files($context);
        $DB->set_field('local_page', 'deleted', 1, ['id' => $orphan]);
        $DB->set_field('local_page', 'timedeleted', time(), ['id' => $orphan]);
        $DB->set_field('local_page', 'contextid', 999999999, ['id' => $orphan]);
        $DB->set_field('local_page', 'contextid', 999999998, ['id' => $control]);

        set_config('binexpiry', 0, 'local_page');
        $this->assertSame(1, bin::purge_expired(time()));

        $this->assertFalse($this->row($orphan));
        $this->assertFalse($DB->record_exists('shortlink', ['component' => 'local_page', 'identifier' => (string) $orphan]));
        $this->assertNotFalse($this->row($control), 'a live row is not in the bin');
    }

    /**
     * The scheduled task runs the retention against the current time.
     *
     * @return void
     */
    public function test_the_task_deletes_the_pages_whose_time_is_over(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $context = $this->category_context();
        $old = $this->page_with_files($context);
        $recent = $this->page_with_files($context);
        bin::delete($old, $context);
        bin::delete($recent, $context);
        $DB->set_field('local_page', 'timedeleted', time() - 8 * DAYSECS, ['id' => $old]);
        set_config('binexpiry', 7 * DAYSECS, 'local_page');

        $this->expectOutputRegex('/1 page\(s\) deleted permanently/');
        (new \local_page\task\purge_deleted_pages())->execute();

        $this->assertFalse($this->row($old));
        $this->assertNotFalse($this->row($recent));
    }

    /**
     * A page restored while the bin is being emptied survives, with its row, its files and its code.
     *
     * The restore runs when the loop asks for the lock of its first page: the list was read before.
     * The page erased by the same call is the control.
     *
     * @return void
     */
    public function test_empty_leaves_a_page_restored_meanwhile(): void {
        global $CFG, $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $context = $this->category_context();
        $restored = $this->page_with_files($context, ['menuname' => 'kept']);
        $erased = $this->page_with_files($context);
        bin::delete($restored, $context);
        bin::delete($erased, $context);
        $this->assertSame([$erased, $restored], array_map('intval', array_keys(bin::items($context))), 'Precondition: the order.');

        $CFG->lock_factory = racing_lock_factory::class;
        racing_lock_factory::reset(static function () use ($restored, $context): void {
            bin::restore($restored, $context);
        });
        $this->assertSame(1, bin::empty($context), 'Only the page deleted is counted.');

        $this->assertFalse($this->row($erased), 'control: the other page is gone');
        $this->assertSame(0, (int) $this->row($restored)->deleted);
        $this->assertSame(2, $this->file_count($context, $restored));
        $this->assertTrue($DB->record_exists('shortlink', ['component' => 'local_page', 'identifier' => (string) $restored]));
    }

    /**
     * A permanent deletion that finds the page restored under the lock deletes nothing and says so.
     *
     * @return void
     */
    public function test_purge_leaves_a_page_restored_meanwhile(): void {
        global $CFG;

        $this->resetAfterTest();
        $this->setAdminUser();
        $context = $this->category_context();
        $pageid = $this->page_with_files($context);
        bin::delete($pageid, $context);

        $CFG->lock_factory = racing_lock_factory::class;
        racing_lock_factory::reset(static function () use ($pageid, $context): void {
            bin::restore($pageid, $context);
        });
        $this->assertFalse(bin::purge($pageid, $context));
        $this->assertSame(0, (int) $this->row($pageid)->deleted);
        $this->assertSame(2, $this->file_count($context, $pageid));

        // Control: nobody restores it this time.
        bin::delete($pageid, $context);
        racing_lock_factory::reset();
        $this->assertTrue(bin::purge($pageid, $context));
        $this->assertFalse($this->row($pageid));
    }

    /**
     * The retention leaves a page restored after it was chosen, and one that went back to the bin just now.
     *
     * @return void
     */
    public function test_purge_expired_leaves_a_page_whose_time_started_again(): void {
        global $CFG, $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('binexpiry', 7 * DAYSECS, 'local_page');
        $context = $this->category_context();
        $now = time();
        $pages = [];
        foreach (['erased', 'restored', 'again'] as $label) {
            $pages[$label] = $this->page_with_files($context);
            bin::delete($pages[$label], $context);
            $DB->set_field('local_page', 'timedeleted', $now - 8 * DAYSECS, ['id' => $pages[$label]]);
        }

        $CFG->lock_factory = racing_lock_factory::class;
        racing_lock_factory::reset(static function () use ($pages, $context): void {
            bin::restore($pages['restored'], $context);
            bin::restore($pages['again'], $context);
            bin::delete($pages['again'], $context);
        });
        $this->assertSame(1, bin::purge_expired($now));

        $this->assertFalse($this->row($pages['erased']), 'control: a page whose time is over is gone');
        $this->assertSame(0, (int) $this->row($pages['restored'])->deleted);
        $this->assertSame(2, $this->file_count($context, $pages['restored']));
        $this->assertSame(1, (int) $this->row($pages['again'])->deleted);
        $this->assertSame(2, $this->file_count($context, $pages['again']), 'Its retention starts again.');
    }

    /**
     * While another process holds the lock nothing is deleted, and every page stays in the bin.
     *
     * @return void
     */
    public function test_a_busy_lock_keeps_every_page_in_the_bin(): void {
        global $CFG, $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $context = $this->category_context();
        $pageid = $this->page_with_files($context);
        bin::delete($pageid, $context);
        $DB->set_field('local_page', 'timedeleted', time() - 8 * DAYSECS, ['id' => $pageid]);

        $CFG->lock_factory = racing_lock_factory::class;
        racing_lock_factory::reset(null, false);
        $this->assertSame(0, bin::empty($context));
        $this->assertSame(0, bin::purge_expired(time()));
        try {
            bin::purge($pageid, $context);
            $this->fail('Deleted without the lock.');
        } catch (\moodle_exception $exception) {
            $this->assertSame('binpurgebusy', $exception->errorcode);
        }
        $this->assertSame(1, bin::count($context));
        $this->assertSame(2, $this->file_count($context, $pageid));

        // Control: the lock is free.
        racing_lock_factory::reset();
        $this->assertSame(1, bin::empty($context));
    }

    /**
     * A live page left behind by a category that no longer exists is deleted; one whose category exists is not.
     *
     * Both rows name a context that is gone. A damaged context table must not cost a page, so the
     * category is asked too; a site page names neither.
     *
     * @return void
     */
    public function test_purge_expired_removes_live_pages_of_a_deleted_category(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('binexpiry', 0, 'local_page');
        $context = $this->category_context();
        $stranded = $this->page_with_files($context);
        $damaged = $this->page_with_files($context);
        $sitepage = $this->page_with_files(\context_system::instance());
        $DB->set_field('local_page', 'contextid', 999999999, ['id' => $stranded]);
        $DB->set_field('local_page', 'categoryid', 999999999, ['id' => $stranded]);
        $DB->set_field('local_page', 'contextid', 999999998, ['id' => $damaged]);

        $this->assertSame(1, bin::purge_expired(time()));

        $this->assertFalse($this->row($stranded));
        $this->assertFalse($DB->record_exists('shortlink', ['component' => 'local_page', 'identifier' => (string) $stranded]));
        $this->assertSame(0, (int) $this->row($damaged)->deleted, 'its category still exists');
        $this->assertSame(0, (int) $this->row($sitepage)->deleted);
    }
}
