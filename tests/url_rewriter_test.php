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
 * Tests for the outgoing friendly-URL rewriter.
 *
 * @package    local_page
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_page;

use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Which addresses the rewriter turns into wwwroot/<slug>.
 *
 * Only this site's own viewer is rewritten. Every refusal sits beside the control that the same
 * slug at the site's viewer is rewritten, so a rewriter that rewrote nothing would not pass them.
 *
 * @package    local_page
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(url_rewriter::class)]
final class url_rewriter_test extends \advanced_testcase {
    /**
     * The site's own viewer is rewritten; another host's, or a path that merely ends like it, is not.
     *
     * The other host is the case a path-suffix test let through: a link to somebody else's site came
     * back as a link to this one, so the address shown pointed somewhere other than the address meant.
     *
     * @return void
     */
    public function test_only_this_sites_viewer_is_rewritten(): void {
        global $CFG;

        $this->resetAfterTest();

        // Control: the site's own viewer becomes the friendly address.
        $own = new \moodle_url('/local/page/index.php', ['menuname' => 'about-us']);
        $this->assertSame($CFG->wwwroot . '/about-us', url_rewriter::url_rewrite($own)->out(false));

        $foreign = [
            'another host' => 'https://elsewhere.example/local/page/index.php',
            'a path below the site' => $CFG->wwwroot . '/mirror/local/page/index.php',
        ];
        foreach ($foreign as $why => $address) {
            $url = new \moodle_url($address, ['menuname' => 'about-us']);
            $this->assertSame($url->out(false), url_rewriter::url_rewrite($url)->out(false), $why);
        }
    }

    /**
     * An address naming a page by id, or a slug that is not one, is left as it is.
     *
     * @return void
     */
    public function test_an_address_that_is_not_a_slug_is_left_alone(): void {
        global $CFG;

        $this->resetAfterTest();

        $byid = new \moodle_url('/local/page/index.php', ['menuname' => 'about-us', 'id' => 3]);
        $this->assertSame($byid->out(false), url_rewriter::url_rewrite($byid)->out(false));

        $notaslug = new \moodle_url('/local/page/index.php', ['menuname' => 'a/b']);
        $this->assertSame($notaslug->out(false), url_rewriter::url_rewrite($notaslug)->out(false));

        // Control: the same address with a slug is rewritten.
        $slug = new \moodle_url('/local/page/index.php', ['menuname' => 'ab']);
        $this->assertSame($CFG->wwwroot . '/ab', url_rewriter::url_rewrite($slug)->out(false));
    }

    /**
     * An address that also names a category stays a category request, which index.php answers first.
     *
     * @return void
     */
    public function test_a_category_request_is_not_rewritten_to_a_site_page(): void {
        global $CFG;

        $this->resetAfterTest();

        $category = new \moodle_url('/local/page/index.php', ['menuname' => 'about-us', 'category' => 5, 'page' => 'handbook']);
        $this->assertSame($category->out(false), url_rewriter::url_rewrite($category)->out(false));

        // Control: without the category the same slug is a site page's friendly address.
        $site = new \moodle_url('/local/page/index.php', ['menuname' => 'about-us']);
        $this->assertSame($CFG->wwwroot . '/about-us', url_rewriter::url_rewrite($site)->out(false));
    }
}
