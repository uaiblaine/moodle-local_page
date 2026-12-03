# pagecontent_forcedownload_call: delete the pagecontent branch's call to the download decision, so
# a category page's HTML file goes out inline again whenever the address asks for nothing.
s{        // A category page's files go out as attachments; see the function for why\.\n        \$forcedownload = local_page_pagecontent_forcedownload\(\$page, \(bool\) \$forcedownload\);\n\n}{}s;
