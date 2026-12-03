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
 * Behat step definitions for local_page.
 *
 * @package    local_page
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.
require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

use Behat\Mink\Exception\ExpectationException;

/**
 * Step definitions for local_page Behat features.
 *
 * @package    local_page
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_local_page extends behat_base {
    /**
     * Visits a category's page at its category address, logged in or not.
     *
     * A feature can name a category only by its idnumber, and the address carries the category id,
     * which Behat cannot compute; this step resolves one into the other and visits
     * /local/page/index.php?category=N&page=slug. Where the site's router is configured the script
     * answers that address with a 303 to the routed one, so the step walks the redirect as well.
     *
     * @Given /^I visit the custom page "(?P<slug_string>(?:[^"]|\\")*)" of the category "(?P<idnumber_string>(?:[^"]|\\")*)"$/
     * @param string $slug The page's friendly URL within the category
     * @param string $idnumber The category's idnumber
     * @return void
     */
    public function i_visit_the_custom_page_of_the_category(string $slug, string $idnumber): void {
        global $DB;

        $categoryid = (int) $DB->get_field('course_categories', 'id', ['idnumber' => $idnumber], MUST_EXIST);
        $url = new moodle_url('/local/page/index.php', ['category' => $categoryid, 'page' => $slug]);

        $this->execute('behat_general::i_visit', [$url]);
    }

    /**
     * Visits a category's page at its canonical address, as the address builder spells it.
     *
     * That is the route /local_page/category/N/slug where the site's router is configured, and the
     * script's own /local/page/index.php?category=N&page=slug where it is not: a Behat site served by
     * PHP's built-in server (as moodle-plugin-ci serves it) rewrites nothing and sets no
     * routerconfigured, so a spelled-out route would 404 there. Asking the builder in this process
     * makes the step visit the address the site itself would link to, on either kind of site.
     *
     * @Given /^I visit the routed page "(?P<slug_string>(?:[^"]|\\")*)" of the category "(?P<idnumber_string>(?:[^"]|\\")*)"$/
     * @param string $slug The page's friendly URL within the category
     * @param string $idnumber The category's idnumber
     * @return void
     */
    public function i_visit_the_routed_page_of_the_category(string $slug, string $idnumber): void {
        global $DB;

        $categoryid = (int) $DB->get_field('course_categories', 'id', ['idnumber' => $idnumber], MUST_EXIST);
        $url = \local_page\local\links::category_page($categoryid, $slug);

        $this->execute('behat_general::i_visit', [$url]);
    }

    /**
     * Visits the editor of a new page in a category, logged in or not.
     *
     * The editor's address carries the category id, which Behat cannot compute, so this step resolves
     * the idnumber and asks the plugin's own helper for the address: /local/page/edit.php?category=N.
     *
     * @Given /^I visit the editor of a new page of the category "(?P<idnumber_string>(?:[^"]|\\")*)"$/
     * @param string $idnumber The category's idnumber
     * @return void
     */
    public function i_visit_the_editor_of_a_new_page_of_the_category(string $idnumber): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/local/page/lib.php');

        $categoryid = (int) $DB->get_field('course_categories', 'id', ['idnumber' => $idnumber], MUST_EXIST);
        $url = local_page_edit_url(\core\context\coursecat::instance($categoryid));

        $this->execute('behat_general::i_visit', [$url]);
    }

    /**
     * Visits the list of a category's pages, logged in or not.
     *
     * The list's address carries the category's context id, which Behat cannot compute, so this step
     * resolves the idnumber and asks the plugin's own helper for the address:
     * /local/page/pages.php?contextid=N.
     *
     * @Given /^I visit the pages list of the category "(?P<idnumber_string>(?:[^"]|\\")*)"$/
     * @param string $idnumber The category's idnumber
     * @return void
     */
    public function i_visit_the_pages_list_of_the_category(string $idnumber): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/local/page/lib.php');

        $categoryid = (int) $DB->get_field('course_categories', 'id', ['idnumber' => $idnumber], MUST_EXIST);
        $url = local_page_list_url(\core\context\coursecat::instance($categoryid));

        $this->execute('behat_general::i_visit', [$url]);
    }

    /**
     * Visits the recycle bin of a category's pages, logged in or not.
     *
     * The bin's address carries the category's context id, which Behat cannot compute, so this step
     * resolves it through the same helper bin.php's links use.
     *
     * @Given /^I visit the recycle bin of the category "(?P<idnumber_string>(?:[^"]|\\")*)"$/
     * @param string $idnumber The category's idnumber
     * @return void
     */
    public function i_visit_the_recycle_bin_of_the_category(string $idnumber): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/local/page/lib.php');

        $categoryid = (int) $DB->get_field('course_categories', 'id', ['idnumber' => $idnumber], MUST_EXIST);
        $url = local_page_bin_url(\core\context\coursecat::instance($categoryid));

        $this->execute('behat_general::i_visit', [$url]);
    }

    /**
     * Requests, by GET and without a session key, the deletion of a category's page from its list.
     *
     * The address a link in an old listing carried: pages.php?contextid=N&pagedel=M. The listing must
     * show the page still there, not act on it.
     *
     * @Given /^I request by GET the deletion of the page "(?P<name>(?:[^"]|\\")*)" in the category "(?P<idnumber>(?:[^"]|\\")*)"$/
     * @param string $name The page's name
     * @param string $idnumber The category's idnumber
     * @return void
     */
    public function i_request_by_get_the_deletion_of_the_page(string $name, string $idnumber): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/local/page/lib.php');

        $categoryid = (int) $DB->get_field('course_categories', 'id', ['idnumber' => $idnumber], MUST_EXIST);
        $pageid = (int) $DB->get_field('local_page', 'id', ['categoryid' => $categoryid, 'pagename' => $name], MUST_EXIST);
        $url = local_page_list_url(\core\context\coursecat::instance($categoryid));
        $url->param('pagedel', $pageid);

        $this->execute('behat_general::i_visit', [$url]);
    }

    /**
     * Requests, by GET and without a session key, the restore of a page from a category's bin.
     *
     * @Given /^I request by GET the restore of the page "(?P<name>(?:[^"]|\\")*)" in the category "(?P<idnumber>(?:[^"]|\\")*)"$/
     * @param string $name The page's name
     * @param string $idnumber The category's idnumber
     * @return void
     */
    public function i_request_by_get_the_restore_of_the_page(string $name, string $idnumber): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/local/page/lib.php');

        $categoryid = (int) $DB->get_field('course_categories', 'id', ['idnumber' => $idnumber], MUST_EXIST);
        $pageid = (int) $DB->get_field('local_page', 'id', ['categoryid' => $categoryid, 'pagename' => $name], MUST_EXIST);
        $url = local_page_bin_url(\core\context\coursecat::instance($categoryid), ['action' => 'restore', 'pageid' => $pageid]);

        $this->execute('behat_general::i_visit', [$url]);
    }

    /**
     * Asserts that the pages screens refuse a category exactly as they refuse an id that names nothing.
     *
     * For the pages list and the recycle bin (?contextid=), the editor of a new page (?category=) and,
     * when the category has a live page, its editor (?id=), the refusal box of the category's address
     * must equal the one of an id that does not exist, and no part of the page, the debugging footer
     * included, may name the category. The refusals are read here, outside the step's own exception
     * check, which would fail on the first of them; the step ends on the front page.
     *
     * @Then /^the pages screens refuse the category "(?P<idnumber_string>(?:[^"]|\\")*)" as they refuse an id that names nothing$/
     * @param string $idnumber The category's idnumber
     * @return void
     * @throws ExpectationException When two answers differ or a refusal names the category
     */
    public function the_pages_screens_refuse_the_category_as_an_id_that_names_nothing(string $idnumber): void {
        global $DB;

        $category = $DB->get_record('course_categories', ['idnumber' => $idnumber], 'id, name', MUST_EXIST);
        $contextid = (int) \core\context\coursecat::instance((int) $category->id)->id;
        $nocontext = (int) $DB->get_field_sql('SELECT MAX(id) FROM {context}') + 1000;
        $nocategory = (int) $DB->get_field_sql('SELECT MAX(id) FROM {course_categories}') + 1000;
        $nopage = (int) $DB->get_field_sql('SELECT MAX(id) FROM {local_page}') + 1000;

        $pairs = [
            ['/local/page/pages.php', ['contextid' => $contextid], ['contextid' => $nocontext]],
            ['/local/page/bin.php', ['contextid' => $contextid], ['contextid' => $nocontext]],
            ['/local/page/edit.php', ['category' => (int) $category->id], ['category' => $nocategory]],
        ];
        $pageids = $DB->get_fieldset_select('local_page', 'id', 'categoryid = ? AND deleted = 0', [(int) $category->id]);
        if ($pageids) {
            $pairs[] = ['/local/page/edit.php', ['id' => (int) reset($pageids)], ['id' => $nopage]];
        }

        foreach ($pairs as [$script, $existing, $missing]) {
            [$existingbox, $existingtext] = $this->refusal_at(new moodle_url($script, $existing));
            [$missingbox] = $this->refusal_at(new moodle_url($script, $missing));
            if ($existingbox !== $missingbox) {
                throw new ExpectationException(
                    "{$script} answers the category '{$existingbox}' and a missing id '{$missingbox}'",
                    $this->getSession()
                );
            }
            if (str_contains($existingtext, (string) $category->name)) {
                throw new ExpectationException("{$script} names the category it refused", $this->getSession());
            }
        }

        $this->getSession()->visit($this->locate_path('/'));
    }

    /**
     * Visits an address that must refuse, and reads the refusal.
     *
     * @param moodle_url $url The address
     * @return array The refusal box's text, and the whole page's text
     * @throws ExpectationException When the address does not refuse
     */
    private function refusal_at(moodle_url $url): array {
        $this->getSession()->visit($this->locate_path($url->out_as_local_url(false)));
        $page = $this->getSession()->getPage();
        $box = $page->find('xpath', "//div[@data-rel='fatalerror']");
        if (!$box) {
            throw new ExpectationException('No refusal at ' . $url->out_as_local_url(false), $this->getSession());
        }

        return [trim($box->getText()), $page->getText()];
    }
}
