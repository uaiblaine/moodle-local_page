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
 * Tests for the code the upgrade steps run.
 *
 * @package    local_page
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_page;

use local_page\local\slug;
use PHPUnit\Framework\Attributes\CoversFunction;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/page/db/upgradelib.php');

/**
 * Tests for db/upgradelib.php: the frozen slug normalisation, the hidetitle schema repair and the
 * split of the shared site-wide pagecontent area.
 *
 * @package    local_page
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversFunction('local_page_upgrade_normalise_slugs')]
#[CoversFunction('local_page_upgrade_hidetitle_notnull')]
#[CoversFunction('local_page_upgrade_split_site_pagecontent')]
#[CoversFunction('local_page_upgrade_text_names_file')]
#[CoversFunction('local_page_upgrade_stamp_deleted_pages')]
#[CoversFunction('local_page_upgrade_revoke_coursecreator_addpages')]
final class upgradelib_test extends \advanced_testcase {
    /**
     * The plugin's own data generator.
     *
     * @return \local_page_generator
     */
    private function pages(): \local_page_generator {
        return $this->getDataGenerator()->get_plugin_generator('local_page');
    }

    /**
     * Every page's stored slug, keyed by page id.
     *
     * @return array
     */
    private function slugs(): array {
        global $DB;

        return $DB->get_records_menu('local_page', null, 'id ASC', 'id, menuname');
    }

    /**
     * Whether the hidetitle column refuses NULL, read from the database rather than the cache.
     *
     * @return bool
     */
    private function hidetitle_is_not_null(): bool {
        global $DB;

        return (bool) $DB->get_columns('local_page', false)['hidetitle']->not_null;
    }

    /**
     * The hidetitle column as db/install.xml declares it, or with NOT NULL dropped.
     *
     * @param bool $notnull Whether the field refuses NULL
     * @return \xmldb_field
     */
    private function hidetitle_field(bool $notnull): \xmldb_field {
        $notnullclause = $notnull ? XMLDB_NOTNULL : null;

        return new \xmldb_field('hidetitle', XMLDB_TYPE_CHAR, '10', null, $notnullclause, null, 'no', 'metarobots');
    }

    /**
     * The frozen normalisation gives exactly the result of the class it was copied from.
     *
     * Both run on the same rows: the class first, then, after every slug is put back, the frozen
     * copy. The fixture exercises every pass: an empty slug, an upper-case one, a deleted row, a
     * duplicate whose -<id> form another page holds, the same slugs in a second category and in the
     * site scope. A copy that drifts from the class in any pass gives a different table.
     *
     * @return void
     */
    public function test_the_frozen_normalisation_matches_the_class(): void {
        global $DB;

        $this->resetAfterTest();

        $category = (int) $this->getDataGenerator()->create_category()->id;
        $other = (int) $this->getDataGenerator()->create_category()->id;

        $first = (int) $this->pages()->create_category_page($category, ['menuname' => 'placeholder'])->id;
        $this->pages()->create_category_page($category, ['menuname' => 'x']);
        $third = (int) $this->pages()->create_category_page($category, ['menuname' => 'x'])->id;
        $DB->set_field('local_page', 'menuname', "x-{$third}", ['id' => $first]);
        $this->pages()->create_category_page($category, ['menuname' => '']);
        $this->pages()->create_category_page($category, ['menuname' => 'Legal']);
        $this->pages()->create_category_page($category, ['menuname' => 'contact', 'deleted' => 1]);
        $this->pages()->create_category_page($other, ['menuname' => 'x']);
        $this->pages()->create_category_page($other, ['menuname' => 'x']);
        $this->pages()->create_page(['menuname' => 'x']);
        $this->pages()->create_page(['menuname' => 'x']);

        $original = $this->slugs();

        $livechanged = slug::normalise_all();
        $live = $this->slugs();

        foreach ($original as $id => $menuname) {
            $DB->set_field('local_page', 'menuname', $menuname, ['id' => $id]);
        }
        $this->assertSame($original, $this->slugs(), 'Precondition: the frozen copy starts from the same rows.');

        $frozenchanged = local_page_upgrade_normalise_slugs();

        $this->assertSame($live, $this->slugs());
        $this->assertSame($livechanged, $frozenchanged);

        // Control: the fixture moved rows, the counter included, so equal tables are not two no-ops.
        $this->assertSame(6, $frozenchanged);
        $this->assertSame("x-{$third}-2", $this->slugs()[$third]);

        // And the frozen copy is idempotent on its own.
        $this->assertSame(0, local_page_upgrade_normalise_slugs());
    }

    /**
     * The hidetitle repair fills the NULLs an upgraded site holds and makes the column NOT NULL.
     *
     * The column is first put in the state step 2025060200 leaves it in on an upgraded site —
     * nullable — and a row is given NULL, both asserted before the repair runs. A row that already
     * holds a value is the control that only the NULLs are rewritten.
     *
     * @return void
     */
    public function test_hidetitle_repair_fills_nulls_and_restores_not_null(): void {
        global $DB;

        $this->resetAfterTest();

        $dbman = $DB->get_manager();
        $table = new \xmldb_table('local_page');

        try {
            $dbman->change_field_notnull($table, $this->hidetitle_field(false));
            $this->assertFalse($this->hidetitle_is_not_null(), 'Precondition: the column accepts NULL.');

            $blank = (int) $this->pages()->create_page(['hidetitle' => null])->id;
            $shown = (int) $this->pages()->create_page(['hidetitle' => 'yes'])->id;
            $this->assertNull($DB->get_field('local_page', 'hidetitle', ['id' => $blank]), 'Precondition: the row holds NULL.');

            local_page_upgrade_hidetitle_notnull();

            $this->assertSame('no', $DB->get_field('local_page', 'hidetitle', ['id' => $blank]));
            $this->assertSame('yes', $DB->get_field('local_page', 'hidetitle', ['id' => $shown]));
            $this->assertTrue($this->hidetitle_is_not_null());

            // Running it again, as a replayed upgrade would, changes nothing.
            local_page_upgrade_hidetitle_notnull();
            $this->assertSame('no', $DB->get_field('local_page', 'hidetitle', ['id' => $blank]));
            $this->assertTrue($this->hidetitle_is_not_null());
        } finally {
            /*
             * Inside the transaction the test framework opens on PostgreSQL, the DDL is rolled back
             * with the data. Without one, as on MySQL and MariaDB, the column is left as install.xml
             * declares it for every later test.
             */
            if (!$DB->is_transaction_started()) {
                $DB->set_field_select('local_page', 'hidetitle', 'no', 'hidetitle IS NULL');
                $dbman->change_field_notnull($table, $this->hidetitle_field(true));
            }
        }
    }

    /**
     * Store one file in the shared site-wide pagecontent area, item id 0, as upstream stored them.
     *
     * @param string $filepath Path with leading and trailing slashes
     * @param string $filename File name
     * @return void
     */
    private function store_shared_file(string $filepath, string $filename): void {
        get_file_storage()->create_file_from_string(
            [
                'contextid' => \context_system::instance()->id,
                'component' => 'local_page',
                'filearea' => 'pagecontent',
                'itemid' => 0,
                'filepath' => $filepath,
                'filename' => $filename,
            ],
            'bytes of ' . $filename
        );
    }

    /**
     * The paths stored in a site page's own pagecontent area.
     *
     * @param int $itemid Item id: the page id, or 0 for the shared area
     * @return string[] Sorted paths, each filepath plus filename
     */
    private function site_area(int $itemid): array {
        $files = get_file_storage()->get_area_files(
            \context_system::instance()->id,
            'local_page',
            'pagecontent',
            $itemid,
            'filepath, filename',
            false
        );
        $paths = array_values(array_map(
            static fn (\stored_file $file): string => $file->get_filepath() . $file->get_filename(),
            $files
        ));
        sort($paths);
        return $paths;
    }

    /**
     * The split copies each shared file to every site page that names it, and to nothing else.
     *
     * The fixture covers both spellings the editor stores (a sub-directory and a name with a space,
     * encoded), a file two pages share, a deleted page, a name that is a strict prefix of another, a
     * file nobody names, and a category page naming a site file, which is not a site page and gets
     * nothing. The second run is the idempotence a replayed upgrade relies on.
     *
     * @return void
     */
    public function test_the_shared_site_area_is_split_into_one_area_per_page(): void {
        $this->resetAfterTest();

        $this->store_shared_file('/', 'a.png');
        $this->store_shared_file('/', 'a.png2');
        $this->store_shared_file('/sub/', 'b c.png');
        $this->store_shared_file('/', 'd.png');
        $this->store_shared_file('/', 'unused.png');

        $first = (int) $this->pages()->create_page([
            'pagecontent' => '<img src="@@PLUGINFILE@@/a.png"><img src="@@PLUGINFILE@@/sub/b%20c.png" alt="">',
        ])->id;
        $second = (int) $this->pages()->create_page([
            'pagecontent' => '<p>Text only.</p>',
            'contenthtml' => '<a href="@@PLUGINFILE@@/a.png?forcedownload=1">a</a>',
        ])->id;
        $deleted = (int) $this->pages()->create_page([
            'pagecontent' => '<img src="@@PLUGINFILE@@/d.png">',
            'deleted' => 1,
        ])->id;
        $prefix = (int) $this->pages()->create_page(['pagecontent' => '<img src="@@PLUGINFILE@@/a.png2">'])->id;
        $category = $this->getDataGenerator()->create_category();
        $categorypage = (int) $this->pages()->create_category_page(
            (int) $category->id,
            ['pagecontent' => '<img src="@@PLUGINFILE@@/a.png">']
        )->id;

        $this->assertSame(5, local_page_upgrade_split_site_pagecontent());

        $this->assertSame(['/a.png', '/sub/b c.png'], $this->site_area($first));
        $this->assertSame(['/a.png'], $this->site_area($second));
        $this->assertSame(['/d.png'], $this->site_area($deleted));
        $this->assertSame(['/a.png2'], $this->site_area($prefix));
        $this->assertSame([], $this->site_area($categorypage));
        $this->assertCount(5, $this->site_area(0), 'the originals stay for the collector');

        $this->assertSame(0, local_page_upgrade_split_site_pagecontent(), 'a second run copies nothing');
        $this->assertSame(['/a.png', '/sub/b c.png'], $this->site_area($first));
    }

    /**
     * The pages deleted before the bin existed get the upgrade's time, and nothing else is written.
     *
     * @return void
     */
    public function test_pages_deleted_before_the_bin_are_stamped_with_the_upgrade_time(): void {
        global $DB;

        $this->resetAfterTest();

        $old = (int) $this->pages()->create_page(['deleted' => 1])->id;
        $stamped = (int) $this->pages()->create_page(['deleted' => 1, 'timedeleted' => 1000])->id;
        $live = (int) $this->pages()->create_page()->id;

        $this->assertSame(1, local_page_upgrade_stamp_deleted_pages(5000));

        $this->assertSame(5000, (int) $DB->get_field('local_page', 'timedeleted', ['id' => $old]));
        $this->assertSame(1000, (int) $DB->get_field('local_page', 'timedeleted', ['id' => $stamped]));
        $this->assertSame(0, (int) $DB->get_field('local_page', 'timedeleted', ['id' => $live]));

        $this->assertSame(0, local_page_upgrade_stamp_deleted_pages(9000), 'a second run stamps nothing');
        $this->assertSame(5000, (int) $DB->get_field('local_page', 'timedeleted', ['id' => $old]));
    }

    /**
     * The permission a role has for a capability at a context, as stored, or null for no row.
     *
     * @param int $roleid Role id
     * @param string $capability Capability name
     * @param int $contextid Context id
     * @return int|null The stored permission, or null when the role has no row there
     */
    private function permission(int $roleid, string $capability, int $contextid): ?int {
        global $DB;

        $value = $DB->get_field('role_capabilities', 'permission', [
            'roleid' => $roleid,
            'capability' => $capability,
            'contextid' => $contextid,
        ]);

        return $value === false ? null : (int) $value;
    }

    /**
     * The site-wide allow of local/page:addpages that the course creator archetype used to get is
     * removed from every role of that archetype, and nothing else is.
     *
     * The controls are the rows a careless delete would take with it: the manager's own allow, the
     * course creator's override in a category, its other capabilities at the system context, and a
     * prevent written by the site rather than by the old archetype.
     *
     * @return void
     */
    public function test_the_course_creators_site_wide_addpages_is_revoked(): void {
        global $DB;

        $this->resetAfterTest();

        $system = \core\context\system::instance();
        $category = \core\context\coursecat::instance((int) $this->getDataGenerator()->create_category()->id);
        $coursecreator = (int) $DB->get_field('role', 'id', ['shortname' => 'coursecreator'], MUST_EXIST);
        $manager = (int) $DB->get_field('role', 'id', ['shortname' => 'manager'], MUST_EXIST);
        $copy = create_role('Course creator copy', 'coursecreatorcopy', '', 'coursecreator');
        $prevented = create_role('Course creator prevented', 'coursecreatorprevented', '', 'coursecreator');

        // The state of a site installed before the archetype changed, plus the controls.
        assign_capability('local/page:addpages', CAP_ALLOW, $coursecreator, $system->id, true);
        assign_capability('local/page:addpages', CAP_ALLOW, $copy, $system->id, true);
        assign_capability('local/page:addpages', CAP_ALLOW, $manager, $system->id, true);
        assign_capability('local/page:addpages', CAP_ALLOW, $coursecreator, $category->id, true);
        assign_capability('local/page:managecategorypages', CAP_ALLOW, $coursecreator, $system->id, true);
        assign_capability('local/page:addpages', CAP_PREVENT, $prevented, $system->id, true);

        $this->assertSame(2, local_page_upgrade_revoke_coursecreator_addpages());

        $this->assertNull($this->permission($coursecreator, 'local/page:addpages', $system->id));
        $this->assertNull($this->permission($copy, 'local/page:addpages', $system->id));
        $this->assertSame(CAP_ALLOW, $this->permission($manager, 'local/page:addpages', $system->id));
        $this->assertSame(CAP_ALLOW, $this->permission($coursecreator, 'local/page:addpages', $category->id));
        $this->assertSame(CAP_ALLOW, $this->permission($coursecreator, 'local/page:managecategorypages', $system->id));
        $this->assertSame(CAP_PREVENT, $this->permission($prevented, 'local/page:addpages', $system->id));

        // A course creator no longer holds it at the system context.
        $user = $this->getDataGenerator()->create_user();
        role_assign($coursecreator, $user->id, $system->id);
        accesslib_clear_all_caches_for_unit_testing();
        $this->assertFalse(has_capability('local/page:addpages', $system, $user));

        $this->assertSame(0, local_page_upgrade_revoke_coursecreator_addpages(), 'a second run removes nothing');
        $this->assertSame(CAP_ALLOW, $this->permission($manager, 'local/page:addpages', $system->id));
    }
}
