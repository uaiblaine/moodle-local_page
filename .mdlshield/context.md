# Review context for local_page

`local_page` ("Custom pages") lets an authorised user write standalone pages (an HTML body, an optional raw
Content HTML block, SEO and Open Graph metadata, a publish window, a status and an access level) and serves
them at `/local/page/?id=N`, at a friendly URL built from the page's `menuname`, and, for category pages, at a
routed address. It is a local plugin for Moodle 5.2 and 5.3 with one table, `{local_page}`, and two file
areas (`pagecontent`, `ogimage`) in the system context or in a course category's, both under item id = page
id. It declares no web services and no dependency on another plugin. It has a per-context recycle bin
(`bin.php`, `local\bin`), two scheduled tasks (the bin's retention and an orphan-file collector) and three
events (`page_deleted`, `page_restored`, `page_purged`).

## Fork: upstream versus additions

This repository is a fork of `mczaja/moodle-local_page`, and the README and CHANGELOG say which side is which.
**Site-wide pages are upstream's behaviour**, kept deliberately (their addresses, their trusted and uncleaned
rendering, their `<head>` field), apart from a few security fixes recorded in the CHANGELOG. **Category pages
are this fork's addition**: pages that belong to a course category, their capabilities, trusttext-based
cleaning, the public-category rule for visitors, the routed address and the `/p/<code>` short address, Open Graph
tags rebuilt per page, and a read API (`local\catalogue::for_viewer()`) for other plugins. Upstream files keep
their upstream headers and older style (for example `html_writer`); files added by the fork follow Moodle's
current conventions. Style findings on upstream files are not useful; behaviour findings on either side are.

## Who is trusted

- Site administrators (`moodle/site:config`) are fully trusted and may view any page.
- Three capabilities (`db/access.php`). `local/page:addpages`: system context, `write`, `RISK_XSS` and
  `RISK_DATALOSS`, allowed for manager only (upstream also allowed the course creator; step 2026120200 revokes
  that archetype's system allow), prevented for the other archetypes; it governs site-wide pages and is, by its
  own description, site-wide content injection. `local/page:managecategorypages`: course category context,
  `RISK_SPAM` and `RISK_DATALOSS` (it empties the category's bin). `local/page:publishcategorypages`: course
  category context, `RISK_SPAM`. Both category capabilities are manager only, with no clone-permissions, so no
  upgrade copies them from another capability. Authoring a category page and putting it in front of visitors
  are deliberately separate rights, and a restore from the bin applies the same publish rule as a save.
- A category author is NOT trusted to act as the reader: their HTML is cleaned, their embedded files are always
  sent as downloads, and reader placeholders are never substituted in their pages.
- Untrusted: visitors who are not logged in, the guest account, every logged-in user, and any HTML a category
  author writes unless core's trusttext rules say that author was trusted when saving.

## Surfaces

- No web services. Page scripts: `index.php` (the public viewer, reads `id`, `menuname`, or `category` and `page`),
  `pages.php` (admin list and delete) and `bin.php` (restore, purge, empty): login, guest refused, then
  `scope::require_manageable()` before any category reaches `$PAGE`, state changes on a POST with `sesskey` only;
  `edit.php`: login, guest refused, `scope::require_editable()` (`?id=`) or `require_manageable_category()`
  (`?category=`) first, then `local_page_require_editable_page()` again on save; the form is a moodleform whose
  slug check reads the server's context, never the posted one.
- The routed address `/local_page/category/{category}/{slug}` (GET only, no `requirelogin`, so visitors of a public
  category can read) and the `/p/<code>` short address through core's shortlink route, which sends a reader who
  may not read the page to its neutral `?id=` address.
- `local_page_user_can_view_page()` in `lib.php` is the whole read rule: soft-deleted rows refused, then the
  `moodle/site:config` shortcut, then (category pages, visitors only) the public-category rule, the access level
  (`local_page_access_level_allows()`: any one positive capability and none of the `!` ones, evaluated at the
  page's own context), the logged-in-only flag, and the publish window and status. The viewer, the catalogue, the
  `/p/` handler and both file areas call it. A visitor who may not read a page meets one answer (the login page) at
  every address, a missing id included.
- File serving: `local_page_pluginfile()` serves `pagecontent` (authorised by one row lookup, item id = page id,
  scoped to the context; item id 0 is refused; a category page's file is always sent as a download) and
  `ogimage` (publication state, the read rule and a raster whose content matches its name).
- Content that is rendered rather than escaped: a site-wide page's body and raw Content HTML are written to the
  page uncleaned; a category page's both blocks go through `format_text()` with core's trusttext rules
  and the category's filters. The `<head>` field is emitted only for site-wide pages and only when the
  `additionalhead` setting is on. User placeholders in content (`{firstname}`, `{lastname}`, `{email}`, `{username}`,
  `{idnumber}`, `{city}`, `{country}`, `{fullname}`) are substituted in site-wide pages only, from an allow-list,
  escaped with `s()`, in one pass; a visitor or guest gets the site guest account's values. A category page never
  substitutes them.
- Hooks: `before_standard_head_html_generation` (writes the head tags a page registered); callbacks in `lib.php`
  for a category deleted with its content moved and for the category settings navigation node; an observer of
  `course_category_deleted` (both handled by `local\lifecycle`).
- Stored data: `{local_page}` has no user column and the privacy provider is a `null_provider`; page text is
  author-written content. A category page's short code is deleted with the page.

## Facts that look like findings but are by design

- **Site-wide pages are uncleaned on purpose.** Their author holds an `RISK_XSS` capability; cleaning would break
  pages a site already serves. A category page being uncleaned for an untrusted author would be a finding.
- **An Open Graph image goes to whoever may read its page**, an anonymous scraper included when visitors may read
  it. The flat address without the hash segment is upstream's and keeps working; the hash is a cache key, not a
  credential.
- **The viewer's guard order is fixed**: a visitor is refused before any lookup unless the category is public, so
  an anonymous request cannot tell an existing id from a missing one. The `?category=&page=` form answers every
  category and slug alike with the same 303 while the router is configured. Reordering it is a finding.
- **"Public" is not this plugin's decision.** `local\publicaccess` asks `local_unlistedcourses` when installed and
  fails closed when it is not, so category pages then reach logged-in users only.
- **Saving without the publish capability forces the page to logged-in only** on the server
  (`local_page_apply_publish_gate()`), whatever the frozen form field posted.
- **The upgrade steps call frozen code in `db/upgradelib.php`**, not live classes, so an old step keeps its meaning.

## De-emphasise

- `docs/**`, `mutations/**`, `lang/**` and `tests/**` carry no production behaviour.
- `README_OUTPUT_API.md` and `styles.css` are documentation and a single stylesheet.
- The optional integration with another theme's content builder (`local_page_xy_simple_content_builder_is_available()`)
  only adds editor snippets.
