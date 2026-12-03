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
 * Tests for core's public shortlink route answering this plugin's codes.
 *
 * @package    local_page
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_page;

use local_page\local\links;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Http\Message\ResponseInterface;

/**
 * Core's /p/{shortcode} route, end to end: the route, core's manager, this plugin's handler.
 *
 * The rows are written directly, never through links::share(): spelling an address builds a router,
 * and the harness's own would then map every route a second time onto the first one's collector.
 * The harness's router must be the only one, so expected addresses are spelled after the request.
 *
 * @package    local_page
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(shortlink_handler::class)]
#[CoversClass(links::class)]
final class shortlink_route_test extends \core\tests\router\route_testcase {
    /**
     * The plugin's own data generator.
     *
     * @return \local_page_generator
     */
    private function pages(): \local_page_generator {
        return $this->getDataGenerator()->get_plugin_generator('local_page');
    }

    /**
     * A public code row for a page, written the way core's manager writes one.
     *
     * @param string $code The short code
     * @param int $pageid Page id
     * @return void
     */
    private function code(string $code, int $pageid): void {
        global $DB;

        $DB->insert_record('shortlink', (object) [
            'shortcode' => $code,
            'userid' => 0,
            'component' => links::COMPONENT,
            'linktype' => links::LINKTYPE,
            'identifier' => (string) $pageid,
        ]);
    }

    /**
     * Request a code's /p/ address, with the router configured and forcelogin on.
     *
     * @param string $code The short code
     * @param \stdClass|null $user Who asks; a visitor by default
     * @return ResponseInterface
     */
    private function visit(string $code, ?\stdClass $user = null): ResponseInterface {
        global $CFG;

        $CFG->routerconfigured = true;
        $CFG->forcelogin = 1;
        $this->setUser($user);

        return $this->process_request('GET', '/p/' . $code, '');
    }

    /**
     * A category page's code sends somebody who may read the page to its routed address.
     *
     * @return void
     */
    public function test_a_code_sends_a_reader_to_the_page(): void {
        $this->resetAfterTest();
        $categoryid = (int) $this->getDataGenerator()->create_category()->id;
        $page = $this->pages()->create_category_page($categoryid, ['menuname' => 'handbook']);
        $this->code('Ab3xK', (int) $page->id);

        $response = $this->visit('Ab3xK', $this->getDataGenerator()->create_user());

        $this->assertSame(302, $response->getStatusCode(), substr((string) $response->getBody(), 0, 2000));
        $this->assertSame(links::page($page)->out(false), $response->getHeaderLine('Location'));
        $this->assertStringEndsWith("/local_page/category/{$categoryid}/handbook", $response->getHeaderLine('Location'));
    }

    /**
     * A code whose page is withheld from a visitor sends them to the bare ?id= address, which names nothing.
     *
     * Codes are minted at the first save of every category page, so a draft and a page kept for
     * logged-in readers have one too; the Location header must spell neither the category nor the
     * slug. The control is the reader test above: the same kind of code, readable, answers the route.
     * Each request is followed by an emptied container, which is what lets a second one run.
     *
     * @return void
     */
    public function test_a_code_withheld_from_a_visitor_names_nothing(): void {
        $this->resetAfterTest();
        $categoryid = (int) $this->getDataGenerator()->create_category()->id;
        $pages = [
            'Dr4fT' => $this->pages()->create_category_page($categoryid, ['menuname' => 'secret-draft', 'status' => 'draft']),
            'Mb5rS' => $this->pages()->create_category_page($categoryid, ['menuname' => 'secret-members', 'onlyloggedin' => 1]),
        ];
        foreach ($pages as $code => $page) {
            $this->code($code, (int) $page->id);
        }

        foreach ($pages as $code => $page) {
            $response = $this->visit($code);
            \core\di::reset_container();

            $location = $response->getHeaderLine('Location');
            $this->assertSame(302, $response->getStatusCode(), substr((string) $response->getBody(), 0, 2000));
            $this->assertSame(links::legacy((int) $page->id)->out(false), $location, "{$code}: the bare id address");
            $this->assertStringNotContainsString((string) $page->menuname, $location, "{$code}: no slug");
            $this->assertStringNotContainsString('/local_page/category/', $location, "{$code}: no category");
        }
    }

    /**
     * A code nobody minted is not found.
     *
     * @return void
     */
    public function test_an_unknown_code_is_not_found(): void {
        $this->resetAfterTest();

        $this->assert_valid_response($this->visit('Zz9yQ'), 404);
    }

    /**
     * The code of a deleted page is not found, even while its row is still in the table.
     *
     * pages.php and a category's deletion forget a page's codes; this pins the handler refusing a row
     * left behind anyway, as a page deleted directly in the database would leave.
     *
     * @return void
     */
    public function test_the_code_of_a_deleted_page_is_not_found(): void {
        $this->resetAfterTest();
        $categoryid = (int) $this->getDataGenerator()->create_category()->id;
        $page = $this->pages()->create_category_page($categoryid, ['menuname' => 'gone', 'deleted' => 1]);
        $this->code('Dl7wP', (int) $page->id);

        $this->assert_valid_response($this->visit('Dl7wP'), 404);
    }
}
