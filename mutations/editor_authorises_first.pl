# editor_authorises_first: edit.php reads the row without authorising it, as before the fix, so the
# category of a page the user may not edit is set on the page before lib.php refuses.
s{    \$editrow = \\local_page\\local\\scope::require_editable\(\$pageid\);}{    \$editrow = \$DB->get_record('local_page', ['id' => \$pageid, 'deleted' => 0], '*', MUST_EXIST);};
