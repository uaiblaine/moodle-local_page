# move_root_is_refused: a move to the root is not refused while the category holds a live page.
s{            if \(\$DB->record_exists\('local_page', \['contextid' => \(int\) \$oldcontext->id, 'deleted' => 0\]\)\) \{}{            if (false) \{};
