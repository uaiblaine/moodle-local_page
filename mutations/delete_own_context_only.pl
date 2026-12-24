# delete_own_context_only: every page of the site is deleted with one category.
s{\$rows = \$DB->get_records\('local_page', \['contextid' => \$contextid\], 'id ASC'}{\$rows = \$DB->get_records('local_page', null, 'id ASC'};
