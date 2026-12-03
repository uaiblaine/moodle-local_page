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
 * Moodec Capability definitions
 *
 * @package     local_page
 * @author      Marcin Czaja RoseaThemes
 * @copyright   2025 Marcin Czaja RoseaThemes
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die;

// Local page:addpages is RISK_XSS: pages may include trusted editor HTML, raw Content HTML, and optional
// <head> HTML. It is RISK_DATALOSS too, because it empties and purges the site's recycle bin, and a write:
// authoring is a write. Only the manager archetype gets it; the course creator does not, because nothing
// else gives that role site-wide unclean HTML in front of every visitor (upgrade step 2026120200 removes
// the allow older installs gave it).

$capabilities = [
    'local/page:addpages' => [

        'riskbitmask' => RISK_XSS | RISK_DATALOSS,

        'captype' => 'write',
        'contextlevel' => CONTEXT_SYSTEM,
        'archetypes' => [
            'frontpage' => CAP_PREVENT,
            'guest' => CAP_PREVENT,
            'user' => CAP_PREVENT,
            'student' => CAP_PREVENT,
            'teacher' => CAP_PREVENT,
            'editingteacher' => CAP_PREVENT,
            'manager' => CAP_ALLOW,
        ],
    ],

    /*
     * Author the pages that belong to one course category. Its own capability rather than
     * addpages checked at a lower context: a site delegating "write the pages of this
     * programme" is not handing over the site-wide pages, and the two are held by different
     * people. RISK_SPAM because the page carries author-written text, RISK_DATALOSS because it
     * empties and purges the category's recycle bin; captype write because authoring is a write,
     * which also means a guest or an anonymous visitor can never hold it (see has_capability()).
     *
     * Deliberately without clonepermissionsfrom: no upgrade may back-fill a category authoring
     * right from moodle/category:manage or from local/page:addpages. A site that wants both
     * grants both.
     */
    'local/page:managecategorypages' => [
        'riskbitmask' => RISK_SPAM | RISK_DATALOSS,
        'captype' => 'write',
        'contextlevel' => CONTEXT_COURSECAT,
        'archetypes' => [
            'manager' => CAP_ALLOW,
        ],
    ],

    /*
     * Publish a category page to visitors who are not logged in. Split from the authoring
     * capability above: writing a page is an editing act, putting it in front of the open web
     * is not, and folding the second into the first would grant the larger power silently.
     * Enforced on the save path by local_page_apply_publish_gate().
     *
     * Also deliberately without clonepermissionsfrom, for the same reason as above.
     */
    'local/page:publishcategorypages' => [
        'riskbitmask' => RISK_SPAM,
        'captype' => 'write',
        'contextlevel' => CONTEXT_COURSECAT,
        'archetypes' => [
            'manager' => CAP_ALLOW,
        ],
    ],
];
