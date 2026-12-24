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
 * Local Pages Module
 *
 * This module facilitates the creation and management of custom pages and forms within Moodle.
 *
 * @package    local_page
 * @copyright  2025 Marcin Czaja RoseaThemes (rosea.io)
 * @author     Marcin Czaja
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['accesslevel'] = 'Required capability';
$string['accesslevel_help'] = 'Capabilities a reader must or must not hold to see this page, as a comma-separated list. It applies on top of "Status", the publishing dates and "Only Logged In".

* A capability name, such as <code>moodle/course:create</code>, admits a reader who holds it. When the list names several, holding any one of them is enough.
* A name starting with **!**, such as <code>!moodle/category:manage</code>, turns away a reader who holds that capability, whatever else they hold.
* The order of the entries does not matter, and an empty entry is ignored.
* A list made only of names starting with **!** is refused: it would admit every visitor who holds none of them, anonymous ones included.
* Capabilities are checked where the page lives: the site for a site-wide page, its category for a category page.
* Site administrators always see the page.

**Example**: <code>moodle/course:create, !moodle/category:manage</code> shows the page to course creators and not to category managers, who hold both capabilities.

Leave the field empty to restrict nothing beyond the page\'s other settings.';
$string['accesslevel_negationonly'] = 'The required capability cannot be made up of negated entries only. A rule such as <code>!moodle/site:config</code> grants the page to every visitor who does <em>not</em> hold that capability, anonymous ones included, so it restricts nothing. Add a positive capability alongside the negation.';
$string['accesslevel_unknowncapability'] = 'The capability \'{$a}\' does not exist on this site. Check the spelling and use the full name, such as <code>moodle/site:config</code>.';
$string['addpage'] = "Add New Page";
$string['backtolist'] = "Return to Pages List";
$string['binaddress'] = 'Friendly URL';
$string['bindeletedon'] = 'Deleted on';
$string['binemptied'] = 'The recycle bin was emptied.';
$string['binempty'] = 'Empty recycle bin';
$string['binempty_confirm'] = 'Permanently delete all {$a} pages in the recycle bin, with their files? This cannot be undone.';
$string['binexpiry'] = 'Recycle bin retention';
$string['binexpiry_desc'] = 'How long a deleted page stays in the recycle bin before it is deleted permanently, with its files and its short link. Until then it can be restored. 0 keeps deleted pages until somebody deletes them permanently.';
$string['binintro'] = 'Deleted pages stay here for {$a}, then they are deleted permanently with their files. Restore a page to bring it back.';
$string['binintro_forever'] = 'Deleted pages stay here until somebody deletes them permanently. Restore a page to bring it back.';
$string['binisempty'] = 'The recycle bin is empty.';
$string['binlink'] = 'Recycle bin ({$a})';
$string['binnotemptied'] = 'Some pages are still in the recycle bin, because another page was being saved or moved, or a page arrived meanwhile. Try again in a moment.';
$string['binpurge'] = 'Delete permanently';
$string['binpurge_confirm'] = 'Permanently delete the page \'{$a}\' and its files? This cannot be undone.';
$string['binpurge_named'] = 'Delete \'{$a}\' permanently';
$string['binpurgebusy'] = 'The page could not be deleted permanently, because another page is being saved at this moment. Try again in a moment.';
$string['binpurged'] = 'The page was deleted permanently.';
$string['binpurgegone'] = 'The page is no longer in the recycle bin, so nothing was deleted.';
$string['binpurgeon'] = 'Deleted permanently on';
$string['binrestore'] = 'Restore';
$string['binrestore_named'] = 'Restore \'{$a}\'';
$string['binrestorebusy'] = 'The page could not be restored, because another page is being saved at this moment. Try again in a moment.';
$string['binrestored'] = 'The page \'{$a}\' was restored.';
$string['binrestored_renamed'] = 'The page \'{$a->name}\' was restored with the friendly URL {$a->menuname}, because another page now uses its old one.';
$string['categorymovebusy'] = 'The custom pages of this category could not be moved, because another page is being saved at this moment. Try again in a moment.';
$string['categorypages'] = 'Custom pages';
$string['confirmdeletepage'] = 'Are you sure you want to delete the page \'{$a}\'?';
$string['contenthtml'] = 'Content HTML';
$string['contenthtml_description'] = 'Raw HTML Content';
$string['contenthtml_description_help'] = 'Enter raw HTML content that will be displayed directly on the page. This content will not be processed by the editor and will be rendered as-is. Use with caution as it can affect page layout and security. On a page belonging to a course category the block is cleaned like any other content, unless its author is trusted with unclean HTML on this site.';
$string['contenthtml_placeholder'] = 'Enter raw HTML content here...';
$string['custompage_title'] = 'Page Management';
$string['delete'] = "Remove";
$string['edit_head'] = "Content for &lt;head&gt;";
$string['edit_ogimage'] = "Open Graph Image File";
$string['edit_ogimage_notimage'] = 'This is not a JPEG, PNG or WebP picture of the kind its file name says. The Open Graph image is served to everybody who may read the page, visitors and link-preview services included, so only the image itself is accepted: upload the picture, saved under its own format\'s extension.';
$string['event_page_deleted'] = 'Custom page moved to the recycle bin';
$string['event_page_purged'] = 'Custom page deleted permanently';
$string['event_page_restored'] = 'Custom page restored from the recycle bin';
$string['form_field_date'] = "Start Publishing Date";
$string['form_field_enddate'] = "End Publishing Date";
$string['form_field_enddate_description'] = "End Publishing Date";
$string['form_field_enddate_description_help'] = "Select the date when this page will be unpublished - a past date will restrict access until that date.";
$string['hidetitle'] = 'Hide Title';
$string['menu_name'] = 'Friendly URL';
$string['menu_name_description'] = 'Friendly URL Description';
$string['menu_name_description_help'] = 'Provide a URL slug for the page (letters, numbers, hyphen, underscore only; invalid characters are removed on save). Web server rewrite rules must map requests such as <strong>about-us</strong> to this plugin\'s viewer if you use root-level URLs.';
$string['menuname_reserved'] = 'This friendly URL is reserved by Moodle itself. Addresses such as <code>login</code>, <code>course</code>, <code>pluginfile</code> or anything starting with a plugin type such as <code>local_</code> are answered by the site, so a page holding one would either never be reached or would hide part of Moodle. Choose a different one.';
$string['menuname_taken'] = 'This friendly URL is already used by another page. Choose a different one.';
$string['metaauthor'] = 'Meta Author';
$string['metaauthor_description'] = 'Meta Author Description';
$string['metaauthor_description_help'] = 'Provide a meta author for the page. This will be used to identify the author of the page.';
$string['metadescription'] = 'Meta Description';
$string['metadescription_description'] = 'Meta Description Description';
$string['metadescription_description_help'] = 'Provide a meta description for the page. This will be used to describe the page to search engines.';
$string['metakeywords'] = 'Meta Keywords';
$string['metakeywords_description'] = 'Meta Keywords Description';
$string['metakeywords_description_help'] = 'Provide a meta keywords for the page. This will be used to describe the page to search engines.';
$string['metarobots'] = 'Meta Robots';
$string['metarobots_description'] = 'Meta Robots Description';
$string['metarobots_description_help'] = 'Provide a meta robots tag for the page. This will be used to control how search engines index the page. Available options include:<br />
<ul>
    <li>"index": Allow indexing of the page.</li>
    <li>"noindex": Prevent indexing of the page.</li>
    <li>"follow": Allow following of links on the page.</li>
    <li>"nofollow": Prevent following of links on the page.</li>
    <li>"noarchive": Prevent search engines from caching the page.</li>
    <li>"nosnippet": Prevent search engines from showing a snippet of the page in search results.</li>
    <li>"noodp": Prevent the use of Open Directory Project (DMOZ) data for the page.</li>
    <li>"notranslate": Prevent search engines from offering translation of the page.</li>
    <li>"noimageindex": Prevent search engines from indexing images on the page.</li>
</ul>';
$string['metatitle'] = 'Meta Title';
$string['metatitle_description'] = 'Meta Title Description';
$string['metatitle_description_help'] = 'Provide a meta title for the page. This will be used to display the title of the page in search results.';
$string['noaccess'] = 'You do not have permission to view this page.';
$string['onlyloggedin'] = "Only Logged In";
$string['onlyloggedin_description'] = "Only show the page to logged in users";
$string['onlyloggedin_description_help'] = "<ul>
    <li>If you select 'Yes', the page will only be visible to logged in users.</li>
    <li>If you select 'No', the page will be visible to all users.</li>
    <li>Non-logged in users will see a message that the page is only visible to logged in users.</li>
    <li>Guest users will see a message that the page is only visible to logged in users.</li>
</ul>";
$string['onlyloggedin_publishlocked'] = 'Publishing to visitors who are not logged in needs the capability \'Publish a category page to visitors who are not logged in\' (<code>local/page:publishcategorypages</code>) in this course category, which you do not hold here. The page is saved for logged-in users only.';
$string['page:addpages'] = 'Add and edit custom site pages and empty their recycle bin (trusted HTML, raw head meta and Content HTML; declared as RISK_XSS and RISK_DATALOSS). Only the manager role has it by default; assign it only to roles that may put arbitrary markup in front of every visitor.';
$string['page:managecategorypages'] = 'Create and edit the custom pages that belong to a course category. Holders author pages only in the categories where they hold the capability; the site-wide pages stay with \'Add and edit custom site pages\'. Declared as RISK_SPAM because a page carries author-written text, and RISK_DATALOSS because its holder empties the category\'s recycle bin.';
$string['page:publishcategorypages'] = 'Publish a category page to visitors who are not logged in. Deliberately separate from authoring: writing a page and putting it in front of the open web are different acts, and a role may be trusted with one and not the other. Declared now and enforced by the publishing gate that follows it.';
$string['page_content_description'] = 'Page content';
$string['page_content_description_help'] = 'The body of the page, with the images and files placed in it.

* **Files in the page** follow the page: while it is unpublished, outside its dates, limited by "Required capability" or "Only Logged In", or in the recycle bin, readers who may not see the page cannot open them either.
* **H5P packages are the exception.** Moodle\'s H5P player opens a package without asking this page. On a category page anybody can play it from its address, without logging in unless the site requires login everywhere; on a site page, anybody logged in. The address shows the category, the page\'s number and the file\'s name, and the pictures and videos inside the package can be reached by number once it has been played.

**Example:** an H5P quiz placed in a page that is still a draft can be played before the page is published by somebody who has, or guesses, its address.

Put interactive content that must stay restricted in an H5P activity inside a course, and link to it from the page.';
$string['page_name'] = 'Title of the Page';
$string['pagechangedwhilesaving'] = 'This page was moved or deleted while you were saving it. Open it again from the list of pages and repeat your changes.';
$string['pagedate_description'] = 'Select the date when this page will be published - a future date will restrict access until that date.';
$string['pagedate_description_help'] = 'Select the date for publishing this page - access will be restricted until the specified date.';
$string['pagedelete_named'] = 'Remove \'{$a}\'';
$string['pageedit_named'] = 'Edit \'{$a}\'';
$string['pagename_placeholder'] = 'Enter the page name';
$string['pagenotfound'] = 'The requested page does not exist or has been deleted.';
$string['pagesetup_heading'] = 'Page Setup Heading';
$string['pagesetup_title'] = 'Page Setup Title';
$string['pageview_named'] = 'View \'{$a}\'';
$string['pluginname'] = 'Custom Pages';
$string['pluginsettings'] = 'Plugin Settings';
$string['pluginsettings_managepages'] = 'Manage Pages Settings';
$string['privacy:metadata'] = 'The local pages plugin does not store any personal data.';
$string['recyclebin'] = 'Recycle bin';
$string['restricted'] = 'Restricted by date';
$string['savebusy'] = 'The page was not saved, because other pages are being saved or moved at this moment. Go back and save it again in a moment.';
$string['setting_additionalhead'] = "Enable Additional HTML in Head";
$string['setting_additionalhead_description'] = "Allow custom content to be added to the HTML &lt;head&gt; section.";
$string['shareurl'] = 'Short address to share';
$string['status'] = 'Status';
$string['status_archived'] = 'Archived';
$string['status_draft'] = 'Draft';
$string['status_live'] = 'Live';
$string['taskcollectorphanfiles'] = 'Delete custom page files that belong to no page';
$string['taskpurgedeletedpages'] = 'Delete custom pages whose time in the recycle bin is over';
