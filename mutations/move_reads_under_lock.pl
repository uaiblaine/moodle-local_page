# move_reads_under_lock: the earlier draft: the pages to move are read before the lock.
s{(        \$newcontextid = \(int\) scope::for_category\(\$newparentid\)->id;\n)}{        \$rows = \$DB->get_records('local_page', ['contextid' => \$oldcontextid], 'id ASC', 'id, menuname, deleted');\n$1};
s{        try \{\n            \$rows = [^\n]*\n}{        try \{\n};
