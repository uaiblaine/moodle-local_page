# shortlink_view_check: the /p/ handler answers every live page with its canonical address again, so
# core's Location header spells a draft's or a members-only page's category id and slug to anybody.
s{            // Somebody the page is withheld from[^\n]*\n            if \(!local_page_user_can_view_page\(\$row, \$this->predicate\)\) \{\n                return links::legacy\(\(int\) \$row->id\);\n            \}\n}{}s;
