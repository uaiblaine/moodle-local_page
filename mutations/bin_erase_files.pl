# bin_erase_files: a permanent deletion leaves the page's files behind.
s{                        \$fs->delete_area_files\(\$context->id, 'local_page', \$filearea, \$pageid\);\n}{};
