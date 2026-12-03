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
 * Tests for the access predicates, the file route and the category callbacks in local/page/lib.php.
 *
 * @package    local_page
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_page;

use PHPUnit\Framework\Attributes\CoversFunction;
use PHPUnit\Framework\Attributes\DataProvider;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/page/lib.php');

/**
 * Tests for the access, file-serving and category-callback functions of local/page/lib.php.
 *
 * local_page_user_can_view_page() is the plugin's whole read-side access rule: the viewer asks it
 * before showing a page, and the pluginfile callback asks it before serving a file that a page
 * embeds. So a hole here is not a display bug, it is a file served to someone who should not have it.
 *
 * Two rules of core's has_capability() decide how these tests are written:
 *
 * - With $CFG->forcelogin on, every capability check answers false for a visitor who is not
 *   logged in. The predicate never reads forcelogin itself, so the anonymous cases are asserted
 *   with it both on and off; they must agree.
 * - Guests and anonymous visitors never hold a capability whose captype is 'write' or whose
 *   riskbitmask carries RISK_XSS, RISK_CONFIG or RISK_DATALOSS, whatever the role definitions say.
 *   local/page:addpages is RISK_XSS, so the editor-preview branch is unreachable for them.
 *
 * The category callbacks at the end of the file are driven through core_course_category's own
 * delete_full() and delete_move(), because what they must survive — core deleting the category's
 * context, and every file in it, once they return — is core's, and only a real deletion shows it.
 *
 * @package    local_page
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversFunction('local_page_user_can_view_page')]
#[CoversFunction('local_page_access_level_allows')]
#[CoversFunction('local_page_pagecontent_forcedownload')]
#[CoversFunction('local_page_publish_window_is_open')]
#[CoversFunction('local_page_ogimage_is_servable')]
#[CoversFunction('local_page_require_editable_page')]
#[CoversFunction('local_page_pluginfile')]
#[CoversFunction('local_page_save_target_context')]
#[CoversFunction('local_page_pre_course_category_delete')]
#[CoversFunction('local_page_pre_course_category_delete_move')]
final class lib_test extends \advanced_testcase {
    /**
     * The plugin's own data generator.
     *
     * @return \local_page_generator
     */
    private function pages(): \local_page_generator {
        return $this->getDataGenerator()->get_plugin_generator('local_page');
    }

    /**
     * A fresh user holding exactly one capability at the system context.
     *
     * @param string $capability Capability name, e.g. local/page:addpages.
     * @return \stdClass The user record.
     */
    private function user_holding(string $capability): \stdClass {
        return $this->user_holding_at($capability, \context_system::instance());
    }

    /**
     * A fresh user holding exactly one capability, at one context and nowhere else.
     *
     * A manager of one category must not be able to preview or edit another category's pages, and
     * the only way to assert that is to grant the capability where it is meant to apply rather than
     * site-wide.
     *
     * @param string $capability Capability name, e.g. local/page:managecategorypages.
     * @param \core\context $context Context to grant and assign the role at.
     * @return \stdClass The user record.
     */
    private function user_holding_at(string $capability, \core\context $context): \stdClass {
        $user = $this->getDataGenerator()->create_user();
        $roleid = $this->getDataGenerator()->create_role();
        $this->getDataGenerator()->create_role_capability(
            $roleid,
            [$capability => 'allow'],
            $context
        );
        role_assign($roleid, $user->id, $context->id);
        accesslib_clear_all_caches_for_unit_testing();

        return $user;
    }

    /**
     * A fresh user holding every one of several capabilities, at one context and nowhere else.
     *
     * @param array $capabilities Capability names, each granted allow
     * @param \core\context $context Context to grant and assign the role at.
     * @return \stdClass The user record.
     */
    private function user_holding_all_at(array $capabilities, \core\context $context): \stdClass {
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
     * A row that was never persisted is not viewable, whoever is asking.
     *
     * @return void
     */
    public function test_a_page_without_an_id_is_never_viewable(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $page = $this->pages()->create_page();

        /*
         * Control: the very same row IS viewable once it carries its id, so the
         * two assertions below are the id check and not some other refusal.
         */
        $this->assertTrue(\local_page_user_can_view_page($page));

        $unsaved = clone $page;
        unset($unsaved->id);
        $this->assertFalse(\local_page_user_can_view_page($unsaved));

        $zeroid = clone $page;
        $zeroid->id = 0;
        $this->assertFalse(\local_page_user_can_view_page($zeroid));
    }

    /**
     * Soft-deleted rows stay invisible even to a site administrator.
     *
     * @return void
     */
    public function test_a_soft_deleted_page_is_not_viewable_even_by_an_admin(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $live = $this->pages()->create_page();
        $deleted = $this->pages()->create_page(['deleted' => 1]);

        /*
         * Control: the administrator short-circuit really is in force for this
         * session, so the refusal below is the deleted flag beating it.
         */
        $this->assertTrue(\local_page_user_can_view_page($live));
        $this->assertFalse(\local_page_user_can_view_page($deleted));
    }

    /**
     * Status and publish-window combinations as an ordinary logged-in user sees them.
     *
     * An offset of 0 means the date field is left at 0, which the predicate
     * reads as "no bound"; any other value is an offset from now.
     *
     * @return array[] status, pagedate offset, enddate offset, expected result.
     */
    public static function status_and_window_provider(): array {
        return [
            'live, no window' => ['live', 0, 0, true],
            'draft, no window' => ['draft', 0, 0, false],
            'archived, no window' => ['archived', 0, 0, false],
            'live, already started' => ['live', -HOURSECS, 0, true],
            'live, starts later' => ['live', HOURSECS, 0, false],
            'live, already ended' => ['live', 0, -HOURSECS, false],
            'live, ends later' => ['live', 0, HOURSECS, true],
            'live, inside the window' => ['live', -HOURSECS, HOURSECS, true],
            'live, before the window' => ['live', HOURSECS, 2 * HOURSECS, false],
            'live, after the window' => ['live', -2 * HOURSECS, -HOURSECS, false],
            'draft, inside the window' => ['draft', -HOURSECS, HOURSECS, false],
            'archived, inside the window' => ['archived', -HOURSECS, HOURSECS, false],
        ];
    }

    /**
     * An ordinary user sees live pages inside their publish window and nothing else.
     *
     * @param string $status Stored status value.
     * @param int $startoffset Offset from now for pagedate, or 0 for no bound.
     * @param int $endoffset Offset from now for enddate, or 0 for no bound.
     * @param bool $expected Whether the page should be viewable.
     * @return void
     */
    #[DataProvider('status_and_window_provider')]
    public function test_status_and_publish_window_for_a_plain_user(
        string $status,
        int $startoffset,
        int $endoffset,
        bool $expected
    ): void {
        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user());

        $now = time();
        $page = $this->pages()->create_page([
            'status' => $status,
            'pagedate' => $startoffset === 0 ? 0 : $now + $startoffset,
            'enddate' => $endoffset === 0 ? 0 : $now + $endoffset,
        ]);

        $this->assertSame($expected, \local_page_user_can_view_page($page));
    }

    /**
     * onlyloggedin shuts out anonymous visitors and the guest account only.
     *
     * @return void
     */
    public function test_onlyloggedin_gates_anonymous_and_guest_visitors(): void {
        global $CFG;

        $this->resetAfterTest();

        $open = $this->pages()->create_page(['onlyloggedin' => 0]);
        $gated = $this->pages()->create_page(['onlyloggedin' => 1]);

        /*
         * forcelogin is the site-wide gate, not this predicate's, and the
         * predicate never reads it — but it does change what has_capability()
         * answers for user id 0, so the anonymous result is pinned with it both
         * off and on rather than in whichever state the test site happened to
         * be left in.
         */
        foreach ([0, 1] as $forcelogin) {
            $CFG->forcelogin = $forcelogin;
            $this->setUser(null);
            $this->assertTrue(
                \local_page_user_can_view_page($open),
                "anonymous, forcelogin={$forcelogin}: open page"
            );
            $this->assertFalse(
                \local_page_user_can_view_page($gated),
                "anonymous, forcelogin={$forcelogin}: gated page"
            );
        }
        $CFG->forcelogin = 0;

        $this->setGuestUser();
        $this->assertTrue(\local_page_user_can_view_page($open), 'guest: open page');
        $this->assertFalse(\local_page_user_can_view_page($gated), 'guest: gated page');

        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertTrue(\local_page_user_can_view_page($open), 'user: open page');
        $this->assertTrue(\local_page_user_can_view_page($gated), 'user: gated page');
    }

    /**
     * A holder of local/page:addpages previews unpublished content.
     *
     * @return void
     */
    public function test_addpages_holder_previews_draft_archived_and_out_of_window_pages(): void {
        $this->resetAfterTest();

        $now = time();
        $unpublished = [
            'draft' => $this->pages()->create_page(['status' => 'draft']),
            'archived' => $this->pages()->create_page(['status' => 'archived']),
            'not started' => $this->pages()->create_page(['pagedate' => $now + DAYSECS]),
            'expired' => $this->pages()->create_page(['enddate' => $now - DAYSECS]),
        ];

        /*
         * Control: an ordinary user sees none of them, so what the holder sees
         * below is the capability and not a row that was viewable all along.
         */
        $this->setUser($this->getDataGenerator()->create_user());
        foreach ($unpublished as $label => $page) {
            $this->assertFalse(\local_page_user_can_view_page($page), "plain user: {$label}");
        }

        $this->setUser($this->user_holding('local/page:addpages'));
        foreach ($unpublished as $label => $page) {
            $this->assertTrue(\local_page_user_can_view_page($page), "editor: {$label}");
        }

        /*
         * The preview branch still applies the access level: it returns
         * canaccess, it does not bypass it.
         */
        $restricted = $this->pages()->create_page(['accesslevel' => 'moodle/site:config']);
        $this->assertFalse(\local_page_user_can_view_page($restricted), 'editor: restricted page');
    }

    /**
     * A site administrator sees every page that has not been deleted.
     *
     * @return void
     */
    public function test_an_admin_sees_every_page_that_is_not_deleted(): void {
        global $CFG;

        $this->resetAfterTest();

        $now = time();
        $hidden = [
            'draft' => $this->pages()->create_page(['status' => 'draft']),
            'archived' => $this->pages()->create_page(['status' => 'archived']),
            'not started' => $this->pages()->create_page(['pagedate' => $now + DAYSECS]),
            'expired' => $this->pages()->create_page(['enddate' => $now - DAYSECS]),
            'logged in only' => $this->pages()->create_page(['onlyloggedin' => 1]),
            'restricted' => $this->pages()->create_page(['accesslevel' => 'moodle/site:config']),
        ];

        /*
         * Control: every one of these is refused to an anonymous visitor, so the
         * administrator's result is the moodle/site:config short-circuit.
         */
        $CFG->forcelogin = 0;
        $this->setUser(null);
        foreach ($hidden as $label => $page) {
            $this->assertFalse(\local_page_user_can_view_page($page), "anonymous: {$label}");
        }

        $this->setAdminUser();
        foreach ($hidden as $label => $page) {
            $this->assertTrue(\local_page_user_can_view_page($page), "admin: {$label}");
        }
    }

    /**
     * moodle/site:config alone admits the holder, by its own branch.
     *
     * @return void
     */
    public function test_site_config_alone_short_circuits_every_other_rule(): void {
        $this->resetAfterTest();

        $draft = $this->pages()->create_page(['status' => 'draft']);

        /*
         * The holder has moodle/site:config and not local/page:addpages. A site
         * administrator also satisfies the editor-preview branch, so the admin
         * test above would still pass without the site:config short-circuit;
         * this one fails if it is removed.
         */
        $this->setUser($this->user_holding('moodle/site:config'));
        $this->assertTrue(\local_page_user_can_view_page($draft), 'site:config holder');

        // Control: the same row is refused to a user without that capability.
        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertFalse(\local_page_user_can_view_page($draft), 'plain user');
    }

    /**
     * A positive access level admits only holders of the named capability.
     *
     * @return void
     */
    public function test_a_positive_access_level_requires_the_named_capability(): void {
        $this->resetAfterTest();

        $page = $this->pages()->create_page(['accesslevel' => 'moodle/site:viewparticipants']);

        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertFalse(\local_page_user_can_view_page($page), 'user without the capability');

        $this->setUser($this->user_holding('moodle/site:viewparticipants'));
        $this->assertTrue(\local_page_user_can_view_page($page), 'user holding the capability');
    }

    /**
     * Several positive access level entries are an OR list, and each entry is trimmed.
     *
     * @return void
     */
    public function test_positive_access_level_entries_are_an_or_list_of_trimmed_entries(): void {
        $this->resetAfterTest();

        /*
         * Note the space after the comma: the entries are trimmed before use, so
         * the second one has to match despite it.
         */
        $page = $this->pages()->create_page([
            'accesslevel' => 'moodle/site:config, moodle/site:viewparticipants',
        ]);

        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertFalse(\local_page_user_can_view_page($page), 'user holding neither');

        $this->setUser($this->user_holding('moodle/site:viewparticipants'));
        $this->assertTrue(\local_page_user_can_view_page($page), 'user holding the second');
    }

    /**
     * A positive and a negated entry admit only somebody who holds the one and not the other.
     *
     * The rule the field's help states: holding any one positive entry is required, holding any
     * negated entry refuses, and the order of the entries means nothing. The capabilities are read
     * capabilities, so a guest or an anonymous visitor could hold them if a role gave them; nothing
     * does here, so they are refused by the positive half. The user holding the positive capability
     * alone is the control that the list admits anybody at all.
     *
     * @return void
     */
    public function test_a_positive_and_a_negated_entry_admit_only_holders_of_the_one_without_the_other(): void {
        global $CFG;

        $this->resetAfterTest();
        $CFG->forcelogin = 0;
        $system = \context_system::instance();

        $allowed = 'moodle/site:viewparticipants';
        $excluded = 'moodle/site:viewreports';
        $pages = [
            'positive first' => $this->pages()->create_page(['accesslevel' => "{$allowed}, !{$excluded}"]),
            'negated first' => $this->pages()->create_page(['accesslevel' => "!{$excluded}, {$allowed}"]),
        ];

        $holder = $this->user_holding_at($allowed, $system);
        $both = $this->user_holding_all_at([$allowed, $excluded], $system);
        $plain = $this->getDataGenerator()->create_user();

        foreach ($pages as $label => $page) {
            $this->setUser(null);
            $this->assertFalse(\local_page_user_can_view_page($page), "{$label}: anonymous visitor");

            $this->setGuestUser();
            $this->assertFalse(\local_page_user_can_view_page($page), "{$label}: guest");

            $this->setUser($plain);
            $this->assertFalse(\local_page_user_can_view_page($page), "{$label}: user holding neither");

            $this->setUser($holder);
            $this->assertTrue(\local_page_user_can_view_page($page), "{$label}: control, holding the positive one only");

            $this->setUser($both);
            $this->assertFalse(\local_page_user_can_view_page($page), "{$label}: holding both");
        }
    }

    /**
     * An empty entry names no capability, so it reaches no capability check and changes no answer.
     *
     * has_capability() answers an empty name with a debugging notice and false. A trailing comma
     * would otherwise send one to every reader of the page, and a bare "!" stood for a negated
     * capability that nobody holds.
     *
     * @return void
     */
    public function test_an_empty_access_level_entry_is_skipped(): void {
        $this->resetAfterTest();
        $system = \context_system::instance();

        $positive = [
            'trailing comma' => $this->pages()->create_page(['accesslevel' => 'moodle/site:viewparticipants,']),
            'leading comma' => $this->pages()->create_page(['accesslevel' => ', moodle/site:viewparticipants']),
            'bare negation' => $this->pages()->create_page(['accesslevel' => 'moodle/site:viewparticipants, !']),
        ];
        $negated = $this->pages()->create_page(['accesslevel' => '!moodle/site:viewreports,']);

        $this->setUser($this->user_holding_at('moodle/site:viewparticipants', $system));
        foreach ($positive as $label => $page) {
            $this->assertTrue(\local_page_user_can_view_page($page), "{$label}: holder of the capability");
        }
        $this->assertTrue(\local_page_user_can_view_page($negated), 'negation and an empty entry: holding none of them');
        $this->assertDebuggingNotCalled();

        // Control: the named capability still restricts the page, so the entries were read at all.
        $this->setUser($this->getDataGenerator()->create_user());
        foreach ($positive as $label => $page) {
            $this->assertFalse(\local_page_user_can_view_page($page), "{$label}: user without the capability");
        }
        $this->assertDebuggingNotCalled();
    }

    /**
     * A negation-only access level admits everybody who holds none of the negated capabilities.
     *
     * The edit form refuses such a list (pages_edit_product_form::validation()), but rows stored
     * before it did are read as they are: "everyone except holders of these", which takes in every
     * visitor, anonymous ones included.
     *
     * @return void
     */
    public function test_a_negation_only_access_level_admits_whoever_holds_none_of_them(): void {
        global $CFG;

        $this->resetAfterTest();

        $page = $this->pages()->create_page(['accesslevel' => '!moodle/site:viewreports']);

        $CFG->forcelogin = 0;
        $this->setUser(null);
        $this->assertTrue(\local_page_user_can_view_page($page), 'anonymous visitor');

        $this->setGuestUser();
        $this->assertTrue(\local_page_user_can_view_page($page), 'guest');

        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertTrue(\local_page_user_can_view_page($page), 'plain user');

        // A holder of the negated capability is turned away: the negation is read, not ignored.
        $this->setUser($this->user_holding('moodle/site:viewreports'));
        $this->assertFalse(\local_page_user_can_view_page($page), 'holder of the negated capability');

        // The administrator gets in by the site:config short-circuit above the access level.
        $this->setAdminUser();
        $this->assertTrue(\local_page_user_can_view_page($page), 'admin');

        // Control: the same capability written without the negation refuses the anonymous visitor.
        $positive = $this->pages()->create_page(['accesslevel' => 'moodle/site:viewreports']);
        $this->setUser(null);
        $this->assertFalse(\local_page_user_can_view_page($positive), 'anonymous, positive entry');
    }

    /**
     * Stores one real image in the ogimage area under a page's id.
     *
     * It is a real PNG, not text under an image's name, because the route refuses a file whose
     * content is not the image its name says: a refusal test holding text would pass on that refusal
     * whatever became of the gate it was written for. Its bytes are ogimage_png(), which is what
     * ask_ogimage_route() is told to expect.
     *
     * @param int $pageid Page id, which is the itemid of the ogimage area.
     * @param string $filename File name to store.
     * @param int|null $contextid Context to store it in; the system context when omitted.
     * @return void
     */
    private function store_ogimage(int $pageid, string $filename, ?int $contextid = null): void {
        get_file_storage()->create_file_from_string(
            [
                'contextid' => $contextid ?? \context_system::instance()->id,
                'component' => 'local_page',
                'filearea' => 'ogimage',
                'itemid' => $pageid,
                'filepath' => '/',
                'filename' => $filename,
            ],
            $this->ogimage_png()
        );
    }

    /**
     * The bytes of the image store_ogimage() stores.
     *
     * @return string A 4 x 3 PNG
     */
    private function ogimage_png(): string {
        return \local_page\tests\ogimage_fixture::png(4, 3);
    }

    /**
     * Ask the og:image route for a file, the way a client already holding one particular file asks.
     *
     * The request carries that file's ETag in If-None-Match, so a file that IS sent is answered 304 by
     * readfile_accel() before a byte is written or an output buffer touched, and with dontdie the call
     * returns null — where every refusal returns false. That is what lets a positive serve be
     * asserted at all, and it keeps a refusal test quiet if the guard it covers is removed: the file
     * that then reaches the send is answered 304 too, instead of its bytes being written into
     * PHPUnit's output. Name the bytes of the file the route would send; a different file reaching
     * the send is written out and fails the run rather than passing it.
     *
     * The send still calls header(), and a CLI process that has already printed PHPUnit's progress
     * line answers every header() with "Cannot modify header information". Exactly that warning is
     * swallowed while the route runs, and nothing else: any other warning falls through to PHP.
     *
     * @param \core\context $context Context the file is asked through.
     * @param array $args The path after the file area: item id, optional hash segment, file name.
     * @param string $content The bytes of the file the route would send, whose content hash is the ETag.
     * @return bool|null False for a refusal, null for a file sent.
     */
    private function ask_ogimage_route(\core\context $context, array $args, string $content): ?bool {
        return $this->ask_file_route($context, 'ogimage', $args, $content);
    }

    /**
     * Ask the file route for a file of either area, the way ask_ogimage_route() asks for an image.
     *
     * The If-None-Match idiom works for any stored file — readfile_accel() compares it with the
     * file's content hash — so a pagecontent file that IS sent answers null, with no byte written.
     *
     * @param \core\context $context Context the file is asked through.
     * @param string $filearea The file area: pagecontent or ogimage.
     * @param array $args The path after the file area: item id, optional segments, file name.
     * @param string $content The bytes of the file the route would send, whose content hash is the ETag.
     * @param bool $forcedownload What the address asks for, as pluginfile.php reads ?forcedownload=.
     * @return bool|null False for a refusal, null for a file sent.
     */
    private function ask_file_route(
        \core\context $context,
        string $filearea,
        array $args,
        string $content,
        bool $forcedownload = false
    ): ?bool {
        $_SERVER['HTTP_IF_NONE_MATCH'] = '"' . sha1($content) . '"';
        set_error_handler(
            static fn (int $errno, string $errstr): bool => str_starts_with($errstr, 'Cannot modify header information'),
            E_WARNING
        );
        try {
            return \local_page_pluginfile(null, null, $context, $filearea, $args, $forcedownload, ['dontdie' => true]);
        } finally {
            restore_error_handler();
            unset($_SERVER['HTTP_IF_NONE_MATCH']);
        }
    }

    /**
     * Ask the file route for a file that must be sent, and say whether it went out as a download.
     *
     * The disposition header cannot be read back in a CLI process (headers_list() is empty there),
     * so the probe reads the one other thing core's send_file() does for an attachment only: it calls
     * \core_form\util::form_download_complete(), which, for a request that looks like a posted
     * QuickForm, calls sesskey(), and sesskey() mints a key when the session has none. So the key is
     * removed, the QuickForm marker posted, and a key present afterwards means the file was sent as
     * an attachment. The probe first shows that a request without the marker mints no key on the same
     * path, so nothing else on it can pass for a download.
     *
     * @param \core\context $context Context the file is asked through.
     * @param array $args The path after the file area: item id, file name.
     * @param string $content The bytes of the file the route would send.
     * @param bool $forcedownload What the address asks for.
     * @return bool True when the file was sent as a download, false when it was sent inline.
     */
    private function sent_as_download(\core\context $context, array $args, string $content, bool $forcedownload): bool {
        global $USER;

        /*
         * The path itself may mint a key the first time a test walks it (the category read rule does,
         * through core's category cache), which would read as a download. Walk it once without the
         * marker, then show a second walk without the marker mints nothing: only then does a key
         * after the marked request belong to the download.
         */
        unset($USER->sesskey);
        $this->assertNull($this->ask_file_route($context, 'pagecontent', $args, $content, $forcedownload), 'warm-up: sent');
        unset($USER->sesskey);
        $this->assertNull($this->ask_file_route($context, 'pagecontent', $args, $content, $forcedownload), 'control: sent');
        $this->assertTrue(empty($USER->sesskey), 'control: the path mints no session key by itself');

        unset($USER->sesskey);
        $_POST['_qf__local_page_download_probe'] = 1;
        try {
            $answer = $this->ask_file_route($context, 'pagecontent', $args, $content, $forcedownload);
        } finally {
            unset($_POST['_qf__local_page_download_probe']);
        }
        $this->assertNull($answer, 'the file is sent');

        return !empty($USER->sesskey);
    }

    /**
     * Stores one file in the pagecontent area of a context, under an item id.
     *
     * @param int $contextid Context to store it in.
     * @param int $itemid Item id: the id of the page the file belongs to.
     * @param string $filename File name to store.
     * @param string $content The file's bytes.
     * @return void
     */
    private function store_pagecontent_file(
        int $contextid,
        int $itemid,
        string $filename,
        string $content = 'not really a png'
    ): void {
        get_file_storage()->create_file_from_string(
            [
                'contextid' => $contextid,
                'component' => 'local_page',
                'filearea' => 'pagecontent',
                'itemid' => $itemid,
                'filepath' => '/',
                'filename' => $filename,
            ],
            $content
        );
    }

    /**
     * Publication states and whether the og:image of such a page may be served.
     *
     * A date offset of 0 leaves the field at 0, which means "no bound"; any other value is an
     * offset from now.
     *
     * @return array[] status, pagedate offset, enddate offset, deleted flag, expected result.
     */
    public static function ogimage_servability_provider(): array {
        return [
            'live, no window' => ['live', 0, 0, 0, true],
            'live, inside its window' => ['live', -HOURSECS, HOURSECS, 0, true],
            'draft' => ['draft', 0, 0, 0, false],
            'archived' => ['archived', 0, 0, 0, false],
            'deleted' => ['live', 0, 0, 1, false],
            'not yet started' => ['live', HOURSECS, 0, 0, false],
            'expired' => ['live', 0, -HOURSECS, 0, false],
            'draft inside a window' => ['draft', -HOURSECS, HOURSECS, 0, false],
        ];
    }

    /**
     * The og:image gate answers the same to an anonymous scraper and to an administrator.
     *
     * The anonymous leg runs under forcelogin, which is the state a link-preview fetch actually
     * arrives in on a closed site, and which makes every has_capability() call answer false. The
     * two legs must agree, because the gate is not supposed to read a capability at all.
     *
     * @param string $status Stored status value.
     * @param int $startoffset Offset from now for pagedate, or 0 for no bound.
     * @param int $endoffset Offset from now for enddate, or 0 for no bound.
     * @param int $deleted Soft-delete flag.
     * @param bool $expected Whether the image should be servable.
     * @return void
     */
    #[DataProvider('ogimage_servability_provider')]
    public function test_ogimage_servability_by_publication_state(
        string $status,
        int $startoffset,
        int $endoffset,
        int $deleted,
        bool $expected
    ): void {
        global $CFG;

        $this->resetAfterTest();

        $now = time();
        $page = $this->pages()->create_page([
            'status' => $status,
            'pagedate' => $startoffset === 0 ? 0 : $now + $startoffset,
            'enddate' => $endoffset === 0 ? 0 : $now + $endoffset,
            'deleted' => $deleted,
        ]);

        $CFG->forcelogin = 1;
        $this->setUser(null);
        $this->assertSame($expected, \local_page_ogimage_is_servable($page), 'anonymous under forcelogin');

        $CFG->forcelogin = 0;
        $this->setAdminUser();
        $this->assertSame($expected, \local_page_ogimage_is_servable($page), 'administrator');
    }

    /**
     * A row that was never persisted has no servable image.
     *
     * @return void
     */
    public function test_ogimage_servability_needs_a_persisted_row(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $page = $this->pages()->create_page();

        // Control: the very same row IS servable while it carries its id.
        $this->assertTrue(\local_page_ogimage_is_servable($page));

        $unsaved = clone $page;
        $unsaved->id = 0;
        $this->assertFalse(\local_page_ogimage_is_servable($unsaved));
    }

    /**
     * The image of a page reaches only somebody who may read the page.
     *
     * Each page is live and inside its window, so the state half (local_page_ogimage_is_servable())
     * answers true for all of them, and every refusal below is the reader half's. Each refusal sits
     * beside the same image served to a reader the page admits, and a page with no restriction on
     * the reader is still served to an anonymous visitor: the gate is the page's rule, not a login.
     *
     * @return void
     */
    public function test_the_ogimage_route_serves_an_image_only_to_a_reader_of_its_page(): void {
        global $CFG;

        $this->resetAfterTest();
        $CFG->forcelogin = 0;

        $system = \context_system::instance();
        $png = $this->ogimage_png();
        $open = $this->pages()->create_page();
        $loggedin = $this->pages()->create_page(['onlyloggedin' => 1]);
        $restricted = $this->pages()->create_page(['accesslevel' => 'moodle/site:viewparticipants']);
        foreach ([$open, $loggedin, $restricted] as $page) {
            $this->store_ogimage((int) $page->id, 'og.png');
            $this->assertTrue(\local_page_ogimage_is_servable($page), 'control: the state half lets it through');
        }
        $ask = fn (\stdClass $page): ?bool => $this->ask_ogimage_route($system, [(int) $page->id, sha1($png), 'og.png'], $png);

        $this->setUser(null);
        $this->assertNull($ask($open), 'anonymous: a page anybody may read');
        $this->assertFalse($ask($loggedin), 'anonymous: a page for logged-in users');
        $this->assertFalse(
            $this->ask_ogimage_route($system, [(int) $loggedin->id, 'og.png'], $png),
            'anonymous: a page for logged-in users, at the flat address'
        );
        $this->assertFalse($ask($restricted), 'anonymous: a page with an access level');

        $this->setGuestUser();
        $this->assertFalse($ask($loggedin), 'guest: a page for logged-in users');

        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertNull($ask($loggedin), 'control: a logged-in user, a page for logged-in users');
        $this->assertFalse($ask($restricted), 'a user without the capability');

        $this->setUser($this->user_holding('moodle/site:viewparticipants'));
        $this->assertNull($ask($restricted), 'control: a holder of the capability');
    }

    /**
     * A category page's image is refused to a visitor while its category is not public.
     *
     * The real predicate runs, as the route calls it: on a site without local_unlistedcourses the
     * adapter fails closed, and where it is installed a fresh category is not public. A logged-in
     * user reading the same image through the same context is the control.
     *
     * @return void
     */
    public function test_a_category_pages_image_is_refused_to_a_visitor_outside_a_public_category(): void {
        global $CFG;

        $this->resetAfterTest();
        $CFG->forcelogin = 0;
        $predicate = \local_page\local\publicaccess::PREDICATE;
        if (class_exists($predicate)) {
            // Memoised per category id for the request, and ids repeat between tests.
            $predicate::reset_caches();
        }

        $categoryid = (int) $this->getDataGenerator()->create_category()->id;
        $context = \core\context\coursecat::instance($categoryid);
        $page = $this->pages()->create_category_page($categoryid);
        $this->store_ogimage((int) $page->id, 'og.png', (int) $context->id);
        $png = $this->ogimage_png();
        $args = [(int) $page->id, sha1($png), 'og.png'];
        $this->assertTrue(\local_page_ogimage_is_servable($page), 'control: the state half lets it through');

        $this->setUser(null);
        $this->assertFalse($this->ask_ogimage_route($context, $args, $png), 'anonymous visitor');

        $this->setGuestUser();
        $this->assertFalse($this->ask_ogimage_route($context, $args, $png), 'guest');

        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertNull($this->ask_ogimage_route($context, $args, $png), 'control: a logged-in user');
    }

    /**
     * An item id segment that is not all digits is refused, not cast to the page id it starts with.
     *
     * @return void
     */
    public function test_the_ogimage_route_refuses_an_item_id_that_is_not_digits(): void {
        $this->resetAfterTest();

        $system = \context_system::instance();
        $page = $this->pages()->create_page();
        $this->store_ogimage((int) $page->id, 'og.png');
        $png = $this->ogimage_png();

        // Control: the image is served under its own id.
        $this->assertNull($this->ask_ogimage_route($system, [(string) $page->id, 'og.png'], $png));

        foreach ([$page->id . 'x', $page->id . '.0', ' ' . $page->id, '-' . $page->id] as $itemid) {
            $this->assertFalse($this->ask_ogimage_route($system, [$itemid, 'og.png'], $png), "item id '{$itemid}'");
        }
    }

    /**
     * A page file's item id segment that is not all digits is refused, not cast to the page id it starts with.
     *
     * @return void
     */
    public function test_the_pagecontent_route_refuses_an_item_id_that_is_not_digits(): void {
        $this->resetAfterTest();

        $system = \context_system::instance();
        $page = $this->pages()->create_page();
        $this->store_pagecontent_file((int) $system->id, (int) $page->id, 'notes.txt', 'Notes');
        $this->setUser($this->getDataGenerator()->create_user());

        // Control: the file is served under its own id.
        $this->assertNull($this->ask_file_route($system, 'pagecontent', [(string) $page->id, 'notes.txt'], 'Notes'));

        foreach ([$page->id . 'x', $page->id . '.0', ' ' . $page->id, '-' . $page->id] as $itemid) {
            $this->assertFalse(
                $this->ask_file_route($system, 'pagecontent', [$itemid, 'notes.txt'], 'Notes'),
                "item id '{$itemid}'"
            );
        }
    }

    /**
     * A category page's embedded file is always sent as a download; a site page's follows the address.
     *
     * A category author does not hold RISK_XSS and the editor takes any file type, so an HTML file
     * shown inline would run its script on this site for every reader. The site page is the control
     * twice over: the same kind of file goes out inline when the address does not ask for a
     * download, which shows nothing else on the path makes the probe answer true, and it goes out as
     * a download when the address asks, which shows the probe can see one.
     *
     * @return void
     */
    public function test_a_category_pages_file_is_always_sent_as_a_download(): void {
        $this->resetAfterTest();

        $html = '<script>alert(document.cookie)</script>';
        $categoryid = (int) $this->getDataGenerator()->create_category()->id;
        $categorycontext = \core\context\coursecat::instance($categoryid);
        $categorypage = $this->pages()->create_category_page($categoryid);
        $this->store_pagecontent_file((int) $categorycontext->id, (int) $categorypage->id, 'evil.html', $html);

        $system = \context_system::instance();
        $sitepage = $this->pages()->create_page();
        $this->store_pagecontent_file((int) $system->id, (int) $sitepage->id, 'page.html', $html);

        $this->setUser($this->getDataGenerator()->create_user());

        $this->assertTrue(
            $this->sent_as_download($categorycontext, [(int) $categorypage->id, 'evil.html'], $html, false),
            'a category page\'s file, the address asking for nothing'
        );
        $this->assertTrue(
            $this->sent_as_download($categorycontext, [(int) $categorypage->id, 'evil.html'], $html, true),
            'a category page\'s file, the address asking for a download'
        );

        $this->assertFalse(
            $this->sent_as_download($system, [(int) $sitepage->id, 'page.html'], $html, false),
            'control: a site page\'s file goes out inline'
        );
        $this->assertTrue(
            $this->sent_as_download($system, [(int) $sitepage->id, 'page.html'], $html, true),
            'control: the probe sees a download the address asked for'
        );
    }

    /**
     * The download decision itself: always for a category page, the address's choice for a site page.
     *
     * @return void
     */
    public function test_the_download_decision_follows_the_pages_context(): void {
        $this->resetAfterTest();

        $categorypage = $this->pages()->create_category_page((int) $this->getDataGenerator()->create_category()->id);
        $sitepage = $this->pages()->create_page();

        $this->assertTrue(\local_page_pagecontent_forcedownload($categorypage, false));
        $this->assertTrue(\local_page_pagecontent_forcedownload($categorypage, true));
        $this->assertFalse(\local_page_pagecontent_forcedownload($sitepage, false));
        $this->assertTrue(\local_page_pagecontent_forcedownload($sitepage, true));
    }

    /**
     * An H5P file is handed to core's embed page whatever the case of its extension.
     *
     * Under PHPUnit redirect() throws redirecterrordetected, which is how the hand-over is seen. A
     * file with any other extension is served, which is the control that the route reached the file.
     *
     * @return void
     */
    public function test_an_h5p_file_is_handed_to_the_embed_page_whatever_the_case_of_its_extension(): void {
        $this->resetAfterTest();

        $system = \context_system::instance();
        $page = $this->pages()->create_page();
        foreach (['lower.h5p', 'upper.H5P', 'mixed.H5p', 'body.png'] as $filename) {
            $this->store_pagecontent_file((int) $system->id, (int) $page->id, $filename, "bytes of {$filename}");
        }

        $this->assertNull(
            $this->ask_file_route($system, 'pagecontent', [(int) $page->id, 'body.png'], 'bytes of body.png'),
            'control: another file is served'
        );

        foreach (['lower.h5p', 'upper.H5P', 'mixed.H5p'] as $filename) {
            try {
                $this->ask_file_route($system, 'pagecontent', [(int) $page->id, $filename], "bytes of {$filename}");
                $this->fail("{$filename}: was not handed to the embed page");
            } catch (\moodle_exception $e) {
                $this->assertSame('redirecterrordetected', $e->errorcode, $filename);
            }
        }
    }

    /**
     * pluginfile.php will not hand out the og:image of a page that is not published.
     *
     * The control here is that the file really is in the area, and that it is a real image, so the
     * refusal is the publication gate's and not a missing file or the content check. The positive
     * direction is test_the_ogimage_route_serves_the_hashed_and_the_flat_address().
     *
     * @return void
     */
    public function test_the_ogimage_pluginfile_branch_refuses_unpublished_pages(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $context = \context_system::instance();
        $fs = get_file_storage();

        $refused = [
            'draft' => $this->pages()->create_page(['status' => 'draft']),
            'archived' => $this->pages()->create_page(['status' => 'archived']),
            'deleted' => $this->pages()->create_page(['deleted' => 1]),
            'expired' => $this->pages()->create_page(['enddate' => time() - DAYSECS]),
        ];

        foreach ($refused as $label => $page) {
            $this->store_ogimage((int) $page->id, 'og.png');

            /*
             * Control: the file really is stored under that itemid, so what the call below runs
             * into is the servability gate and not a missing file.
             */
            $this->assertNotEmpty(
                $fs->get_file($context->id, 'local_page', 'ogimage', (int) $page->id, '/', 'og.png'),
                "{$label}: the fixture file is in the area"
            );

            $this->assertFalse(
                $this->ask_ogimage_route($context, [(int) $page->id, 'og.png'], $this->ogimage_png()),
                "{$label}: pluginfile refuses the image"
            );
        }

        // An itemid naming no row at all is refused before the file store is consulted.
        $this->assertFalse(
            $this->ask_ogimage_route($context, [(int) $refused['draft']->id + 100000, 'og.png'], $this->ogimage_png()),
            'unknown itemid'
        );
    }

    /**
     * The og:image route serves the hashed address the head tags hand out, and upstream's flat one.
     *
     * A POSITIVE serve can be asserted because the request carries the file's own ETag: see
     * ask_ogimage_route() for how a sent file is told from a refused one without a byte written.
     *
     * @return void
     */
    public function test_the_ogimage_route_serves_the_hashed_and_the_flat_address(): void {
        $this->resetAfterTest();

        $system = \context_system::instance();
        $page = $this->pages()->create_page();
        $png = \local_page\tests\ogimage_fixture::png(4, 3);
        \local_page\tests\ogimage_fixture::store($system, (int) $page->id, $png, 'og.png');

        $addresses = [
            'hashed' => [(int) $page->id, sha1($png), 'og.png'],
            'flat' => [(int) $page->id, 'og.png'],
        ];

        foreach ($addresses as $label => $args) {
            $this->assertNull($this->ask_ogimage_route($system, $args, $png), "{$label}: the image is sent");
        }

        // Control: a segment that is not a content hash is refused, not ignored.
        $this->assertFalse($this->ask_ogimage_route($system, [(int) $page->id, 'other', 'og.png'], $png));
    }

    /**
     * The hashed address meets the same gates as the flat one: publication state and context.
     *
     * Read as an administrator, whom the read rule admits to every page: a draft is then refused by
     * the publication gate alone, which is the gate this test is about.
     *
     * @return void
     */
    public function test_the_hashed_ogimage_address_meets_the_same_gates(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $system = \context_system::instance();
        $category = $this->getDataGenerator()->create_category();
        $categorycontext = \core\context\coursecat::instance((int) $category->id);
        $png = \local_page\tests\ogimage_fixture::png(4, 3);

        $draft = $this->pages()->create_page(['status' => 'draft']);
        $draftfile = \local_page\tests\ogimage_fixture::store($system, (int) $draft->id, $png, 'og.png');

        // A published page, its image stored in the OTHER context from the one it belongs to.
        $sitepage = $this->pages()->create_page();
        $foreignfile = \local_page\tests\ogimage_fixture::store($categorycontext, (int) $sitepage->id, $png, 'og.png');

        // Controls: both files are in the areas asked, and the second page is published.
        $this->assertSame((int) $draft->id, (int) $draftfile->get_itemid());
        $this->assertSame((int) $sitepage->id, (int) $foreignfile->get_itemid());
        $this->assertTrue(\local_page_ogimage_is_servable($sitepage));

        $this->assertFalse(
            $this->ask_ogimage_route($system, [(int) $draft->id, sha1($png), 'og.png'], $png),
            'a draft page\'s image, at its hashed address'
        );
        $this->assertFalse(
            $this->ask_ogimage_route($categorycontext, [(int) $sitepage->id, sha1($png), 'og.png'], $png),
            'a site-wide page\'s image through a category context, at its hashed address'
        );
    }

    /**
     * The route refuses a file whose content is not the image its name says, and serves the one that is.
     *
     * The files sit side by side in the area of one published page, so the publication and the
     * context gates answer the same for all of them and only the file itself tells them apart. The
     * .png ones are typed image/png by their name; the SVG is what an author could upload as
     * cover.png, which the extension check alone would let through. The same SVG under its own name is
     * refused by name: core counts an SVG as a web image, so the content check alone would pass it.
     *
     * @return void
     */
    public function test_the_ogimage_route_refuses_a_file_that_is_not_the_image_its_name_says(): void {
        $this->resetAfterTest();

        $system = \context_system::instance();
        $page = $this->pages()->create_page();
        $png = \local_page\tests\ogimage_fixture::png(4, 3);
        $svg = \local_page\tests\ogimage_fixture::svg();

        $files = [
            'og.png' => $png,
            'script.png' => $svg,
            'text.png' => 'not really a png',
            'script.svg' => $svg,
        ];
        foreach ($files as $filename => $content) {
            \local_page\tests\ogimage_fixture::store($system, (int) $page->id, $content, $filename);
        }

        // Control: the real image is served, at both of its addresses.
        $this->assertNull($this->ask_ogimage_route($system, [(int) $page->id, sha1($png), 'og.png'], $png));
        $this->assertNull($this->ask_ogimage_route($system, [(int) $page->id, 'og.png'], $png));

        foreach (['script.png', 'text.png', 'script.svg'] as $filename) {
            $content = $files[$filename];
            $this->assertFalse(
                $this->ask_ogimage_route($system, [(int) $page->id, sha1($content), $filename], $content),
                "{$filename}, at its hashed address"
            );
            $this->assertFalse(
                $this->ask_ogimage_route($system, [(int) $page->id, $filename], $content),
                "{$filename}, at its flat address"
            );
        }
    }

    /**
     * The write-path re-check hands back the stored row for a holder of the editing capability.
     *
     * @return void
     */
    public function test_require_editable_page_returns_the_stored_row(): void {
        $this->resetAfterTest();
        $this->setUser($this->user_holding('local/page:addpages'));

        $page = $this->pages()->create_page();

        $row = \local_page_require_editable_page((int) $page->id);
        $this->assertNotNull($row);
        $this->assertSame((int) $page->id, (int) $row->id);

        // A new page has no row to read, so only the capability is checked.
        $this->assertNull(\local_page_require_editable_page(0));
    }

    /**
     * A missing or soft-deleted id is refused, so a deleted page cannot be edited back to life.
     *
     * @return void
     */
    public function test_require_editable_page_refuses_a_missing_or_deleted_row(): void {
        $this->resetAfterTest();
        $this->setUser($this->user_holding('local/page:addpages'));

        $live = $this->pages()->create_page();
        $deleted = $this->pages()->create_page(['deleted' => 1]);

        /*
         * Control: the same call succeeds for a live row in this very session, so the two refusals
         * below are the row lookup and not the capability check behind it.
         */
        $this->assertNotNull(\local_page_require_editable_page((int) $live->id));

        $cases = [
            'missing' => (int) $live->id + 100000,
            'deleted' => (int) $deleted->id,
        ];

        foreach ($cases as $label => $id) {
            try {
                \local_page_require_editable_page($id);
                $this->fail("{$label}: expected the call to throw");
            } catch (\moodle_exception $e) {
                $this->assertSame('pagenotfound', $e->errorcode, $label);
            }
        }
    }

    /**
     * The write-path re-check demands the editing capability, for an existing and a new page alike.
     *
     * @return void
     */
    public function test_require_editable_page_demands_the_editing_capability(): void {
        $this->resetAfterTest();

        $page = $this->pages()->create_page();

        /*
         * Control: a holder gets the row and a null, so what the plain user meets below is the
         * capability and not something else about the call.
         */
        $this->setUser($this->user_holding('local/page:addpages'));
        $this->assertNotNull(\local_page_require_editable_page((int) $page->id));
        $this->assertNull(\local_page_require_editable_page(0));

        $this->setUser($this->getDataGenerator()->create_user());

        $refusals = 0;
        foreach (['existing page' => (int) $page->id, 'new page' => 0] as $label => $id) {
            try {
                \local_page_require_editable_page($id);
            } catch (\required_capability_exception $e) {
                $refusals++;
                continue;
            }
            $this->fail("{$label}: expected the call to throw");
        }

        $this->assertSame(2, $refusals);
    }
    /**
     * The editor-preview branch is evaluated at the page's OWN context.
     *
     * Previewing unpublished content is the editing right seen from the reader's side, so it has
     * to follow the same split the editing capabilities do: whoever authors a category's pages
     * previews that category's drafts, and nobody else's.
     *
     * @return void
     */
    public function test_the_preview_branch_is_evaluated_at_the_pages_own_context(): void {
        $this->resetAfterTest();

        $cata = $this->getDataGenerator()->create_category();
        $catb = $this->getDataGenerator()->create_category();
        $ctxa = \core\context\coursecat::instance($cata->id);

        $draftina = $this->pages()->create_category_page((int) $cata->id, ['status' => 'draft']);
        $draftinb = $this->pages()->create_category_page((int) $catb->id, ['status' => 'draft']);
        $sitedraft = $this->pages()->create_page(['status' => 'draft']);

        $this->setUser($this->user_holding_at('local/page:managecategorypages', $ctxa));
        $this->assertTrue(\local_page_user_can_view_page($draftina), 'category manager: own category');
        $this->assertFalse(\local_page_user_can_view_page($draftinb), 'category manager: sibling category');
        $this->assertFalse(\local_page_user_can_view_page($sitedraft), 'category manager: site-wide page');

        /*
         * Control, and the mirror image of the three assertions above: the site-wide editor sees
         * the site-wide draft and NOT the category one. Without this half, a predicate that simply
         * refused every category page would pass the first three.
         */
        $this->setUser($this->user_holding('local/page:addpages'));
        $this->assertTrue(\local_page_user_can_view_page($sitedraft), 'site editor: site-wide page');
        $this->assertFalse(\local_page_user_can_view_page($draftina), 'site editor: category page');
    }

    /**
     * The write-path re-check demands the capability of the row's own context.
     *
     * @return void
     */
    public function test_require_editable_page_is_scoped_to_the_pages_own_context(): void {
        $this->resetAfterTest();

        $cata = $this->getDataGenerator()->create_category();
        $catb = $this->getDataGenerator()->create_category();
        $ctxa = \core\context\coursecat::instance($cata->id);

        $pagea = $this->pages()->create_category_page((int) $cata->id);
        $pageb = $this->pages()->create_category_page((int) $catb->id);
        $sitepage = $this->pages()->create_page();

        $this->setUser($this->user_holding_at('local/page:managecategorypages', $ctxa));

        // Control: the manager of category A may edit category A's page.
        $row = \local_page_require_editable_page((int) $pagea->id);
        $this->assertNotNull($row);
        $this->assertSame((int) $pagea->id, (int) $row->id);

        $refused = ['sibling category' => (int) $pageb->id, 'site-wide page' => (int) $sitepage->id];
        foreach ($refused as $label => $pageid) {
            try {
                \local_page_require_editable_page($pageid);
                $this->fail("{$label}: expected the call to throw");
            } catch (\required_capability_exception $e) {
                $this->assertInstanceOf(\required_capability_exception::class, $e, $label);
            }
        }

        // And the site-wide editor is the mirror image: their own page yes, the category one no.
        $this->setUser($this->user_holding('local/page:addpages'));
        $this->assertNotNull(\local_page_require_editable_page((int) $sitepage->id));

        try {
            \local_page_require_editable_page((int) $pagea->id);
            $this->fail('site editor: expected the call to throw for a category page');
        } catch (\required_capability_exception $e) {
            $this->assertInstanceOf(\required_capability_exception::class, $e);
        }
    }

    /**
     * For a new page the re-check reads the context it is to be created in.
     *
     * There is no row to derive it from yet, so this is the one case where the posted value is
     * what is checked — which is exactly why it is checked rather than trusted.
     *
     * @return void
     */
    public function test_require_editable_page_checks_the_posted_context_for_a_new_page(): void {
        $this->resetAfterTest();

        $cata = $this->getDataGenerator()->create_category();
        $catb = $this->getDataGenerator()->create_category();
        $ctxa = \core\context\coursecat::instance($cata->id);
        $ctxb = \core\context\coursecat::instance($catb->id);

        $this->setUser($this->user_holding_at('local/page:managecategorypages', $ctxa));

        // Control: a new page in the category this user manages is allowed.
        $this->assertNull(\local_page_require_editable_page(0, (int) $ctxa->id));

        $refused = ['sibling category' => (int) $ctxb->id, 'site-wide scope' => 0];
        foreach ($refused as $label => $contextid) {
            try {
                \local_page_require_editable_page(0, $contextid);
                $this->fail("{$label}: expected the call to throw");
            } catch (\required_capability_exception $e) {
                $this->assertInstanceOf(\required_capability_exception::class, $e, $label);
            }
        }

        // The site-wide editor, again in mirror image.
        $this->setUser($this->user_holding('local/page:addpages'));
        $this->assertNull(\local_page_require_editable_page(0, 0));

        try {
            \local_page_require_editable_page(0, (int) $ctxa->id);
            $this->fail('site editor: expected the call to throw for a category scope');
        } catch (\required_capability_exception $e) {
            $this->assertInstanceOf(\required_capability_exception::class, $e);
        }
    }

    /**
     * A category page's embedded files are served through its own context and item id, and nowhere else.
     *
     * The fixture deliberately stores the same file name under the same item id in a second
     * category's context. The plugin never writes that on purpose — a page's files only ever go to
     * the page's own context — but a move interrupted part-way or made by hand can leave such a file,
     * and it is what makes the contextid clause in the lookup load-bearing instead of incidental:
     * without it the row is found by id alone and this context serves it.
     *
     * Only refusals are asserted through local_page_pluginfile(). The positive direction is held by
     * the controls, which show the page viewable and each fixture file really present in the area
     * the call is refusing to read from.
     *
     * @return void
     */
    public function test_the_pagecontent_file_route_is_scoped_to_the_pages_own_context(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        $fs = get_file_storage();
        $system = \context_system::instance();

        $cata = $this->getDataGenerator()->create_category();
        $catb = $this->getDataGenerator()->create_category();
        $ctxa = \core\context\coursecat::instance($cata->id);
        $ctxb = \core\context\coursecat::instance($catb->id);

        $page = $this->pages()->create_category_page((int) $cata->id);
        $itemid = (int) $page->id;

        $this->store_pagecontent_file((int) $ctxa->id, $itemid, 'body.png');
        $this->store_pagecontent_file((int) $ctxb->id, $itemid, 'body.png');

        // Controls: the page is viewable, and both fixture files really are where they were put.
        $this->assertTrue(\local_page_user_can_view_page($page));
        $this->assertNotEmpty($fs->get_file($ctxa->id, 'local_page', 'pagecontent', $itemid, '/', 'body.png'));
        $this->assertNotEmpty($fs->get_file($ctxb->id, 'local_page', 'pagecontent', $itemid, '/', 'body.png'));

        // A context the page does not belong to may not serve it, file or no file.
        $this->assertFalse(
            \local_page_pluginfile(null, null, $ctxb, 'pagecontent', [$itemid, 'body.png'], false, ['dontdie' => true]),
            'sibling category context'
        );

        // Nor may the system context through item id 0, which names no page.
        $this->assertFalse(
            \local_page_pluginfile(null, null, $system, 'pagecontent', [0, 'body.png'], false, ['dontdie' => true]),
            'system context, legacy item id'
        );

        // An item id naming no page of this context is refused before the file store is consulted.
        $this->assertFalse(
            \local_page_pluginfile(null, null, $ctxa, 'pagecontent', [$itemid + 100000, 'body.png'], false, ['dontdie' => true]),
            'unknown item id'
        );

        // And once the page is soft-deleted its own context stops serving it too.
        $DB->set_field('local_page', 'deleted', 1, ['id' => $itemid]);
        $this->assertFalse(
            \local_page_pluginfile(null, null, $ctxa, 'pagecontent', [$itemid, 'body.png'], false, ['dontdie' => true]),
            'own context, page deleted'
        );
    }

    /**
     * An og:image is served only through the context of the page the item id names.
     *
     * Page ids are unique across the whole table, so the item id alone says nothing about which
     * context may hand the file out. Both directions are asserted, and both fixtures put a real
     * file in the area being asked — otherwise the refusal would only be a missing file.
     *
     * @return void
     */
    public function test_the_ogimage_file_route_refuses_a_row_from_another_context(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $fs = get_file_storage();
        $system = \context_system::instance();

        $category = $this->getDataGenerator()->create_category();
        $categorycontext = \core\context\coursecat::instance($category->id);

        $sitepage = $this->pages()->create_page();
        $categorypage = $this->pages()->create_category_page((int) $category->id);

        // Each page's image, deliberately stored in the OTHER page's context.
        $this->store_ogimage((int) $sitepage->id, 'og.png', (int) $categorycontext->id);
        $this->store_ogimage((int) $categorypage->id, 'og.png', (int) $system->id);

        // Controls: both rows are published, and both fixture files are in the areas being asked.
        $this->assertTrue(\local_page_ogimage_is_servable($sitepage));
        $this->assertTrue(\local_page_ogimage_is_servable($categorypage));
        $this->assertNotEmpty(
            $fs->get_file($categorycontext->id, 'local_page', 'ogimage', (int) $sitepage->id, '/', 'og.png')
        );
        $this->assertNotEmpty(
            $fs->get_file($system->id, 'local_page', 'ogimage', (int) $categorypage->id, '/', 'og.png')
        );

        $this->assertFalse(
            $this->ask_ogimage_route($categorycontext, [(int) $sitepage->id, 'og.png'], $this->ogimage_png()),
            'a category context may not serve a site-wide page image'
        );

        $this->assertFalse(
            $this->ask_ogimage_route($system, [(int) $categorypage->id, 'og.png'], $this->ogimage_png()),
            'the system context may not serve a category page image'
        );
    }

    /**
     * A page whose stored context no longer exists has no image to give, and the route says so quietly.
     *
     * The row is looked up in the context asked, so a row pointing at a context that is gone never
     * reaches the read rule, which would fail to resolve that context. The control serves the same
     * image while the row still names its own context, so the refusal is the lookup's and not a
     * missing file.
     *
     * @return void
     */
    public function test_the_ogimage_route_refuses_a_row_whose_context_is_gone(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        $category = $this->getDataGenerator()->create_category();
        $categorycontext = \core\context\coursecat::instance((int) $category->id);
        $page = $this->pages()->create_category_page((int) $category->id);
        $this->store_ogimage((int) $page->id, 'og.png', (int) $categorycontext->id);

        // Control: the image is served while the row names its own context.
        $this->assertNull($this->ask_ogimage_route($categorycontext, [(int) $page->id, 'og.png'], $this->ogimage_png()));

        $gone = (int) $DB->get_field_sql('SELECT MAX(id) FROM {context}') + 1000;
        $DB->set_field('local_page', 'contextid', $gone, ['id' => (int) $page->id]);

        $this->assertFalse(
            $this->ask_ogimage_route($categorycontext, [(int) $page->id, 'og.png'], $this->ogimage_png()),
            'a row whose stored context is gone'
        );
    }

    /**
     * A posted context never moves a page that already exists.
     *
     * The hidden field travels through the browser. Honouring it on an existing row would let a
     * page be moved into a context whose capability was never checked when the form was rendered
     * — and out of the reach of the one that was.
     *
     * @return void
     */
    public function test_a_posted_context_never_moves_an_existing_page(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $category = $this->getDataGenerator()->create_category();
        $categorycontext = \core\context\coursecat::instance($category->id);
        $system = \context_system::instance();

        $sitepage = $this->pages()->create_page();
        $categorypage = $this->pages()->create_category_page((int) $category->id);

        // An existing row keeps its own context whatever the form posted.
        $this->assertSame(
            (int) $system->id,
            (int) \local_page_save_target_context($sitepage, (int) $categorycontext->id)->id,
            'a site-wide page posted with a category context'
        );
        $this->assertSame(
            (int) $categorycontext->id,
            (int) \local_page_save_target_context($categorypage, 0)->id,
            'a category page posted with the site-wide scope'
        );

        /*
         * Control: with no row — a new page — the posted value IS what decides, so the two
         * assertions above are the row winning and not the argument being ignored altogether.
         */
        $this->assertSame((int) $categorycontext->id, (int) \local_page_save_target_context(null, (int) $categorycontext->id)->id);
        $this->assertSame((int) $system->id, (int) \local_page_save_target_context(null, 0)->id);
    }

    /**
     * A category page reaches a visitor only when its category is public; nobody else is asked.
     *
     * The page is live and open to visitors by its own rules, so every refusal below can only be the
     * category's. Each one sits beside the same page admitted once the double calls the category
     * public, which is what separates the clause from a predicate that has started refusing
     * everything. Whether the category is public comes from \local_page\tests\public_predicate,
     * because local_unlistedcourses, which gives the real answer, need not be installed.
     *
     * @return void
     */
    public function test_a_category_page_reaches_a_visitor_only_when_its_category_is_public(): void {
        global $CFG;

        $this->resetAfterTest();
        $CFG->forcelogin = 1;
        $categoryid = (int) $this->getDataGenerator()->create_category()->id;
        $page = $this->pages()->create_category_page($categoryid);
        $sitepage = $this->pages()->create_page();
        $double = \local_page\tests\public_predicate::class;

        foreach (['anonymous', 'guest'] as $label) {
            if ($label === 'guest') {
                $this->setGuestUser();
            } else {
                $this->setUser(null);
            }

            $double::reset([]);
            $this->assertFalse(\local_page_user_can_view_page($page, $double), "{$label}: category not public");
            $this->assertSame(1, $double::calls(), "{$label}: the refusal was the predicate's");

            $double::reset([$categoryid]);
            $this->assertTrue(\local_page_user_can_view_page($page, $double), "{$label}: control, category public");
        }

        // A logged-in user reads the page in a category that is not public, and is never asked about.
        $double::reset([]);
        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertTrue(\local_page_user_can_view_page($page, $double), 'user: category page');
        $this->assertTrue(\local_page_user_can_view_page($sitepage, $double), 'user: site-wide page');
        $this->assertSame(0, $double::calls(), 'user: never asked');

        // A site-wide page belongs to no category, so a visitor reads it without the question.
        $this->setUser(null);
        $this->assertTrue(\local_page_user_can_view_page($sitepage, $double), 'anonymous: site-wide page');
        $this->assertSame(0, $double::calls(), 'anonymous: never asked about a site-wide page');
    }

    /**
     * A category page's embedded file is refused to a visitor while its category is not public.
     *
     * local_page_pluginfile() cannot take a predicate, so this runs the real one: on a site without
     * local_unlistedcourses the adapter fails closed, and where the plugin is installed a fresh
     * category is simply not public. Either way the refusal is the category's, and the controls say
     * so: the file really is in the area, and the page's own rules admit a visitor once a double
     * calls the category public. Where local_unlistedcourses is installed, the category is then made
     * public for real and the same visitor may read the page through the default predicate, which
     * is the call the route makes.
     *
     * @return void
     */
    public function test_a_category_pages_file_is_refused_to_a_visitor_outside_a_public_category(): void {
        global $CFG;

        $this->resetAfterTest();
        $CFG->forcelogin = 1;
        $predicate = \local_page\local\publicaccess::PREDICATE;
        if (class_exists($predicate)) {
            // Memoised per category id for the request, and ids repeat between tests.
            $predicate::reset_caches();
        }

        $categoryid = (int) $this->getDataGenerator()->create_category()->id;
        $context = \core\context\coursecat::instance($categoryid);
        $page = $this->pages()->create_category_page($categoryid, ['pagecontent' => '<p><img src="@@PLUGINFILE@@/body.png"></p>']);
        $this->store_pagecontent_file((int) $context->id, (int) $page->id, 'body.png');

        $this->setUser(null);

        // Controls: the file is there, and nothing but the category stands between the visitor and the page.
        $fs = get_file_storage();
        $this->assertNotEmpty($fs->get_file($context->id, 'local_page', 'pagecontent', (int) $page->id, '/', 'body.png'));
        \local_page\tests\public_predicate::reset([$categoryid]);
        $this->assertTrue(\local_page_user_can_view_page($page, \local_page\tests\public_predicate::class));

        $this->assertFalse(\local_page_user_can_view_page($page), 'the real predicate: not public');
        $this->assertFalse(
            \local_page_pluginfile(null, null, $context, 'pagecontent', [(int) $page->id, 'body.png'], false, ['dontdie' => true]),
            'the route refuses the file'
        );

        if (!class_exists($predicate)) {
            return;
        }

        $this->setAdminUser();
        $predicate::set_state($categoryid, $predicate::STATE_PUBLIC);
        $predicate::reset_caches();
        $this->setUser(null);
        $this->assertTrue(\local_page_user_can_view_page($page), 'made public for real, the visitor may read it');
    }

    /**
     * A logged-in user reads a category's page, and its files, only where core would show them the category.
     *
     * The two pages differ only in whether their category is hidden. A user who may see hidden
     * categories there is the control on the hidden one, and an author of its pages previews it.
     *
     * @return void
     */
    public function test_a_category_page_reaches_a_logged_in_user_only_where_the_category_is_shown(): void {
        $this->resetAfterTest();
        $visible = (int) $this->getDataGenerator()->create_category()->id;
        $hidden = (int) $this->getDataGenerator()->create_category(['visible' => 0])->id;
        $context = \core\context\coursecat::instance($hidden);
        $shown = $this->pages()->create_category_page($visible);
        $page = $this->pages()->create_category_page($hidden, ['pagecontent' => '<p><img src="@@PLUGINFILE@@/body.png"></p>']);
        $this->store_pagecontent_file((int) $context->id, (int) $page->id, 'body.png');
        $file = [(int) $page->id, 'body.png'];

        $this->setUser($this->getDataGenerator()->create_user());
        $this->assertTrue(\local_page_user_can_view_page($shown), 'plain user, visible category');
        $this->assertFalse(\local_page_user_can_view_page($page), 'plain user, hidden category');
        $this->assertFalse(
            \local_page_pluginfile(null, null, $context, 'pagecontent', $file, false, ['dontdie' => true]),
            'the route refuses the hidden category\'s file'
        );

        $this->setUser($this->user_holding_at('moodle/category:viewhiddencategories', $context));
        $this->assertTrue(\local_page_user_can_view_page($page), 'may see hidden categories there');

        $this->setUser($this->user_holding_at('local/page:managecategorypages', $context));
        $this->assertTrue(\local_page_user_can_view_page($page), 'author of the category\'s pages');
    }

    /**
     * A public short code for a page, written straight into core's table.
     *
     * @param int $pageid Page id.
     * @return void
     */
    private function seed_code(int $pageid): void {
        global $DB;

        $DB->insert_record('shortlink', (object) [
            'shortcode' => 'code' . $pageid,
            'userid' => 0,
            'component' => \local_page\local\links::COMPONENT,
            'linktype' => \local_page\local\links::LINKTYPE,
            'identifier' => (string) $pageid,
        ]);
    }

    /**
     * How many public short codes a page has.
     *
     * @param int $pageid Page id.
     * @return int
     */
    private function code_count(int $pageid): int {
        global $DB;

        return $DB->count_records('shortlink', ['component' => 'local_page', 'identifier' => (string) $pageid]);
    }

    /**
     * How many files of one area a page holds in a context.
     *
     * @param int $contextid Context id, which need not exist any more.
     * @param string $filearea File area.
     * @param int $pageid Page id, the area's item id.
     * @return int
     */
    private function area_count(int $contextid, string $filearea, int $pageid): int {
        return count(get_file_storage()->get_area_files($contextid, 'local_page', $filearea, $pageid, 'id', false));
    }

    /**
     * A category page with a file in each area and a public short code, the way a saved page has them.
     *
     * @param int $categoryid Course category id.
     * @param string $slug The page's friendly URL.
     * @return \stdClass The stored row.
     */
    private function furnished_category_page(int $categoryid, string $slug): \stdClass {
        $contextid = (int) \core\context\coursecat::instance($categoryid)->id;
        $page = $this->pages()->create_category_page($categoryid, [
            'menuname' => $slug,
            'pagecontent' => '<p><img src="@@PLUGINFILE@@/body.png" alt=""></p>',
        ]);
        $this->store_ogimage((int) $page->id, 'og.png', $contextid);
        $this->store_pagecontent_file($contextid, (int) $page->id, 'body.png');
        $this->seed_code((int) $page->id);

        return $page;
    }

    /**
     * A category that calls this plugin's category callbacks and no other plugin's.
     *
     * Built the way core's course/tests/category_hooks_test.php builds its mock: a real
     * core_course_category over the category's record, with get_plugins_callback_function() alone
     * replaced, so every other step of delete_full() and delete_move() is core's own.
     *
     * @param int $categoryid Course category id.
     * @return \core_course_category
     */
    private function category_calling_only_this_plugin(int $categoryid): \core_course_category {
        $category = $this->getMockBuilder(\core_course_category::class)
            ->onlyMethods(['get_plugins_callback_function'])
            ->disableOriginalConstructor()
            ->getMock();
        $category->method('get_plugins_callback_function')->willReturnCallback(
            static fn (string $name): array => function_exists("local_page_{$name}") ? ["local_page_{$name}"] : []
        );
        (new \ReflectionClass(\core_course_category::class))->getConstructor()->invoke(
            $category,
            \core_course_category::get($categoryid)->get_db_record()
        );

        return $category;
    }

    /**
     * Deleting a category through core soft-deletes its pages and its children's, and nobody else's.
     *
     * Core calls the callback for the category and, through its own recursion, for the child: the
     * class handles one context at a time (lifecycle_test shows it leaving a child's page live), so a
     * child page found deleted here is core's recursion at work. Each page loses its slug and its short
     * code, and its files go with the context core deletes. The sibling is the control: still
     * live, still holding its address and its code, and its image and embedded file still served.
     *
     * @return void
     */
    public function test_deleting_a_category_soft_deletes_its_pages_and_its_childrens_only(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        $categories = [];
        $categories['category'] = (int) $this->getDataGenerator()->create_category()->id;
        $categories['child'] = (int) $this->getDataGenerator()->create_category(['parent' => $categories['category']])->id;
        $categories['sibling'] = (int) $this->getDataGenerator()->create_category()->id;
        $contexts = [];
        $pages = [];
        foreach ($categories as $label => $categoryid) {
            $contexts[$label] = (int) \core\context\coursecat::instance($categoryid)->id;
            $pages[$label] = $this->furnished_category_page($categoryid, 'handbook');
        }
        $handler = new \local_page\shortlink_handler();

        \core_course_category::get($categories['category'])->delete_full(false);

        foreach (['category', 'child'] as $label) {
            $pageid = (int) $pages[$label]->id;
            $row = $DB->get_record('local_page', ['id' => $pageid], '*', MUST_EXIST);
            $this->assertSame(1, (int) $row->deleted, "{$label}: soft-deleted");
            $released = \local_page\local\slug::deleted_name('handbook', $pageid);
            $this->assertSame($released, $row->menuname, "{$label}: slug released");
            $this->assertSame(0, $this->code_count($pageid), "{$label}: short code removed");
            $this->assertNull($handler->process_shortlink('page', (string) $pageid), "{$label}: the code answers nothing");
            $this->assertFalse(\core\context::instance_by_id($contexts[$label], IGNORE_MISSING), "{$label}: context deleted");
            $this->assertSame(0, $this->area_count($contexts[$label], 'ogimage', $pageid), "{$label}: image purged");
            $this->assertSame(0, $this->area_count($contexts[$label], 'pagecontent', $pageid), "{$label}: body file purged");
        }

        // Control: the sibling category's page is untouched and still serves its files.
        $pageid = (int) $pages['sibling']->id;
        $row = $DB->get_record('local_page', ['id' => $pageid], '*', MUST_EXIST);
        $this->assertSame(0, (int) $row->deleted, 'sibling: live');
        $this->assertSame('handbook', $row->menuname, 'sibling: slug kept');
        $this->assertSame(1, $this->code_count($pageid), 'sibling: short code kept');
        $this->assertNotNull($handler->process_shortlink('page', (string) $pageid), 'sibling: the code answers');
        $siblingcontext = \core\context::instance_by_id($contexts['sibling']);
        $this->assertNull(
            $this->ask_ogimage_route($siblingcontext, [$pageid, 'og.png'], $this->ogimage_png()),
            'sibling: image served'
        );
        $this->assertNull(
            $this->ask_file_route($siblingcontext, 'pagecontent', [$pageid, 'body.png'], 'not really a png'),
            'sibling: body file served'
        );
    }

    /**
     * Deleting a category with its content moved carries its pages, and both their file areas, to the new parent.
     *
     * Core deletes the old context — and every file still in it — after the callback returns, so a
     * file found in the new context here is one the callback moved in time. The page then answers at
     * the new category's address with its embedded file rewritten to the new context, its image is
     * served there, and its short code resolves to the new address. The child category moves under
     * the new parent with a context of its own, so its page stays where it is; the sibling is the
     * control and is untouched.
     *
     * @return void
     */
    public function test_moving_a_categorys_content_carries_its_pages_and_their_files(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        $category = (int) $this->getDataGenerator()->create_category()->id;
        $child = (int) $this->getDataGenerator()->create_category(['parent' => $category])->id;
        $target = (int) $this->getDataGenerator()->create_category()->id;
        $sibling = (int) $this->getDataGenerator()->create_category()->id;
        $old = (int) \core\context\coursecat::instance($category)->id;
        $new = (int) \core\context\coursecat::instance($target)->id;
        $childcontext = (int) \core\context\coursecat::instance($child)->id;
        $siblingcontext = (int) \core\context\coursecat::instance($sibling)->id;

        $page = $this->furnished_category_page($category, 'handbook');
        $pageid = (int) $page->id;
        $childpage = $this->furnished_category_page($child, 'guide');
        $siblingpage = $this->furnished_category_page($sibling, 'handbook');

        \core_course_category::get($category)->delete_move($target);

        // The row names the new category, and the files are in its context: the old one is gone.
        $row = $DB->get_record('local_page', ['id' => $pageid], '*', MUST_EXIST);
        $this->assertSame($new, (int) $row->contextid);
        $this->assertSame($target, (int) $row->categoryid);
        $this->assertSame(0, (int) $row->deleted);
        $this->assertSame('handbook', $row->menuname, 'A slug free in the new parent is kept.');
        $this->assertFalse(\core\context::instance_by_id($old, IGNORE_MISSING), 'Core deleted the old context.');
        foreach (['pagecontent', 'ogimage'] as $filearea) {
            $this->assertSame(1, $this->area_count($new, $filearea, $pageid), "{$filearea}: in the new context");
            $this->assertSame(0, $this->area_count($old, $filearea, $pageid), "{$filearea}: none left in the old one");
        }

        $newcontext = \core\context::instance_by_id($new);
        $this->assertNull($this->ask_ogimage_route($newcontext, [$pageid, 'og.png'], $this->ogimage_png()), 'Image served.');
        $this->assertNull(
            $this->ask_file_route($newcontext, 'pagecontent', [$pageid, 'body.png'], 'not really a png'),
            'Body file served.'
        );

        // The page answers at its new address, its embedded file named in the new context.
        $answer = \local_page\local\request::category($target, 0, 'handbook');
        $this->assertSame($pageid, (int) $answer->page->id);
        $this->assertTrue($answer->canview);
        $this->assertStringContainsString(
            "/pluginfile.php/{$new}/local_page/pagecontent/{$pageid}/body.png",
            $answer->page->pagecontent
        );

        // Control: the old address no longer answers it.
        $GLOBALS['PAGE'] = new \moodle_page();
        $answer = \local_page\local\request::category($category, 0, 'handbook');
        $this->assertSame(0, (int) $answer->page->id);
        $this->assertFalse($answer->canview);

        // The short code is kept, and resolves to the new address rather than the old one.
        $this->assertSame(1, $this->code_count($pageid));
        $resolved = (new \local_page\shortlink_handler())->process_shortlink('page', (string) $pageid);
        $this->assertSame(\local_page\local\links::category_page($target, 'handbook')->out(false), $resolved->out(false));
        $this->assertNotSame(\local_page\local\links::category_page($category, 'handbook')->out(false), $resolved->out(false));

        // Controls: the child category moved under the new parent with its own context and kept its page there.
        $this->assertSame($target, (int) $DB->get_field('course_categories', 'parent', ['id' => $child]));
        $this->assertSame($childcontext, (int) $DB->get_field('local_page', 'contextid', ['id' => $childpage->id]));
        $this->assertSame(1, $this->area_count($childcontext, 'ogimage', (int) $childpage->id));

        // And the sibling's page is untouched, still serving its image.
        $this->assertSame($siblingcontext, (int) $DB->get_field('local_page', 'contextid', ['id' => $siblingpage->id]));
        $this->assertNull(
            $this->ask_ogimage_route(
                \core\context::instance_by_id($siblingcontext),
                [(int) $siblingpage->id, 'og.png'],
                $this->ogimage_png()
            ),
            'Sibling image served.'
        );
    }

    /**
     * A moved page whose slug a live page of the new parent holds gains its id; the resident keeps its address.
     *
     * The control is a second moved page whose slug is free, which keeps it.
     *
     * @return void
     */
    public function test_a_moved_page_whose_slug_the_new_parent_holds_gains_its_id(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        $category = (int) $this->getDataGenerator()->create_category()->id;
        $target = (int) $this->getDataGenerator()->create_category()->id;
        $resident = $this->pages()->create_category_page($target, ['menuname' => 'contato']);
        $arriving = $this->pages()->create_category_page($category, ['menuname' => 'contato']);
        $free = $this->pages()->create_category_page($category, ['menuname' => 'sobre']);

        \core_course_category::get($category)->delete_move($target);

        $this->assertSame('contato', $DB->get_field('local_page', 'menuname', ['id' => $resident->id]));
        $this->assertSame('contato-' . $arriving->id, $DB->get_field('local_page', 'menuname', ['id' => $arriving->id]));
        $this->assertSame('sobre', $DB->get_field('local_page', 'menuname', ['id' => $free->id]));

        // Each address of the new parent answers its own page.
        $answer = \local_page\local\request::category($target, 0, 'contato');
        $this->assertSame((int) $resident->id, (int) $answer->page->id);
        $GLOBALS['PAGE'] = new \moodle_page();
        $answer = \local_page\local\request::category($target, 0, 'contato-' . $arriving->id);
        $this->assertSame((int) $arriving->id, (int) $answer->page->id);
    }

    /**
     * Moving a category's content to the root is refused before core moves anything.
     *
     * core_course_category::delete_move() calls the callbacks first, so the refusal leaves the child
     * category under its parent — core re-parents children only after the callbacks — and the page
     * and its image where they were. The error is the one core's own web service gives for this move.
     *
     * The category is the one core's own category_hooks_test builds: real in everything but the list
     * of plugin callbacks, which names this plugin's alone. Otherwise another installed plugin
     * declaring the same callback may run first and throw its own error (local_dimensions, for one,
     * fails on the root's missing context with a database error), and that is what would be asserted.
     *
     * @return void
     */
    public function test_moving_a_categorys_content_to_the_root_is_refused_before_anything_moves(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();

        $category = (int) $this->getDataGenerator()->create_category()->id;
        $child = (int) $this->getDataGenerator()->create_category(['parent' => $category])->id;
        $context = (int) \core\context\coursecat::instance($category)->id;
        $page = $this->furnished_category_page($category, 'handbook');

        try {
            $this->category_calling_only_this_plugin($category)->delete_move(0);
            $this->fail('A move to the root must be refused.');
        } catch (\moodle_exception $exception) {
            $this->assertSame('movecatcontentstoroot', $exception->errorcode);
        }

        $this->assertTrue($DB->record_exists('course_categories', ['id' => $category]), 'The category is still there.');
        $this->assertSame($category, (int) $DB->get_field('course_categories', 'parent', ['id' => $child]), 'Its child too.');
        $row = $DB->get_record('local_page', ['id' => $page->id], '*', MUST_EXIST);
        $this->assertSame($context, (int) $row->contextid);
        $this->assertSame(0, (int) $row->deleted);
        $this->assertSame('handbook', $row->menuname);
        $this->assertSame(1, $this->area_count($context, 'ogimage', (int) $page->id));
        $this->assertSame(1, $this->code_count((int) $page->id));
    }
}
