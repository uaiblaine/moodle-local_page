# ogimage_context_match: drop the comparison between the page's own context and the context the
# file was requested through. Page ids are unique across the whole table, so without it the item id
# alone decides: a category context would serve a site-wide page's og:image, and the system context
# a category page's, whenever a file happens to sit under that id.
#
# The publication gate above it is a separate claim, held by ogimage_gate.
# Since the reaudit residuals (R-03) the context is part of the row lookup, so the mutation drops it
# from the query: a row of another context, or one whose stored context is gone, then reaches the
# read rule.
s{(        \$ogimagepage = \$DB->get_record\('local_page', \[\n            'id' => \$itemid,\n)            'contextid' => \\local_page\\local\\scope::stored_contextid\(\$context\),\n}{$1}s;
