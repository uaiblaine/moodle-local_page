# files_after_recheck: the earlier draft. An existing page's draft is saved into its live area before
# the menuname lock and the slug re-check, so a save refused there has already replaced the files.
s{(            \$lockfactory = \\core\\lock\\lock_config::get_lock_factory\('local_page'\);\n)}{            if (!\$newpage) \{\n                file_save_draft_area_files(\$draftitemid, \$writecontext->id, 'local_page', 'pagecontent', \$itemid, ['subdirs' => true]);\n            \}\n$1};
