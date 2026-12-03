# pagecontent_forcedownload_rule: make the download decision follow the address for every page, so
# the call stays in place and only the category rule inside it is gone.
s{    return \\local_page\\local\\scope::is_category\(\$page\) \|\| \$forcedownload;}{    return \$forcedownload;};
