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
 * Tests for the shortlink handler.
 *
 * @package    local_page
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_page;

use local_page\local\links;
use local_page\tests\public_predicate;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for \local_page\shortlink_handler, the class core's /p/ route asks about this plugin's codes.
 *
 * @package    local_page
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(shortlink_handler::class)]
final class shortlink_handler_test extends \advanced_testcase {
    /**
     * Leave no router built under this test's setting behind.
     *
     * @return void
     */
    protected function tearDown(): void {
        \core\di::reset_container();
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
     * Core finds the handler by name, and it answers the one link type the plugin mints.
     *
     * @return void
     */
    public function test_core_finds_the_handler_and_its_link_type(): void {
        $handler = \core\di::get('local_page\shortlink_handler');

        $this->assertInstanceOf(\core\shortlink_handler_interface::class, $handler);
        $this->assertSame([links::LINKTYPE], $handler->get_valid_linktypes());
    }

    /**
     * A page's id answers its canonical address under the router setting of the moment.
     *
     * @return void
     */
    public function test_a_pages_id_answers_its_canonical_address(): void {
        global $CFG;

        $this->resetAfterTest();
        $categoryid = (int) $this->getDataGenerator()->create_category()->id;
        $page = $this->pages()->create_category_page($categoryid, ['menuname' => 'handbook']);
        $handler = new shortlink_handler();
        $this->setUser($this->getDataGenerator()->create_user());

        foreach ([false, true] as $configured) {
            $CFG->routerconfigured = $configured;
            \core\di::reset_container();
            $this->assertSame(
                links::page($page)->out(false),
                $handler->process_shortlink(links::LINKTYPE, (string) $page->id)->out(false),
                'The row holds an id, never an address: the answer follows the router setting.'
            );
        }
    }

    /**
     * A foreign link type, a malformed id, a deleted page or a missing one answers null, core's "not found".
     *
     * @return void
     */
    public function test_anything_but_a_live_page_answers_nothing(): void {
        global $DB;

        $this->resetAfterTest();
        $categoryid = (int) $this->getDataGenerator()->create_category()->id;
        $page = $this->pages()->create_category_page($categoryid, ['menuname' => 'handbook']);
        $deleted = $this->pages()->create_category_page($categoryid, ['menuname' => 'gone', 'deleted' => 1]);
        $missing = (int) $DB->get_field_sql('SELECT MAX(id) FROM {local_page}') + 1000;
        $handler = new shortlink_handler();

        $this->assertNull($handler->process_shortlink('course', (string) $page->id), 'A foreign link type.');
        $this->assertNull($handler->process_shortlink(links::LINKTYPE, (string) $deleted->id), 'A deleted page.');
        $this->assertNull($handler->process_shortlink(links::LINKTYPE, (string) $missing), 'A page that is not there.');
        foreach (['', '0', '-1', '1.5', 'abc', ' ' . $page->id] as $identifier) {
            $this->assertNull($handler->process_shortlink(links::LINKTYPE, $identifier), "Identifier '{$identifier}'.");
        }

        // Control: the page of the same category that is not deleted answers.
        $this->assertNotNull($handler->process_shortlink(links::LINKTYPE, (string) $page->id));
    }

    /**
     * A page whose stored context no longer exists answers null, not an error.
     *
     * links::page() resolves the stored context with MUST_EXIST, so a row left naming a context that
     * is gone makes it throw; the handler answers that as core's "not found".
     *
     * @return void
     */
    public function test_a_page_whose_context_is_gone_answers_nothing(): void {
        global $DB;

        $this->resetAfterTest();
        $categoryid = (int) $this->getDataGenerator()->create_category()->id;
        $page = $this->pages()->create_category_page($categoryid, ['menuname' => 'handbook']);
        $handler = new shortlink_handler();
        $this->setUser($this->getDataGenerator()->create_user());

        // Control: with its own context the page answers its address.
        $this->assertSame(
            links::page($page)->out(false),
            $handler->process_shortlink(links::LINKTYPE, (string) $page->id)->out(false)
        );

        $missing = (int) $DB->get_field_sql('SELECT MAX(id) FROM {context}') + 1000;
        $DB->set_field('local_page', 'contextid', $missing, ['id' => $page->id]);

        $this->assertNull($handler->process_shortlink(links::LINKTYPE, (string) $page->id));
    }

    /**
     * A code names its page's address only to somebody who may read the page; anybody else gets the bare ?id=.
     *
     * Core sends the answer as a Location header to whoever holds the code, and codes are minted for
     * drafts and for pages kept for logged-in readers too, so the routed address, which spells the
     * category id and the slug, would tell an anonymous client what the page is. The category is
     * public through the predicate double, so what withholds each page from the visitor is the page's
     * own rule; the private category is the predicate's half. The controls are a live page answered
     * with its route, to the same visitor and to a logged-in user, who also reads the page for
     * logged-in readers.
     *
     * @return void
     */
    public function test_a_code_names_the_page_only_to_somebody_who_may_read_it(): void {
        global $CFG;

        $this->resetAfterTest();
        $CFG->routerconfigured = true;
        \core\di::reset_container();
        $public = (int) $this->getDataGenerator()->create_category()->id;
        $private = (int) $this->getDataGenerator()->create_category()->id;
        $live = $this->pages()->create_category_page($public, ['menuname' => 'handbook']);
        $draft = $this->pages()->create_category_page($public, ['menuname' => 'secret-draft', 'status' => 'draft']);
        $members = $this->pages()->create_category_page($public, ['menuname' => 'secret-members', 'onlyloggedin' => 1]);
        $hidden = $this->pages()->create_category_page($private, ['menuname' => 'secret-private']);
        $handler = new shortlink_handler(public_predicate::class);
        $answer = fn (\stdClass $page): string => $handler->process_shortlink(links::LINKTYPE, (string) $page->id)->out(false);
        $neutral = function (\stdClass $page, string $label) use ($answer): void {
            $url = $answer($page);
            $this->assertSame(links::legacy((int) $page->id)->out(false), $url, "{$label}: the bare id address");
            $this->assertStringNotContainsString((string) $page->menuname, $url, "{$label}: no slug");
            $this->assertStringNotContainsString('/local_page/category/', $url, "{$label}: no category");
        };
        public_predicate::reset([$public]);

        // A visitor.
        $CFG->forcelogin = 1;
        $this->setUser(null);
        $neutral($draft, 'visitor, draft');
        $neutral($members, 'visitor, page for logged-in readers');
        $neutral($hidden, 'visitor, page of a category that is not public');
        $routed = $answer($live);
        $this->assertSame(links::page($live)->out(false), $routed, 'control: a page the visitor may read');
        $this->assertStringContainsString("/local_page/category/{$public}/handbook", $routed);

        // A logged-in user who may not read the draft.
        $this->setUser($this->getDataGenerator()->create_user());
        $neutral($draft, 'user, draft');
        $this->assertSame(links::page($live)->out(false), $answer($live), 'control: user, live page');
        $this->assertSame(links::page($members)->out(false), $answer($members), 'control: user, page for logged-in readers');
    }
}
