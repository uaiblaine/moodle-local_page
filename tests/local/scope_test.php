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
 * Tests for the context dimension of a page.
 *
 * @package    local_page
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_page\local;

use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

/**
 * Tests for \local_page\local\scope.
 *
 * Two things are worth stating before reading the assertions. The stored 0 means the system
 * context and is resolved in code, because a context id is a row id that differs between sites and
 * cannot be written into an XMLDB default; and the mapping from a context to a capability is what
 * decides who may author and preview a page, so it is pinned at every level this plugin accepts
 * plus one it does not.
 *
 * @package    local_page
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(scope::class)]
final class scope_test extends \advanced_testcase {
    /**
     * The plugin's own data generator.
     *
     * @return \local_page_generator
     */
    private function pages(): \local_page_generator {
        return $this->getDataGenerator()->get_plugin_generator('local_page');
    }

    /**
     * A row that names no context is a site-wide page.
     *
     * Every row written before the contextid column existed is in exactly this state, which is why
     * the convention exists at all: the column was added with a default of 0 and no upgrade step
     * sets it.
     *
     * @return void
     */
    public function test_a_row_with_no_context_of_its_own_is_a_system_page(): void {
        $this->resetAfterTest();

        $system = \core\context\system::instance();
        $page = $this->pages()->create_page();

        $this->assertSame((int) $system->id, (int) scope::context($page)->id);
        $this->assertFalse(scope::is_category($page));

        // The same answer for a row object that carries no contextid property at all.
        $legacy = clone $page;
        unset($legacy->contextid);
        $this->assertSame((int) $system->id, (int) scope::context($legacy)->id);
        $this->assertFalse(scope::is_category($legacy));
    }

    /**
     * A category row resolves to that category's context.
     *
     * @return void
     */
    public function test_a_category_row_resolves_to_its_own_category_context(): void {
        $this->resetAfterTest();

        $category = $this->getDataGenerator()->create_category();
        $categorycontext = \core\context\coursecat::instance($category->id);

        $page = $this->pages()->create_category_page((int) $category->id);

        $this->assertSame((int) $categorycontext->id, (int) scope::context($page)->id);
        $this->assertSame(CONTEXT_COURSECAT, scope::context($page)->contextlevel);
        $this->assertSame((int) $category->id, (int) scope::context($page)->instanceid);
        $this->assertTrue(scope::is_category($page));

        /*
         * Control: a site-wide page created in the same test answers differently, so what is
         * asserted above is the stored column and not something every row would produce.
         */
        $this->assertFalse(scope::is_category($this->pages()->create_page()));
    }

    /**
     * A stored id naming no context at all is refused rather than silently read as the system.
     *
     * @return void
     */
    public function test_a_context_id_that_names_nothing_is_refused(): void {
        global $DB;

        $this->resetAfterTest();

        $highest = (int) $DB->get_field_sql('SELECT MAX(id) FROM {context}');
        $orphan = (object) ['contextid' => $highest + 1000];

        $this->expectException(\dml_missing_record_exception::class);
        scope::context($orphan);
    }

    /**
     * Each accepted context level maps to its own capability.
     *
     * Authoring a site-wide page and authoring a category's pages are different powers held by
     * different people; a single capability checked at two contexts would make the second a
     * consequence of the first.
     *
     * @return void
     */
    public function test_each_context_level_maps_to_its_own_capability(): void {
        $this->resetAfterTest();

        $category = $this->getDataGenerator()->create_category();

        $this->assertSame(
            'local/page:addpages',
            scope::capability(\core\context\system::instance())
        );
        $this->assertSame(
            'local/page:managecategorypages',
            scope::capability(\core\context\coursecat::instance($category->id))
        );
    }

    /**
     * A context level this plugin does not store is a programming error, not a fallback.
     *
     * @return void
     */
    public function test_a_context_level_the_plugin_does_not_use_is_refused(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $coursecontext = \core\context\course::instance($course->id);

        $refusals = 0;
        try {
            scope::capability($coursecontext);
        } catch (\coding_exception $e) {
            $refusals++;
        }
        try {
            scope::stored_contextid($coursecontext);
        } catch (\coding_exception $e) {
            $refusals++;
        }

        $this->assertSame(2, $refusals, 'both directions refuse a course context');
    }

    /**
     * stored_contextid() is the inverse of context(), including the 0 convention.
     *
     * @return void
     */
    public function test_stored_contextid_is_the_inverse_of_context(): void {
        $this->resetAfterTest();

        $category = $this->getDataGenerator()->create_category();
        $categorycontext = \core\context\coursecat::instance($category->id);

        $this->assertSame(0, scope::stored_contextid(\core\context\system::instance()));
        $this->assertSame((int) $categorycontext->id, scope::stored_contextid($categorycontext));

        // Round trip: what the save path stores is what the read path resolves back to.
        foreach ([\core\context\system::instance(), $categorycontext] as $context) {
            $stored = (object) ['contextid' => scope::stored_contextid($context)];
            $this->assertSame((int) $context->id, (int) scope::context($stored)->id);
        }
    }

    /**
     * for_category() answers with the category's context, and refuses a category that is not there.
     *
     * @return void
     */
    public function test_for_category_refuses_a_category_that_does_not_exist(): void {
        global $DB;

        $this->resetAfterTest();

        $category = $this->getDataGenerator()->create_category();

        // Control: a real category resolves, so the refusal below is the missing row.
        $this->assertSame(
            (int) \core\context\coursecat::instance($category->id)->id,
            (int) scope::for_category((int) $category->id)->id
        );

        $missing = (int) $DB->get_field_sql('SELECT MAX(id) FROM {course_categories}') + 1000;

        $this->expectException(\dml_missing_record_exception::class);
        scope::for_category($missing);
    }

    /**
     * Every capability this plugin declares has a language string.
     *
     * On Moodle 5.x with developer debugging, get_capability_string() falls through to get_string()
     * whenever the component directory exists, and Whoops turns the resulting debugging notice into
     * an uncaught ErrorException, so one missing string aborts admin/roles/permissions.php mid-table
     * for every context that lists the capability. No static check compares db/access.php with lang/en.
     *
     * @return void
     */
    public function test_every_declared_capability_has_its_string(): void {
        global $CFG;

        $this->resetAfterTest();

        $capabilities = [];
        require($CFG->dirroot . '/local/page/db/access.php');

        // Control: the file really did define some, so an empty loop cannot pass this test.
        $this->assertNotEmpty($capabilities);

        foreach (array_keys($capabilities) as $name) {
            $identifier = substr($name, strpos($name, '/') + 1);
            $this->assertTrue(
                get_string_manager()->string_exists($identifier, 'local_page'),
                "missing lang string {$identifier} for capability {$name}"
            );
        }
    }

    /**
     * The two language packs carry exactly the same keys.
     *
     * lang/en and lang/pt_br are kept key for key, and phpcs checks each file's ordering on its own
     * without comparing the two. A key missing from pt_br shows as English on a Portuguese screen; a
     * key only pt_br has is never shown at all.
     *
     * @return void
     */
    public function test_the_two_language_packs_carry_the_same_keys(): void {
        global $CFG;

        $this->resetAfterTest();

        $string = [];
        require($CFG->dirroot . '/local/page/lang/en/local_page.php');
        $en = array_keys($string);

        $string = [];
        require($CFG->dirroot . '/local/page/lang/pt_br/local_page.php');
        $ptbr = array_keys($string);

        // Control: both files really did define something, so two empty lists cannot pass.
        $this->assertNotEmpty($en);
        $this->assertNotEmpty($ptbr);

        sort($en);
        sort($ptbr);
        $this->assertSame($en, $ptbr, 'lang/en and lang/pt_br are out of lockstep');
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
     * What a refusal looks like to the person refused: its class, code, message and link.
     *
     * Two refusals that differ in any of these tell the requester something about the id they asked
     * for, which is the whole defect.
     *
     * @param callable $call The call expected to refuse
     * @return array Class, error code, message and link of the exception
     */
    private function refusal_of(callable $call): array {
        try {
            $call();
        } catch (\moodle_exception $exception) {
            return [
                get_class($exception),
                $exception->errorcode,
                $exception->getMessage(),
                (string) $exception->link,
            ];
        }
        $this->fail('The call was not refused');
    }

    /**
     * The listing and the bin give one answer to a missing context, a context of another level and a
     * category the user may not manage, and the category's own manager gets the context back.
     *
     * A course context below the manager's category is the wrong-level fixture on purpose: the
     * capability is inherited there, so only the level check can refuse it. The other category is
     * hidden, the case where the old answer printed a name its visitor may not see.
     *
     * @return void
     */
    public function test_require_manageable_gives_one_answer_to_every_refusal(): void {
        global $DB;

        $this->resetAfterTest();

        $own = $this->getDataGenerator()->create_category();
        $owncontext = \core\context\coursecat::instance($own->id);
        $hidden = $this->getDataGenerator()->create_category(['visible' => 0]);
        $hiddencontext = \core\context\coursecat::instance($hidden->id);
        $course = $this->getDataGenerator()->create_course(['category' => $own->id]);
        $coursecontext = \core\context\course::instance($course->id);
        $missing = (int) $DB->get_field_sql('SELECT MAX(id) FROM {context}') + 1000;

        $this->setUser($this->user_holding_at(['local/page:managecategorypages'], $owncontext));

        // Precondition: the convenient fact holds at the course, so the level check is what refuses it.
        $this->assertTrue(has_capability('local/page:managecategorypages', $coursecontext));

        $refusals = [
            'a context id that names nothing' => $this->refusal_of(fn() => scope::require_manageable($missing)),
            'a course context' => $this->refusal_of(fn() => scope::require_manageable((int) $coursecontext->id)),
            'a category the user may not manage' => $this->refusal_of(
                fn() => scope::require_manageable((int) $hiddencontext->id)
            ),
        ];
        foreach ($refusals as $why => $refusal) {
            $this->assertSame(\core\exception\required_capability_exception::class, $refusal[0], $why);
            $this->assertSame('nopermissions', $refusal[1], $why);
            $this->assertSame($refusals['a context id that names nothing'], $refusal, $why);
            $this->assertStringNotContainsString((string) $hidden->name, $refusal[2], $why);
        }

        // Control: the category the user manages comes back as its own context.
        $this->assertSame((int) $owncontext->id, (int) scope::require_manageable((int) $owncontext->id)->id);
    }

    /**
     * The administrator, who holds every capability, is still refused a context of another level and
     * a missing one, with the same answer.
     *
     * @return void
     */
    public function test_require_manageable_refuses_the_wrong_level_whatever_the_user_holds(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        $category = $this->getDataGenerator()->create_category();
        $categorycontext = \core\context\coursecat::instance($category->id);
        $usercontext = \core\context\user::instance((int) get_admin()->id);
        $missing = (int) $DB->get_field_sql('SELECT MAX(id) FROM {context}') + 1000;

        $this->assertSame(
            $this->refusal_of(fn() => scope::require_manageable($missing)),
            $this->refusal_of(fn() => scope::require_manageable((int) $usercontext->id))
        );

        // Control: a category passes for the same user.
        $this->assertSame((int) $categorycontext->id, (int) scope::require_manageable((int) $categorycontext->id)->id);
    }

    /**
     * The site-wide screens ask local/page:addpages at the system context, named by 0 or by its id.
     *
     * Refusing them names that capability: the system context exists on every site, so its answer
     * tells nobody anything.
     *
     * @return void
     */
    public function test_require_manageable_asks_addpages_of_the_system_context(): void {
        $this->resetAfterTest();

        $system = \core\context\system::instance();
        $category = $this->getDataGenerator()->create_category();

        // A category manager holds nothing at the system context.
        $categorycontext = \core\context\coursecat::instance($category->id);
        $this->setUser($this->user_holding_at(['local/page:managecategorypages'], $categorycontext));
        foreach ([0, (int) $system->id] as $contextid) {
            $refusal = $this->refusal_of(fn() => scope::require_manageable($contextid));
            $this->assertSame(\core\exception\required_capability_exception::class, $refusal[0]);
            $this->assertStringContainsString(get_capability_string('local/page:addpages'), $refusal[2]);
        }

        // Control: a holder of local/page:addpages gets the system context back, by 0 and by id.
        $this->setUser($this->user_holding_at(['local/page:addpages'], $system));
        $this->assertSame((int) $system->id, (int) scope::require_manageable(0)->id);
        $this->assertSame((int) $system->id, (int) scope::require_manageable((int) $system->id)->id);
    }

    /**
     * The editor's ?category= form answers a missing category and one the user may not manage as the
     * listing does, and gives the manager the category's context.
     *
     * @return void
     */
    public function test_require_manageable_category_answers_as_the_listing_does(): void {
        global $DB;

        $this->resetAfterTest();

        $own = $this->getDataGenerator()->create_category();
        $owncontext = \core\context\coursecat::instance($own->id);
        $other = $this->getDataGenerator()->create_category(['visible' => 0]);
        $missing = (int) $DB->get_field_sql('SELECT MAX(id) FROM {course_categories}') + 1000;
        $missingcontext = (int) $DB->get_field_sql('SELECT MAX(id) FROM {context}') + 1000;

        $this->setUser($this->user_holding_at(['local/page:managecategorypages'], $owncontext));

        $listing = $this->refusal_of(fn() => scope::require_manageable($missingcontext));
        $this->assertSame($listing, $this->refusal_of(fn() => scope::require_manageable_category($missing)));
        $this->assertSame($listing, $this->refusal_of(fn() => scope::require_manageable_category((int) $other->id)));

        // Control: the category the user manages.
        $this->assertSame((int) $owncontext->id, (int) scope::require_manageable_category((int) $own->id)->id);
    }

    /**
     * The editor's ?id= form gives one answer to a missing row, a deleted one, a row whose context is
     * gone and a row the user may not edit, and gives the editor the live row.
     *
     * @return void
     */
    public function test_require_editable_gives_one_answer_to_every_refusal(): void {
        global $DB;

        $this->resetAfterTest();

        $own = $this->getDataGenerator()->create_category();
        $owncontext = \core\context\coursecat::instance($own->id);
        $other = $this->getDataGenerator()->create_category(['visible' => 0]);
        $mine = $this->pages()->create_category_page((int) $own->id);
        $deleted = $this->pages()->create_category_page((int) $own->id, ['deleted' => 1]);
        $theirs = $this->pages()->create_category_page((int) $other->id);
        $sitepage = $this->pages()->create_page();
        $orphan = $this->pages()->create_category_page((int) $own->id);
        $DB->set_field('local_page', 'contextid', (int) $DB->get_field_sql('SELECT MAX(id) FROM {context}') + 1000, [
            'id' => $orphan->id,
        ]);
        $missing = (int) $DB->get_field_sql('SELECT MAX(id) FROM {local_page}') + 1000;

        $this->setUser($this->user_holding_at(['local/page:managecategorypages'], $owncontext));

        $refusals = [
            'a missing row' => $this->refusal_of(fn() => scope::require_editable($missing)),
            'a deleted row' => $this->refusal_of(fn() => scope::require_editable((int) $deleted->id)),
            'a row whose context is gone' => $this->refusal_of(fn() => scope::require_editable((int) $orphan->id)),
            'a row of another category' => $this->refusal_of(fn() => scope::require_editable((int) $theirs->id)),
            'a site-wide row' => $this->refusal_of(fn() => scope::require_editable((int) $sitepage->id)),
        ];
        foreach ($refusals as $why => $refusal) {
            $this->assertSame(\core\exception\moodle_exception::class, $refusal[0], $why);
            $this->assertSame('pagenotfound', $refusal[1], $why);
            $this->assertSame($refusals['a missing row'], $refusal, $why);
        }

        // Control: the user's own category's live page comes back as its row.
        $this->assertSame((int) $mine->id, (int) scope::require_editable((int) $mine->id)->id);
    }
}
