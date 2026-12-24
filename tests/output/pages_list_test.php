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
 * Tests for the addresses and links the listing screen renders.
 *
 * @package    local_page
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_page\output;

use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

/**
 * Tests for pages_list and page_card.
 *
 * A category's listing keeps every link in that category: the add button opens the editor for a
 * page of that category, the delete link names the category's context, and the friendly URL is the
 * page's category address (plus its public short address once one was minted), never the site-wide
 * wwwroot/<slug>, which serves a different page. The site-wide shapes are asserted beside the
 * category ones because upstream's own screen must stay unchanged.
 *
 * @package    local_page
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(pages_list::class)]
#[CoversClass(page_card::class)]
final class pages_list_test extends \advanced_testcase {
    /**
     * The plugin's own data generator.
     *
     * @return \local_page_generator
     */
    private function pages(): \local_page_generator {
        return $this->getDataGenerator()->get_plugin_generator('local_page');
    }

    /**
     * The plugin's renderer, on the listing screen's URL.
     *
     * export_for_template() never reads it but requires one; the rendering test renders with it.
     *
     * @return \renderer_base
     */
    private function renderer(): \renderer_base {
        global $PAGE;

        $PAGE->set_url('/local/page/pages.php');

        return $PAGE->get_renderer('local_page');
    }

    /**
     * The one live card of an exported listing.
     *
     * @param \stdClass $exported Output of pages_list::export_for_template().
     * @return \stdClass
     */
    private function only_live_card(\stdClass $exported): \stdClass {
        $this->assertCount(1, $exported->livepages);

        return $exported->livepages[0];
    }

    /**
     * A category's listing keeps every link inside that category.
     *
     * @return void
     */
    public function test_a_categorys_listing_keeps_every_link_inside_the_category(): void {
        global $CFG;

        $this->resetAfterTest();
        $this->setAdminUser();

        $category = $this->getDataGenerator()->create_category();
        $context = \core\context\coursecat::instance($category->id);
        $page = $this->pages()->create_category_page($category->id, ['menuname' => 'handbook']);

        $exported = (new pages_list([$page->id => $page], $context))->export_for_template($this->renderer());

        // The add button opens the editor for a new page in this category.
        $this->assertSame((string) $category->id, $exported->addpageurl->get_param('category'));
        $this->assertNull($exported->addpageurl->get_param('id'));

        $card = $this->only_live_card($exported);

        // The delete form names the context it was authorised in; without it the action is refused.
        // Everything travels in the posted body, so the address carries nothing.
        $this->assertSame((int) $context->id, $card->deletecontextid);
        $this->assertSame([], $card->deleteurl->params());
        $this->assertSame(sesskey(), $card->sesskey);

        // The category address from links::page(), never the site-wide wwwroot/<slug>.
        $this->assertSame('handbook', $card->menuname);
        $this->assertSame(\local_page\local\links::page($page)->out(false), $card->friendlyurl);
        $this->assertNotSame($CFG->wwwroot . '/handbook', $card->friendlyurl);
    }

    /**
     * A category card shows its category address and, once one was minted, its public short address.
     *
     * The listing is a GET and never mints: the card only reads the code the save path minted.
     * Without the router it prints no short address, even when a code exists.
     *
     * @return void
     */
    public function test_a_category_card_shows_its_addresses_and_never_mints(): void {
        global $CFG, $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $category = $this->getDataGenerator()->create_category();
        $context = \core\context\coursecat::instance($category->id);
        $page = $this->pages()->create_category_page($category->id, ['menuname' => 'handbook']);
        $export = fn () => $this->only_live_card(
            (new pages_list([$page->id => $page], $context))->export_for_template($this->renderer())
        );

        // The router on and no code yet: the route, and no short address — and none minted by looking.
        $CFG->routerconfigured = true;
        \core\di::reset_container();
        $card = $export();
        $this->assertSame("{$CFG->wwwroot}/local_page/category/{$category->id}/handbook", $card->friendlyurl);
        $this->assertObjectNotHasProperty('shareurl', $card);
        $this->assertSame(0, $DB->count_records('shortlink', ['component' => 'local_page']), 'A GET never mints.');

        // Once the save path has minted one, the card shows it.
        $share = \local_page\local\links::share($page)->out(false);
        $card = $export();
        $this->assertSame($share, $card->shareurl);
        $this->assertStringStartsWith("{$CFG->wwwroot}/p/", $card->shareurl);

        // The router off: the script's address, and no short address even though a code exists.
        $CFG->routerconfigured = false;
        \core\di::reset_container();
        $card = $export();
        $this->assertSame("{$CFG->wwwroot}/local/page/index.php?category={$category->id}&page=handbook", $card->friendlyurl);
        $this->assertObjectNotHasProperty('shareurl', $card);

        // The site-wide card never carries one.
        $sitecard = (new page_card(7, 'Page', 'live', 0, 0, 'contact'))->export_for_template($this->renderer());
        $this->assertObjectNotHasProperty('shareurl', $sitecard);
    }

    /**
     * The friendly URL the RENDERED card prints is escaped, and reads the same for a site-wide card.
     *
     * Without the router a category page's address is the script's ?category=N&page=slug, which
     * carries an ampersand; upstream's triple stash would print it raw. Only the rendered HTML shows
     * which stash the value went through, so this test reads the block out of the markup.
     *
     * @return void
     */
    public function test_the_rendered_friendly_url_is_escaped(): void {
        global $CFG;

        $this->resetAfterTest();
        $this->setAdminUser();
        $category = $this->getDataGenerator()->create_category();
        $context = \core\context\coursecat::instance($category->id);
        $page = $this->pages()->create_category_page($category->id, ['menuname' => 'handbook']);

        $CFG->routerconfigured = false;
        \core\di::reset_container();
        $renderer = $this->renderer();
        $html = $renderer->render_page_card(new page_card($page->id, 'Handbook', 'live', 0, 0, 'handbook', $context));

        // Precondition: the value holds the ampersand this test is about, or it would pass by doing nothing.
        $address = "{$CFG->wwwroot}/local/page/index.php?category={$category->id}&page=handbook";
        $this->assertSame($address, \local_page\local\links::page($page)->out(false));

        $blocks = $this->friendly_url_blocks($html);
        $this->assertSame([s($address)], $blocks);
        $this->assertStringContainsString('&amp;page=handbook', $blocks[0]);
        $this->assertStringNotContainsString('&page=', $blocks[0]);

        // Control: a site-wide card prints exactly what upstream printed.
        $sitehtml = $renderer->render_page_card(new page_card(7, 'Page', 'live', 0, 0, 'contact'));
        $this->assertSame(["{$CFG->wwwroot}/contact"], $this->friendly_url_blocks($sitehtml));
    }

    /**
     * The card deletes through a posted form whose body carries the session key, and no address on
     * the card carries it: a link with the key in its query string deletes for whoever follows it,
     * and leaks the key to every log and referrer it passes through.
     *
     * @return void
     */
    public function test_the_card_posts_its_deletion_and_no_link_carries_the_session_key(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $category = $this->getDataGenerator()->create_category();
        $context = \core\context\coursecat::instance($category->id);
        $html = $this->renderer()->render_page_card(new page_card(7, 'Page', 'live', 0, 0, 'contact', $context));

        $this->assertSame(1, preg_match('~<form\b([^>]*)>(.*?)</form>~s', $html, $form), 'one delete form');
        $this->assertMatchesRegularExpression('~\bmethod="post"~', $form[1]);
        $this->assertStringContainsString('action="' . (new \moodle_url('/local/page/pages.php'))->out() . '"', $form[1]);
        $this->assertStringContainsString('name="sesskey" value="' . sesskey() . '"', $form[2]);
        $this->assertStringContainsString('name="pagedel" value="7"', $form[2]);
        $this->assertStringContainsString('name="contextid" value="' . $context->id . '"', $form[2]);

        // No address anywhere on the card carries the key or the deletion.
        preg_match_all('~\b(?:href|action)="([^"]*)"~', $html, $addresses);
        $this->assertNotEmpty($addresses[1]);
        foreach ($addresses[1] as $address) {
            $this->assertStringNotContainsString('sesskey', $address);
            $this->assertStringNotContainsString('pagedel', $address);
        }

        // A site-wide card's form names no context: pages.php then answers for the system context.
        $html = $this->renderer()->render_page_card(new page_card(8, 'Page', 'live', 0, 0, 'about'));
        $this->assertStringContainsString('name="pagedel" value="8"', $html);
        $this->assertStringNotContainsString('name="contextid"', $html);
    }

    /**
     * A link the card opens in a new tab gives that tab no handle on the listing.
     *
     * @return void
     */
    public function test_a_link_opened_in_a_new_tab_carries_noopener(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $html = $this->renderer()->render_page_card(new page_card(7, 'Page', 'live', 0, 0, 'contact'));
        preg_match_all('~<a\b[^>]*\btarget="_blank"[^>]*>~', $html, $links);

        $this->assertNotEmpty($links[0], 'Precondition: the card opens a link in a new tab.');
        foreach ($links[0] as $link) {
            $this->assertStringContainsString('rel="noopener noreferrer"', $link);
        }
    }

    /**
     * The card's two icon-only links, view and delete, each carry an accessible name.
     *
     * Only an icon is drawn inside them, so without the attribute a screen reader announces a bare
     * link. The links are found by their content (an icon and nothing else), and each attribute is
     * asserted inside its own opening tag. The name says which page the link acts on.
     *
     * @return void
     */
    public function test_the_icon_only_links_carry_an_accessible_name(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $html = $this->renderer()->render_page_card(new page_card(7, 'Page', 'live', 0, 0, 'contact'));
        preg_match_all('~<a\b([^>]*)>\s*<i class="([^"]*)"[^>]*></i>\s*</a>~', $html, $matches);

        // Precondition: exactly the two icon-only links, the view link first.
        $this->assertCount(2, $matches[0]);
        $this->assertStringContainsString('fa-arrow-up-right-from-square', $matches[2][0]);
        $this->assertStringContainsString('fa-trash', $matches[2][1]);

        $view = s(get_string('view'));
        $viewpage = s(get_string('pageview_named', 'local_page', 'Page'));
        $this->assertStringContainsString('aria-label="' . $viewpage . '"', $matches[1][0]);
        $this->assertStringContainsString('title="' . $view . '"', $matches[1][0]);

        $delete = s(get_string('delete', 'local_page'));
        $deletepage = s(get_string('pagedelete_named', 'local_page', 'Page'));
        $this->assertStringContainsString('aria-label="' . $deletepage . '"', $matches[1][1]);
        $this->assertStringContainsString('title="' . $delete . '"', $matches[1][1]);
    }

    /**
     * The title and the delete question show the page's name filtered, cut on the filtered text and
     * escaped once, as the public page and the card's accessible names do.
     *
     * @return void
     */
    public function test_the_visible_name_of_a_card_is_filtered(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        filter_set_global_state('multilang', TEXTFILTER_ON);
        filter_set_applies_to_strings('multilang', true);

        $title = function (string $name): string {
            $html = $this->renderer()->render_page_card(new page_card(7, $name, 'live', 0, 0, 'contact'));
            $this->assertSame(1, preg_match('~<h5 class="custompages-title[^>]*>(.*?)</h5>~s', $html, $heading));
            $this->assertSame(1, preg_match('~<div class="modal-body">\s*<p>(.*?)</p>~s', $html, $question));
            $this->assertSame(get_string('confirmdeletepage', 'local_page', $heading[1]), $question[1]);
            return $heading[1];
        };
        $multilang = fn (string $en, string $other): string => '<span lang="en" class="multilang">' . $en . '</span>'
            . '<span lang="pt_br" class="multilang">' . $other . '</span>';

        $this->assertSame('Terms &amp; dates', $title($multilang('Terms & dates', 'Termos e datas')));
        // The cut counts what is shown: this name is stored in more than a hundred characters and shown in 90.
        $ninety = str_repeat('abcdefghi ', 8) . 'abcdefghij';
        $this->assertSame($ninety, $title($multilang($ninety, 'Termos')));

        // The controls: a plain name is shown as it is, and a long one is still cut, at a word.
        $this->assertSame('Terms &amp; dates', $title('Terms & dates'));
        $this->assertSame(str_repeat('abcdefghi ', 9) . '...', $title(str_repeat('abcdefghi ', 12)));
    }

    /**
     * The contents of a rendered card's friendly URL block, and of no other address block.
     *
     * Every address on the card sits in the same kind of pre element, so the block is found by the
     * label rendered just before it rather than by a pattern that could match a neighbour.
     *
     * @param string $html A rendered page card
     * @return array The inner HTML of each friendly URL block, in document order
     */
    private function friendly_url_blocks(string $html): array {
        $label = preg_quote(get_string('menu_name', 'local_page'), '~');
        preg_match_all('~' . $label . '</label>\s*<pre class="custompage-url mb-2">(.*?)</pre>~s', $html, $matches);

        return $matches[1];
    }

    /**
     * The site-wide listing renders exactly what it rendered before the context dimension existed.
     *
     * The control for test_a_categorys_listing_keeps_every_link_inside_the_category(): links that
     * always named a category would satisfy that test and fail this one.
     *
     * @return void
     */
    public function test_the_site_wide_listing_is_unchanged(): void {
        global $CFG;

        $this->resetAfterTest();
        $this->setAdminUser();

        $page = $this->pages()->create_page(['menuname' => 'about-us']);

        $exported = (new pages_list([$page->id => $page]))->export_for_template($this->renderer());

        $this->assertSame([], $exported->addpageurl->params());

        $card = $this->only_live_card($exported);

        $this->assertSame(0, $card->deletecontextid);
        $this->assertSame([], $card->deleteurl->params());
        $this->assertSame('about-us', $card->menuname);
        $this->assertSame($CFG->wwwroot . '/about-us', $card->friendlyurl);
    }

    /**
     * A card built without a context is a site-wide card, so every existing caller keeps working.
     *
     * @return void
     */
    public function test_a_card_with_no_context_of_its_own_is_a_site_wide_card(): void {
        global $CFG;

        $this->resetAfterTest();
        $this->setAdminUser();

        $card = (new page_card(7, 'Page', 'live', 0, 0, 'contact'))->export_for_template($this->renderer());

        $this->assertSame(0, $card->deletecontextid);
        $this->assertSame($CFG->wwwroot . '/contact', $card->friendlyurl);
    }

    /**
     * Two cards' Edit, View and Remove controls have different names, each holding the whole page name, escaped once.
     *
     * The two names differ only after the hundredth character, where the card cuts the visible title.
     *
     * @return void
     */
    public function test_the_controls_of_two_cards_are_told_apart_by_name(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $start = str_repeat('Rules & dates ', 8);
        $labels = [];
        foreach (['first', 'second'] as $index => $end) {
            $html = $this->renderer()->render_page_card(new page_card($index + 1, $start . $end, 'live', 0, 0, 'contact'));
            preg_match_all('~<a\b[^>]*\baria-label="([^"]*)"~', $html, $matches);
            $labels[$end] = $matches[1];
            $this->assertCount(3, $matches[1]);
            foreach ($matches[1] as $label) {
                $this->assertStringContainsString(s($start . $end), $label);
            }
            $this->assertStringStartsWith(get_string('edit'), $matches[1][0], 'The visible word starts the name.');
        }
        $this->assertSame([], array_intersect($labels['first'], $labels['second']));
    }
}
