# Claude instructions for `local_page`

This file is auto-loaded as context whenever Claude works in this plugin's
directory tree. **Fleet-wide standards live in `~/dev/CLAUDE.md`** (coding
style, CI gates, lang-string rules, the `mdl` environment, git rules) — do not
repeat them here. This file keeps only what is true for this plugin.

Plugin context: a Moodle **local** plugin ("Custom pages") that lets an
administrator author standalone site pages — HTML body, optional raw Content
HTML, SEO/Open Graph metadata, a publish window, a status and an access level —
and serve them at `/local/page/?id=N` or at a friendly URL built from the page's
`menuname`. It owns one table, `{local_page}`, and two file areas,
`pagecontent` and `ogimage`, in the system context or a course category's, both
under item id = page id for every page (see the file-area gotcha below). It
declares no dependency on any sibling plugin; whether a category's pages reach
visitors is asked of `local_unlistedcourses` when it is installed, and the
answer is "no" when it is not (see the viewer gotcha below). Supports
Moodle **5.2 and 5.3** on one `main` (`$plugin->requires = 2026042000`,
`$plugin->supported = [502, 503]`). CI is the moodle-an-hochschulen reusable
workflow, one job per supported branch in `.github/workflows/ci.yml` — **update
that job list when `supported` changes**. Development happens on **m502**; this
repo is mounted into **m502**, **m502b**, **m503** and **m503b** at `local/page`
(see `~/dev/moodle-dev/plugins.conf`).

## This is a fork, and the fork policy is the first thing to know

Upstream is **`mczaja/moodle-local_page`**, and this repo started at parity with
it. The owner decided (2026-09-22) on a **single patched `main`**, synced from
upstream by **merge, never rebase**:

```sh
git -C ~/dev/moodle-local_page merge upstream/main
```

A rebase would rewrite every one of our commits on top of each upstream release
and make the next merge conflict with itself; the merge history is what keeps
the patches identifiable.

**Fixed conflict resolutions** — decide these the same way every time:

| File | Resolution |
|---|---|
| `version.php` | Keep the **higher** `$plugin->version`, and keep **our** `$plugin->requires` / `$plugin->supported` lines. Append `+uai.N` to upstream's `$plugin->release`. |
| `.github/workflows/ci.yml` | Keep **ours** entirely. Upstream's is a hand-rolled matrix on Moodle 5.01. |
| `.github/workflows/moodle-release.yml` | Stays **deleted**. This fork does not publish to moodle.org; that is the upstream author's job, and the workflow fires on any push touching `version.php`. Delete it again if a merge brings it back. |
| `CHANGELOG.md` | Keep **both**, ours above upstream's, under our own `+uai.N` heading. |
| `lang/en/local_page.php` | Keep both sides' keys, re-sorted alphabetically, and mirror every addition into `lang/pt_br`. |

**Headers follow the file, not the repo.** A file upstream wrote keeps its
upstream header (`@author Marcin Czaja RoseaThemes`, `@copyright 2025 Marcin
Czaja RoseaThemes`) and its existing `html_writer` calls; a file **we** add
carries the fleet header (`@copyright 2026 Anderson Blaine`, no `@author`) and
zero `html_writer`. Keep every edit inside an upstream file minimal and local,
so the next merge has the smallest possible surface to conflict on.

## Agent orchestration budget (fleet rule, repeated here on purpose)

Section 6 of `~/dev/CLAUDE.md` (`moodle-dev/CLAUDE.fleet.md`) is the authority and says why.
This short copy reaches sessions that do not load that file: cloud sessions and checkouts
outside `~/dev`. Every subagent gets the model and effort of its role from its agent
definition, and none runs on the session model.

| Role | model | effort | agent |
|---|---|---|---|
| Mechanical sweeps, greps, renames, counts, log reading | `haiku` | `medium` | `fleet-sweeper` |
| Checklists against evidence (handoff counts, spec lines against a sweep log, lang lockstep) | `haiku` | `high` | `fleet-checker` |
| Readers, measurers, graders | `sonnet` | `medium` | `fleet-reader` |
| Refuters and verifiers of a blocking finding | `sonnet` | `high` | `fleet-verifier` |
| Well-scoped implementation (established cause, settled design, written recipe) | `sonnet` | `medium` | `fleet-fixer` |
| Non-trivial implementation (open design, several files, long tasks) | `opus` | `medium`, `high` for tier 3 | `fleet-implementer` |
| Consolidators, critics, estimators, ADR and documentation drafters | `opus` | `medium` | `fleet-synthesist` |

- Launch the `Agent` tool with `subagent_type: "fleet-*"`; the definition carries the role's
  model and effort (`mdl claude-setup` installs them). Where they are not installed, pass
  `model` and `effort`. Aliases only; never `fable`; raise an implementer to `high` for a tier-3
  change (SQL, upgrade steps, privacy, web services, authentication, capabilities, file serving),
  to `xhigh` only for a long-horizon task whose prompt says why; never `xhigh`/`max` on Sonnet or
  Haiku.
- No long command inside a subagent: `mdl ci --matrix`, `mdl mutate` and Behat run from the
  main session in a background Bash command; a subagent runs the fast gate its prompt names and
  reports the command with its counts.
- Workflows only on the user's opt-in, every `agent()` with `agentType: 'fleet-*'`, under 10
  agents. Advisor off by default.
- Check once, in proportion: the tests of what you changed once, the tier's gate once on the
  final head, no benchmark or re-run of a passing test unless asked. Checks a rule requires
  (refusal tests, mutation sweep) stay, and a tier-3 change or a bug that is hard to reproduce
  gets as much checking as it needs.
- Do what was asked; list other work worth doing at the end and leave it alone. The same defect
  at a sibling is part of the fix.
- Think independently: another agent's finding or objection is a claim to check against the
  source, not an order, and only the owner authorises a commit, a push or a merge.

## Commands

```sh
mdl ci moodle-local_page --branch MOODLE_502_STABLE   # the one CI leg this plugin has
mdl ci moodle-local_page --matrix                     # every leg, derived from ci.yml
mdl phpunit m502 local_page                           # targeted tests
mdl purge m502                                        # after PHP changes that affect output
```

There is no `amd/` directory and no build step: the plugin ships no JavaScript
of its own, so `mdl grunt` has nothing to do here. Its only client-side asset is
`styles.css`, which Moodle serves through the theme sheet — and that sheet lags
one request behind an edit on a dev stack, so reload twice before concluding a
rule did not apply.

## Code layout

```
index.php            Public viewer. Hands ?id=, ?menuname= or ?category=&page= to the
                     request class, translates its answer, then renders through
                     local_page_render_view() (lib.php), the body the route renders too.
pages.php            Admin list of pages (cards), and the delete action (to the recycle bin).
bin.php              A context's recycle bin: restore, delete permanently, empty.
edit.php             Admin add/edit screen; wraps forms/edit.php.
forms/edit.php       The whole edit form — the largest file in the plugin.
lib.php              Function-only library: the access predicate, pluginfile serving,
                     the URL helpers of the list, the editor and the bin.
renderer.php         showpage() and the placeholder substitution for page content.
classes/custompage.php      Row wrapper used by the viewer.
classes/local/request.php   The viewer's decision, in one order, for every address.
classes/local/links.php     The one place a page's addresses are spelled: script, route, /p/ code.
classes/route/controller/page.php  The routed address /local_page/category/{category}/{slug}.
classes/shortlink_handler.php      Resolves the plugin's /p/ codes for core's shortlink route.
classes/local/publicaccess.php  Fail-closed adapter: is this category public; who is a visitor.
classes/local/categoryaccess.php  Whether a logged-in user may reach a category's pages: core's
                            visibility, then local_unlistedcourses' discoverability.
classes/local/scope.php     Which context a page lives in, and which capability governs it.
classes/local/ogimage.php   A page's Open Graph image: which file, its hashed address, its size.
classes/local/catalogue.php A category's pages the viewer may read, as plain data for another
                            plugin's list (the theme's pages strip): for_viewer().
classes/local/lifecycle.php What a category's deletion does to its pages: the event
                            course_category_deleted (db/events.php) and lib.php's
                            pre_course_category_delete_move callback delegate to it.
classes/local/bin.php       The recycle bin: delete, restore, purge, empty, the retention.
classes/event/              page_deleted, page_restored, page_purged (triggered by bin only).
classes/task/purge_deleted_pages.php  The bin's retention, daily (db/tasks.php).
classes/local/files.php     Pruning a draft at save; finding and deleting areas no page owns.
classes/task/collect_orphan_files.php The orphan collector, weekly; cli/orphan_files.php on demand
                            (lists only, unless --run).
classes/local/hook/output/before_standard_head_html_generation.php
                            Writes the head tags a page registered (db/hooks.php).
classes/url_rewriter.php    Friendly-URL rewriting (pairs with .htaccess).
classes/output/             page_card, page_content, pages_list renderables; opengraph, the head
                            tags of a page (Open Graph, SEO name metas, robots, canonical).
templates/                  Their Mustache counterparts; opengraph.mustache is property metas only;
                            status_badge.mustache is the status an editor sees in a page's heading.
db/                         install.xml, upgrade.php, upgradelib.php (the frozen code the upgrade
                            steps call), access.php, uninstall.php, hooks.php, events.php, tasks.php.
.htaccess            SHIPS in the release zip — it is the friendly-URL feature,
                     not development scaffolding. Never export-ignore it.
docs/nginx-runbook.md  The optional production NGINX steps (router fallback, root slugs,
                     category alias, source-disclosure check), each with its check. The
                     README's Friendly URLs section stays the canonical text; keep the two
                     in step. docs/ is export-ignored.
```

## Architecture gotchas

- **`local_page_user_can_view_page()` (lib.php) is the whole read-side access
  rule.** The request class, the renderer (`showpage()`) and the pluginfile
  callback (for the page an embedded file's item id names) all go through it,
  so a hole there is a file served to someone who should not have it, not a
  display bug. Since stage 5 it carries the **public-category
  clause**: a category page is refused to a visitor (nobody logged in, or the
  guest account) unless `\local_page\local\publicaccess` says its category is
  public. That clause is what keeps a private category's embedded files away
  from visitors — the request class refuses them the page, but the file route
  asks this function alone. It is asked after the `moodle/site:config` shortcut
  and never for a logged-in user or a site-wide page. A logged-in user meets
  the other half, `\local_page\local\categoryaccess::is_reachable()`: core's
  hidden flag and `local_unlistedcourses`' per-viewer discoverability (fails
  OPEN when that plugin is absent, unlike `publicaccess`), with the category's
  page authors exempt. The request answers ANY category page withheld from a
  logged-in user (hidden category, draft, access level) with the missing page's
  placeholder in the system context, and `local_page_render_view()` names a
  page the viewer may not read `local-page-id-0` in the page type (the body's
  id). Its optional `$predicate`
  argument exists for tests only. `local_page_ogimage_is_servable()` is only the
  state half of the og:image gate (status, window, deleted); the file route asks
  this function too, since the 2026-12-02 audit reversed decision D8: the tag is
  only emitted to a viewer who may read the page, so an anonymous scraper loses
  no preview a visitor could have had. The access level is evaluated by
  `local_page_access_level_allows()`: any one positive entry, none of the negated
  ones, empty entries skipped. Change either only with `tests/lib_test.php` in
  front of you.
- **What a category author writes never acts as the reader.** Their capability
  is `RISK_SPAM`, so three rules hold together and each has its own test: their
  HTML is cleaned (`local_page_render_content()`), their embedded files are always
  sent as downloads (`local_page_pagecontent_forcedownload()`), and reader
  placeholders are never substituted in their pages (`renderer::placeholders()`).
  A new sink of category-page content gets the same treatment.
- **The viewer's guard order is one block, and both entries keep it.**
  `\local_page\local\request::category()` refuses a visitor BEFORE any lookup
  unless the category is public, then reads the category's context, then looks
  the page up scoped to it, then applies the page's own rules, then sets up
  `$PAGE` with `set_category_by_id()` first (it throws once a course or a
  category is already set). Never reorder it: the answers a visitor gets would look identical,
  and what would change is that an anonymous request reaches the database
  before it is refused, doing work that differs between ids that exist and ids
  that do not. `request_test` holds the order by counting database statements on
  the refusal path (zero), with a public category as the control that the
  meter sees a lookup. `request::legacy()` (the upstream `?id=` and
  `?menuname=` addresses) can only apply the predicate AFTER its lookup,
  because an id names no category until the row is read. `redirect()` throws
  under PHPUnit with no URL in the message, which is why the class RETURNS its
  target and `index.php` calls `redirect()`. Nothing calls `require_login()` for a
  page with an access level any more: upstream's call read it through `empty()` on a
  `custompage`, which was always true until `custompage::__isset()` existed, so it
  never ran. **Any `isset()`/`empty()` on a `custompage` needs that method**; `??`
  goes through `__get()` and worked all along, which is why only the access level broke.
- **Every page's embedded files live under its own id, and nothing serves item id 0.**
  `pages_edit_product_form::pagecontent_itemid()`, `renderer::save_page()`,
  `custompage::rewrite_file_urls()` and the `pagecontent` branch of `local_page_pluginfile()` all
  use item id = page id, in both contexts; keep the four in step. Upstream stored every site-wide
  page under item id 0, the editor of any of them loaded the whole area, and a save made the area
  equal to the draft, so two editors saving at once deleted each other's files
  (`tests/file_areas_test.php` reproduces it). Step 2026102800 copied the shared files to each page
  that names them and left the old area for an orphan collector. A new page's editor gets item id
  null, which makes `file_prepare_draft_area()` start an empty draft; 0 would load whatever is still
  stored under 0. In a test that saves through the form, `file_get_submitted_draft_itemid()` reads
  `$_REQUEST`, which `mock_submit()` does not fill: set `$_REQUEST['pagecontent']` around the save
  and unset it after, or the next editor opened reuses that draft.
- **Deleting a page is `bin::delete()`, and every bin method acts on its own context only.**
  `pages.php` and `bin.php` check the capability in the context their URL names; `bin` then reads
  the row with `contextid` = that context and the `deleted` value its action needs, so an id typed
  into a URL can never reach another context's page or the wrong side of the bin. A restore takes
  the slug back under the save path's `menuname` lock (`slug::restored_name()`, then
  `unique_in_context()`). A permanent deletion takes that lock too, page by page, and reads the row
  again under it, so a page restored after the list was read stays; a busy lock stops the loop and
  leaves the rest in the bin. It then runs in one transaction: H5P deployments, both file
  areas, short codes, the row. `purge_expired()` deletes a deleted row whose context is gone
  whatever the retention: core deleted its files with the category, so nothing could restore it.
  The setting is read through `bin::expiry()`, which answers 7 days while it was never saved.
- **`save_page()` writes the row first, then the files, and both inside the lock.** A row the database
  refuses must not have cost the live page its files, and files written after the release could land
  in a context `lifecycle::category_moved()` has just emptied. The text is given its placeholders
  before the row is written (`file_merge_draft_areas()`, `file_rewrite_urls_to_pluginfile()`, what
  `file_save_draft_area_files()` runs on a text).
- **A page's areas hold only the files the page uses, and two rules keep them so.**
  `files::prune_draft()` runs in `save_page()` before either draft save: it keeps a draft file named
  by the editor's text (its draft address), by contenthtml (`@@PLUGINFILE@@/path` or the page's own
  `/local_page/pagecontent/<id>/path`) or by the head field (that address alone: the viewer rewrites
  no placeholder there), reading the fields as stored and URL-decoded once (an H5P
  embed names its file inside a query string). Core's `file_remove_editor_orphaned_files()` must not
  replace it: it reads the editor's text only. `files::collect_orphans()` deletes an area whose
  (context, item id) names no row stored in that context, deleted rows included, so the bin keeps its
  files; item id 0 never names a row. It takes the `menuname` lock because `lifecycle::category_moved()`
  moves a page's files into the new context before it re-points the row, under that lock.
- **`\local_page\local\links` is the only place an address is spelled.** The request class, the
  canonical tag, the listing card, the shortlink handler and the Behat step all ask it; a
  `new moodle_url('/local/page/index.php', ...)` written anywhere else is how two parts of the plugin
  come to disagree about where a page lives. It answers the route only while
  `$CFG->routerconfigured` is set — the fleet stacks set it in `config.php`, so PHPUnit and Behat see
  it; `mdl ci` (PHP's built-in server) does not — and every test whose answer depends on it sets it
  explicitly, then empties the DI container, because the router memoises its base path when built.
- **Codes are minted at save, never on a GET.** `renderer::save_page()` calls `links::share()` for a
  category page while the router is configured; the card only reads `links::existing_share()`. Minting
  goes through core's `\core\shortlink::create_public_shortlink()` with no retry around it: core's
  delegated transaction is left undisposed when its insert fails, and catching that on PostgreSQL would
  poison the rest of the request. A page in the recycle bin keeps its codes (the handler refuses a
  deleted row, and a restore gives the address back); `bin`'s permanent deletion, a category deleted
  with its content and `db/uninstall.php` forget them; core deletes nothing from `{shortlink}`.
  That is all `db/uninstall.php` does: the plugin's files need no loop there, because
  `uninstall_plugin()` calls `file_storage::delete_component_files()` after the plugin's own
  function, in every context.
- **The legacy script's two redirects sit on opposite sides of the rules, on purpose.** The slug form
  (`request::category(..., legacy: true)`) answers a 303 to the route BEFORE any lookup — the same
  redirect for every id and slug, so it tells nobody anything. The `?id=` form (`request::legacy()`)
  answers its 303 only AFTER the page's rules and the predicate: the redirect spells the page's
  category and slug, and handing that to a visitor the page is withheld from names the page. The id
  form `?category=N&id=M` has no route and is still served. index.php cannot choose the status — core's
  `redirect()` always sends 303 — so the answer carries it (`request::$status`) for the controller.
- **In a `route_testcase` the harness's router must be the only one the process builds.** Spelling a
  routed address (the builder, `get_path_for_callable()`, `links::share()`) BEFORE `process_request()`
  builds a second router whose application maps every route onto the first one's collector, and the
  request answers 500. Seed `{shortlink}` rows directly in route tests and spell expected addresses
  after the request. A second request in the same test works once `\core\di::reset_container()` has
  emptied the container (measured here on `page_test`'s three-request oracle test).
- **`publicaccess` fails closed, and nothing declares a dependency.** Without
  `\local_unlistedcourses\category_discoverability` nothing is public, which is
  the state of every CI leg — the plugin is not installed there. Tests that
  need a public category pass `\local_page\tests\public_predicate`
  (`tests/classes/`, autoloaded under PHPUnit only) through the `$predicate`
  argument; the tests that read the real predicate skip themselves, or assert
  only the refusal, where it is missing. It memoises per category id for the
  request and ids repeat between tests, so call its `reset_caches()` first.
- **`catalogue::for_viewer()` answers what the page ADDRESS answers, and is the one read API another
  plugin gets.** Same guard order as `request::category()` - the visitor's refusal before any lookup,
  zero statements, held by `catalogue_test` exactly as `request_test` holds the request's - then the
  category's own context, then `local_page_user_can_view_page()` row by row. One departure, on
  purpose: it lists only LIVE pages inside their window even for somebody the address lets preview
  a draft, because the list is what readers see (the theme's owner decided it, 2026-09-27). The
  statement's `deleted = 0` is a narrowing and not a guard - the read rule refuses a deleted row
  before even the administrator's shortcut, which is why it has no mutation gate. The statement names
  its columns, and a column the read rule asks about that is missing there reads as "no restriction":
  add it to `COLUMNS` with the rule. It returns the
  plain spelling and `links::page()`'s address; a caller must never be handed rendered markup,
  so a change in how this plugin renders a page cannot reach another plugin's HTML.
- **An access level made only of negations grants the page to everybody who
  holds none of them**, anonymous visitors included, because with no positive
  entry there is nothing else to require. `tests/lib_test.php` asserts it on
  purpose; it is closed at save time (the form refuses such a list), not here.
  With a positive entry beside it, a negation narrows: `capA, !capB` is a holder
  of `capA` who does not hold `capB`.
- **Two `has_capability()` facts from core decide how this predicate behaves for
  visitors who are not logged in.** With `$CFG->forcelogin` on, every capability
  check returns false for user id 0 (`lib/accesslib.php:476`); and guests and
  anonymous visitors can never hold a capability whose captype is `write` or
  whose riskbitmask carries `RISK_XSS`, `RISK_CONFIG` or `RISK_DATALOSS`
  (`lib/accesslib.php:481-485`). `local/page:addpages` is a `write` capability with `RISK_XSS` and
  `RISK_DATALOSS` (`db/access.php`), so the editor-preview branch is unreachable for them whatever
  the role definitions say. Upstream gave it to the course creator; this fork does not, and step
  2026120200 revokes that archetype's allow at the system context.
- **`lib.php` and `db/uninstall.php` must NOT carry a `MOODLE_INTERNAL` guard.**
  Both declare functions and nothing else, so the guard is exactly what
  `moodle.Files.MoodleInternal.MoodleInternalNotNeeded` objects to, and under
  `--max-warnings 0` that one warning fails the build. A `phpcs:ignore` to
  silence it was the previous shape; do not bring it back.
- **`mt-6` is a real class on Moodle 5.2 and is used on purpose.** Boost extends
  Bootstrap's spacer map with a sixth step
  (`theme/boost/scss/preset/default.scss:95-103`, `3rem`), so `mt-6` resolves
  and `mt-5` would silently shrink the gap between the status sections to
  `2rem`. Do not "fix" it towards Bootstrap's stock scale.
- **Every `bg-*` on a badge carries a text utility.** Bootstrap 5 defaults badge
  text to white, so `bg-warning` measured 1.95:1 against the 4.5:1 AA floor
  before the pairing was added. Three places emit badges — the PHP
  (`classes/output/page_card.php`), the card's Mustache (`templates/page_card.mustache`)
  and `local_page_status_badge()` in `lib.php` (`templates/status_badge.mustache`), which
  pairs each `bg-*-subtle` with its `text-*-emphasis` — fix all three.
- **The page heading is built with formatting OFF.** `local_page_render_view()` formats the
  page name with `format_string()` itself, appends the status badge for somebody who may edit
  the page, and calls `set_heading($heading, false, false)`, because a formatted heading would
  escape the badge's markup. Anything else appended there has to be escaped by whoever builds it.
  Upstream drew the status from `styles.css` with `h1.page-header-headings::before`; on 5.2 the
  class sits on the div around the heading (`lib/templates/context_header.mustache`), so it never
  matched, and it was English in every language. `tests/styles_test.php` keeps text out of the
  sheet. On 5.2 the theme sheet serves this plugin's CSS BEFORE Bootstrap's `.badge`, so a rule
  sizing a badge needs two classes (`.badge.local-page-status-badge`) to win.
- **Dark mode is `:root[data-bs-theme="dark"]` and nothing else.** Moodle 5.2
  emits no `.theme-dark`, so a rule keyed on it matches nothing. `styles.css`
  reads `--bs-*` tokens with literal fallbacks; never reintroduce a hard-coded
  palette, and never declare a `--mds-*` name (core's namespace).
- **`.htaccess` ships.** It is listed in neither `.gitattributes`'
  `export-ignore` block nor `.gitignore` for that reason.
- **`moodleform` throws the query string away when it picks its own action.**
  With no action argument it posts to `strip_querystring($FULLME)`
  (`lib/formslib.php:201`), which is harmless while every screen is site-wide
  and fatal once a page's context travels only in the URL: a NEW category page's
  editor posted back to a bare `edit.php` and was refused on the wrong capability
  (an existing page carries its id in a hidden field, so it was unaffected). `forms/edit.php`
  names its action, and `MoodleQuickForm` turns a `moodle_url` into hidden
  inputs (`lib/formslib.php:1746`). No unit test of the save path can see this
  class of defect — they call the save path directly, and the request that never
  arrived is the whole bug; `tests/behat/category_pages.feature` is what caught
  it.
- **`db/install.xml` hides an ordering defect in `db/upgrade.php`, and no gate in
  the pipeline can see one.** A fresh install reads the XMLDB file and never
  walks `xmldb_local_page_upgrade()`, so the PHPUnit site, the Behat site and
  every `mdl ci` leg are provisioned straight past whatever order the steps are
  in. The only thing that walks it is a real site coming from an earlier
  release. An upgrade step that READS a column therefore has to be numbered
  above the step that ADDS it: the slug normalisation reads `contextid` and was
  numbered one version below the step adding it, which killed the whole site's
  upgrade with a fatal and left it half applied — underneath a green suite, six
  green static gates and two clean mutation sweeps. Verify any change to the upgrade
  path by running `mdl upgrade` against a stack whose stored version is older
  (`select value from m_config_plugins where plugin='local_page' and
  name='version'`), never by a green test run.
- **Upgrade steps call frozen code in `db/upgradelib.php`, never the plugin's classes.** A step runs
  against the schema of its own version whatever release the site is heading for, so a class method
  that later learns to read a newer column kills every upgrade that starts below the step calling it.
  `local_page_upgrade_normalise_slugs()` is a copy of `slug::normalise_all()` that reads only `id`,
  `menuname`, `deleted` and `contextid`; steps 2026092202 and 2026092210 call it. Never edit a
  function a step calls: a change of behaviour is a new function and a new step, and
  `tests/upgradelib_test.php` (which runs the frozen copy and the class on the same rows and requires
  the same table) then compares the class with the new function. `db/upgrade.php` requires the file
  inside `xmldb_local_page_upgrade()`, so neither file has top-level code or a `MOODLE_INTERNAL` guard.
- **Friendly URLs have one collision rule, `slug::first_free()`, and both paths that rename use it.**
  `normalise_all()` (the upgrade) and `unique_in_context()` (a category move, and the save path naming
  a page saved with no slug) move a page to the first of `-<id>`, `-<id>-2`, `-<id>-3` that is free;
  a slug already ending in `-<id>` gains only the counter. In `normalise_all()` "free" means no row
  claimed it earlier in the pass AND no other live row of the context holds it. Checking only the
  first moved page 3 onto the `x-3` a lower id held, and a second run kept it there: the idempotence
  test passed over a duplicate, because a value ending in the page's own id is the form that page
  moves to. Prove a change here on a fixture where the `-<id>` form is already held, and assert the
  table after the second run, not only its return value.
- **`edit.php` and `pages.php` refuse a visitor and a guest before any lookup.** The editor's
  `scope::for_category()` and the listing's `context::instance_by_id()` are MUST_EXIST lookups, so
  an anonymous request reaching one answered an exception for a missing id and the login page for an
  existing one. `require_login()` with no course sets no course or context on `$PAGE`, which is what
  keeps `set_category_by_id()` the first `set_*()` call after it. Both scripts use
  `require_login(null, false)` followed by a refusal of the guest account (the login page, with
  `wantsurl`, which is what `require_login()` gives a visitor): a guest session passes a plain
  `require_login()`, and its default argument even logs a visitor in as the guest where
  `autologinguests` is on, so a guest would otherwise reach the lookups and meet the same oracle.
  The rationale is written once, in the comment above the check in `edit.php`; `pages.php` points at
  it. After the login, the three scripts authorise BEFORE any `$PAGE` category or heading set-up,
  through `scope::require_manageable()` (pages.php, bin.php, the editor's `?category=`) and
  `scope::require_editable()` (the editor's `?id=`): a missing context, a wrong level and a missing
  capability answer alike, and a refusal page never carries the category in its body classes or in
  the `debugpageinfo` footer. They change state on a POST only. Scenarios of
  `tests/behat/category_pages.feature` and `recycle_bin.feature` hold the order and the POST rule; no
  unit test can, because these are scripts.
- **A visitor who may not read a page meets one answer at every address.** `request::category()`
  refuses before its lookup; `request::legacy()` (`?id=`, `?menuname=`) refuses after it, but for
  every reason alike, a missing id included, so the answers cannot be told apart. The `/p/` handler
  sends a reader who may not read the page to `links::legacy()`, never to the routed address, which
  spells the category and slug.
- **A new `lib.php` callback is invisible on the web until the plugin function
  cache is rebuilt.** `get_plugins_with_function()` — which is how core finds
  `local_page_extend_navigation_category_settings()` — is memoised in MUC, so the
  category node simply does not appear after the function is written. A
  `version.php` bump plus `mdl upgrade m502`, or `mdl purge m502`, is what makes
  it visible. PHPUnit never reads that cache, so the tests pass while the browser
  shows nothing, which is exactly the wrong way round to debug it.
- **The head tags are a renderable registered for a hook, and `$CFG->additionalhtmlhead` is never
  touched.** `local_page_render_view()` ends with `opengraph::set(opengraph::for_page(...))` when the
  viewer may read the page and `opengraph::set(null)` when not, and registers LAST: the hook
  (`before_standard_head_html_generation`, dispatched from `core_renderer::standard_head_html()` for
  every page, error pages included) writes whatever is registered, so nothing that can still throw may
  come after the registration. Upstream appended its tags to `$CFG->additionalhtmlhead` mid-request —
  a site setting — and that must not come back. A change to `db/hooks.php` registers only after a
  `version.php` bump and `mdl upgrade`; PHPUnit tests reach the callback directly and would pass while
  the web shows nothing, so `test_the_callback_is_registered_for_the_head_hook` dispatches through
  `\core\hook\manager::phpunit_get_instance()` on this plugin's own `db/hooks.php`.
- **The mustache lint validates a template as body content**, where `<meta name=...>` and
  `<link rel="canonical">` are invalid and RDFa `<meta property=...>` is not. So the template renders
  the Open Graph property metas only, and the callback writes the name metas (description, keywords,
  author, robots) and the canonical link as literal strings through `s()`. Every value is held in the
  plain spelling (`format_string()` with escape off) and escaped exactly once where it is written; a
  page name with a bare `&` is the fixture that proves it.
- **An og image is only ever a raster whose content is the type its name says.** The file manager's
  `accepted_types` (and the upload repository) judge a file by its NAME, and the file store types it
  by that name, so an SVG saved as `cover.png` arrives typed `image/png`. `ogimage::is_image()` — one
  of the accepted extensions AND core's `stored_file::is_valid_image()` (content type equals stored
  type) — is asked by the editor's `validation()`, the file route and `ogimage::file()`; each call
  site has its own gate. Neither half alone suffices: core counts a genuine SVG as a web image, and
  the name check alone was the original hole. A route test must ask through `lib_test`'s
  `ask_ogimage_route()`, which carries the ETag of the file the route would send: a mutated route
  then answers 304, where it would otherwise write a PNG's binary bytes into the PHPUnit log, which
  BSD grep reads as a binary file — and `mdl mutate` then finds no test count and aborts the sweep.
- **The image's size comes from core's cache, keyed by content hash.** `stored_file::get_imageinfo()`
  caches in `core/file_imageinfo` (`lib/filestorage/file_system.php`), so the plugin keeps no cache of
  its own, and `save_page()` measures nothing: the draft is measured on the way in, under the same
  content hash the stored file gets, by core's validation of a restricted file manager
  (`file_get_all_files_in_draftarea()`) and by the form's content check (`is_valid_image()`). A
  save-time measurement was written, swept silent (the `og_measure_at_save` gate reddened nothing) and
  removed; `save_page_test` holds the property. A render after a purge measures on the spot. The image ADDRESS carries the content hash as a directory segment; the file
  route accepts it or upstream's flat address, never compares it with the file (a cache key, not a
  credential) and refuses any other segment. Only a refusal can be asserted through
  `local_page_pluginfile()` in general — a served file reaches `readfile_accel()` — except with the
  file's own ETag in `If-None-Match`, which answers 304 before a byte is written; `lib_test` uses that,
  with the CLI's header warnings swallowed for the duration of the call.

- **A deleted category's pages are deleted by the event, never by a pre-delete callback.**
  `delete_full()` throws half way when a course cannot be deleted (on 5.3, one with a pending
  asynchronous backup) and leaves the category in place, so the plugin has no
  `pre_course_category_delete` callback: it once binned the pages and dropped their short codes for a
  deletion that never happened. `lifecycle::category_gone()` observes `course_category_deleted`, whose
  context id is all that is left of the context, and which fires after `delete_move()` too: a page
  saved in the old context after the callback ran is then carried to the new parent, without the files
  core purged. A row stored after the event stays live under a missing context; it answers as a
  missing page (`request::load()`), and the bin's task deletes it once its category is gone as well
  (`lifecycle::delete_stranded()`). A live row whose category still exists is left alone.
- **Core deletes the category's CONTEXT in both of its delete paths, so the files move inside the
  callback or not at all.** `delete_move()` (`course/classes/category.php`) calls
  `local_page_pre_course_category_delete_move()` before anything else and ends with
  `$context->delete()`, which purges every component's files there. `lifecycle::category_moved()`
  therefore moves both areas (`move_area_files_to_new_context()`, item id = page id) BEFORE it
  re-points the row, and re-checks the slug in the new context under the save path's `menuname`
  lock, having read the pages under it. A child category's pages are never the parent's business: `delete_full()` recurses
  and each child has an event of its own, and `delete_move()` re-parents children with their own
  contexts. A move to the root is refused (`movecatcontentstoroot`, core's own WS error) while the
  category holds a live page — core cannot complete that move anyway: it dies resolving the root's
  category context after the callbacks. The callbacks are found through `get_plugins_with_function()`,
  so a change to them needs the version bump and `mdl upgrade` like any other `lib.php` callback.
- **A move that fails part-way is not rolled back, and that is the accepted behaviour** (the one
  minor finding of the stage-8 review, documented in `lifecycle::category_moved()`). The loop opens
  no transaction and `course/management.php` calls `delete_move()` outside one, so a database failure
  between pages leaves the pages already handled in the new parent with their files, the rest in the
  old category with theirs, and the category itself in place (the exception stops `delete_move()`
  before core changes anything). Running the move again completes it — a carried page no longer
  names the old context, and an area whose files already moved is empty. One window is narrower, and
  it is the one a claim of "re-running always completes it" misses: `move_area_files_to_new_context()`
  copies every file and only then deletes the originals, so a failure inside that copy leaves copies
  in the new context beside intact originals, and the next run stops on that page with a
  `stored_file_creation_exception` (duplicate `pathnamehash`). Deleting that page's copies from the
  new context — `get_file_storage()->delete_area_files(<new context id>, 'local_page', <area>,
  <page id>)`, the originals are still in the old one — lets the next run complete. Both cases were
  measured on m502 on 2026-09-23 by calling the class directly on probe categories. Core's web
  service `core_course_delete_categories` wraps the whole deletion in one delegated transaction, so
  none of this arises through it. Making the copy idempotent (skip a file the target already holds)
  would close the window; it was left out because stage 9 changes no code.
- **An H5P package in a page is NOT guarded by the page, and that is the accepted behaviour** (SEC-01,
  owner, 2026-12-03, option "document it" over refusing `.h5p` in pages). `/h5p/embed.php` reads the
  package through `\core_h5p\api::get_content_from_pluginfile_url()`, whose
  `can_access_pluginfile_hash()` checks only the context level (a category: nothing unless
  `forcelogin`; the system context: logged in, not a guest) and never calls
  `local_page_pluginfile()`; the deployed content files (`core_h5p`/`content`, by sequential h5p id)
  go through the same check. The `.h5p` redirect in `local_page_pluginfile()` is a convenience, not a
  guard. The README section "H5P packages in a page" and `page_content_description_help` tell
  administrators and authors; keep them in step with any change here. Closing it means refusing
  `.h5p` in the editor and the save, dropping that redirect and deleting the deployments of pages'
  packages (`files::forget_h5p()`).
- **Other plugins declare the same category callbacks and run first.** `local_dimensions`
  (alphabetically before `local_page`) implements `pre_course_category_delete_move()` on the fleet
  stacks and dies on a root target with a database error of its own. `lib_test`'s root test therefore
  deletes through a category built like core's `category_hooks_test` mock — real in everything but
  `get_plugins_callback_function()`, which names this plugin's callbacks alone. The other lifecycle
  tests go through the unmocked class, so they also prove the plugin coexists with whatever else the
  stack has installed.

## Testing notes

- `tests/generator/lib.php` (`local_page_generator::create_page()`) writes the
  row with `insert_record()` rather than through the plugin's save path: the
  save path applies editor and file handling that access-rule tests do not want,
  and the access rules read the stored row. Every column has a default, so a
  test names only the fields it is about.
- `tests/lib_test.php` requires `lib.php` at the top of the file, because
  nothing in a PHPUnit run loads a local plugin's `lib.php` for you.
- Two Behat features, both tagged `@local @local_page` and run with
  `mdl behat m502 @local_page`, all scenarios deliberately non-JavaScript.
  `tests/behat/category_pages.feature` walks a category manager from the
  category page to the pages screen and back, which is the one path no unit
  test can assert because it is made of links, sends a visitor and then a
  guest to the editor and to the pages list of a category that does not exist
  and of one that does (the login page every time; the list is reached through
  the `I visit the pages list of the category` step of `behat_local_page.php`,
  which resolves the category's context id), and shows the status badge in a
  page's heading to the category's manager and not to a manager of another
  category.
  `tests/behat/anonymous_viewer.feature`
  runs with `forcelogin` switched on in its Background — the production state,
  stated rather than assumed — and holds three things: a visitor still reads a
  site-wide page, a visitor asking for a category page meets the login page and
  is brought back to the page after logging in, and an administrator reads that
  same page — then the last two again at the routed address. There is no
  "public category renders for a visitor" scenario on purpose: "public" comes
  from `local_unlistedcourses`, which the CI matrix does not install, so that
  control is PHPUnit's (`request_test` with the predicate double, and
  `route/controller/page_test` with the real predicate, skipped where it is
  absent). `tests/generator/behat_local_page_generator.php` creates
  `"local_page > pages"` (a `category` column takes a category idnumber), and
  `tests/behat/behat_local_page.php` visits a page at its category address,
  whose category id Behat cannot compute. Its "routed page" step asks
  `links::category_page()` in the Behat process rather than spelling
  `/local_page/category/...`: the fleet stacks' Behat site has the router, the
  matrix's `php -S` site has neither a rewrite nor `routerconfigured`, and the
  builder answers each with the address it serves. That context file must never
  carry a `MOODLE_INTERNAL` guard. `mdl ci --behat` therefore proves something here, and
  the fleet's "Behat collected no scenarios" guard is live for this plugin.

## MDL Shield reviews

Pull request reviews by MDL Shield are **manual only**. Comment `!mdlshield review` (what is
new since the last review) or `!mdlshield review full` (the whole pull request) on a pull
request; the commands work for the repository owner and the `trusted_users` of
`.mdlshield/config.yml`, and a forced command ignores the filters and a draft's silence.
Nothing runs on its own because `include.branches` names a branch no pull request targets
(a non-empty include list is a requirement; an empty one was measured NOT to stop automatic
reviews).

- **A review is a counted resource, so ask for one on purpose.** The monthly quota is shared by every
  repository, and only a completed review uses one. The owner posts the command; a session never
  does without being told to for that pull request. Keep a pull request at or under **3,000 effective
  changed lines** (additions plus deletions after `exclude.paths`; the limit is MDL Shield's own
  and 12,000 is the hard one, forced reviews included): `mdl mdlshield size <repo-dir>` estimates it.
  One `review full` per pull request, after the local matrix is green. The rule and its reasons are
  in the fleet CLAUDE.md (section 4, "MDL Shield review budget").

- `.mdlshield/config.yml` and `.mdlshield/context.md` are read **from the default branch
  only** (`main`), so a pull request cannot change the rules that judge it, and the pull
  request that first adds them is judged by the website settings instead. Both are
  `export-ignore`d and never reach the release zip. The file overrides the website for each
  key it names; an invalid file stops reviews for the repository until it is fixed, and an
  unknown key only raises a warning on the summary comment.
- **One Moodle version per repository.** There is no per-branch mapping, so the file pins
  `moodle.versions: ["5.2"]`. A pull request that targets another branch of this repository is reviewed against that same core.
- `fail_on.severity` is `high`: the check fails on an open finding at or above it. Code
  quality findings never block, only security findings do.
- The context file is project knowledge that **influences** the reviewer and is not a
  filter. Keep it in step with the code it states: capabilities, the web service list and
  the facts it calls deliberate. The website's own review context is replaced entirely by
  this file, not merged.
- On the website the repository still needs *Enable pull request reviews* and a granted
  preview access; the file cannot do either.

## When in doubt

Follow the patterns in existing files, and remember which side of the fork line
a file is on. The codebase is internally consistent — if a new file feels like
it matches no existing shape, re-examine the approach.

## State of the fork (2026-09-25)

The category-pages series (`1.0.10+uai.1` to `uai.9`) is merged: pull request #1
took the stacked branches `stage-0-fleet-onboarding` (`90e75b3`) ->
`stage-1-security` (`909f8b4`) -> `stage-2-data-model` (`afc026f`) ->
`stage-3-trust-publish` (`0360cf9`) -> `stage-4-authoring` (`961505b`, then
`30f2fa8`, the fleet-rule mirror) -> `stage-5-viewer` (`2028da4`) ->
`stage-6-addresses` (`12d88df`) -> `stage-7-opengraph` (`ba36f38`) ->
`stage-8-lifecycle` (`10e3011`) -> `stage-9-adoption` (`f225a45`) into `main`
(merge `8d7392c`, `[skip ci]`; the gate was the local matrix). The stage branches
stay on the remote as the record of the series; `stage-2` and `stage-3` carry the
broken upgrade order fixed in stage 4, so never deploy one of them to a real site.

Four branches follow it:

- `comments-audit`: the comment audit (`89440e5`, comment lines only) and the
  five code findings it raised, fixed as `1.0.10+uai.10` (two upgrade steps, the
  frozen `db/upgradelib.php`, the shared slug collision rule, the editor's
  login-before-lookup order).
- `audit-improvements`: the improvement findings the audit left open, as `1.0.10+uai.11` (the
  guest refusal in the editor, the localised status badge, the card's accessible names, the
  negation-only message, dead code).
- `pages-oracle`: the listing's login-before-lookup order and guest refusal, as `1.0.10+uai.12`
  (the same oracle the editor had closed, now closed in `pages.php`), and the unused `none` string
  removed.
- `claude/compassionate-davinci-l4zo5z` (2026-09-27): `catalogue::for_viewer()`, the read API the
  theme's pages strip (T2) lists a category's pages through, as `1.0.10+uai.13`. It is the tip of
  the fork.
- `upstream-security-fixes` (on `cf3df54`, upstream's own `main`, unchanged since
  the fork): the eight fixes worth offering upstream (seven in code, one in the README),
  one commit each, release `v1.0.11` unreleased. The eighth, `7a8a5c4` after the release
  commit, is the access-level bypass this fork fixed in `db350ef` (`custompage::__isset()`).
  On the four legs upstream's own `ci.yml` runs (PHP 8.2/8.3 x pgsql/mariadb, 5.1) PHPUnit,
  phpdoc, validate, savepoints, mustache and grunt pass; `mdl ci`'s phpcs, codebase and
  leftover fail on upstream's own lines (`lib.php:303`, no `COPYING.txt`, markers in its
  workflows), which the branch leaves alone. The upstream pull request is opened only
  when the owner says so (decision D10).

There is never a release tag (D11): installs come from git, syncs from upstream
by merge. The theme follow-ups T1-T3 are recorded, with the facts a later session needs, in the
theme repo's `docs/local-page-followups.md`: T1 (the hotsite's share picture) is built in the theme
alone, T2 (the pages strip) through `catalogue`, and T3 (the `/curso/` rewrite) is not started. Production
adoption follows the README's *Adopting category pages* checklist; the plugin is
not installed at the reference site yet.
