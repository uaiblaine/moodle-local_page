# robots_author_index: a category page's own directive wins again on a site closed to search engines,
# so an author writing "index, follow" drops the noindex the site imposes (the shape the audit found).
s{        if \(scope::is_category\(\$page\) && empty\(\$CFG->opentowebcrawlers\)\) \{}{        if (\$own === '' && scope::is_category(\$page) && empty(\$CFG->opentowebcrawlers)) \{};
