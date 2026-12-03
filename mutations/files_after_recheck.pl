# files_after_recheck: the earlier draft. An existing page's draft is saved into its live area before
# the menuname lock and the slug re-check, so a save refused there has already replaced the files.
s{                /\*\n                 \* Only now, with the lock held[^\n]*\n(?:                 \*[^\n]*\n)+                if \(!\$newpage\) \{\n                    \$recordpage->pagecontent = file_save_draft_area_files\(\n(?:[^\n]*\n){7}                    \);\n                \}\n\n}{}s;
s{            \$recordpage->pagecontent = \$pagecontenttext;\n}{            \$recordpage->pagecontent = \$newpage ? \$pagecontenttext : file_save_draft_area_files(\$draftitemid, \$writecontext->id, 'local_page', 'pagecontent', \$itemid, ['subdirs' => true], \$pagecontenttext);\n}s;
