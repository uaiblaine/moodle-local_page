# robots_category_default: drop the noindex a category page gets on a site closed to search engines.
# Every category page would then be indexable by default, and an author's own "index" would undo the
# site's decision, which is not a decision its author may make.
s{        if \(scope::is_category\(\$page\) && empty\(\$CFG->opentowebcrawlers\)\) \{\n.*?\n            return implode\(', ', array_merge\(\['noindex'\], \$kept\)\);\n        \}\n\n}{}s;
