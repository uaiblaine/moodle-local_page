# legacy_uniform_refusal: the earlier draft. request::legacy() refuses a visitor only for a withheld
# category page, and answers a missing, deleted or withheld site-wide id with a 200, so an anonymous
# client sorts ids into category pages, site-wide pages and nothing.
s{        if \(!\$canview && publicaccess::is_visitor\(\)\) \{\n            return self::refuse\(\$url\);\n        \}\n\n        \$iscategory = (\(int\) \$page->id > 0 && scope::is_category\(\$page\));\n}{        \$iscategory = $1;\n        if (\$iscategory && publicaccess::is_visitor() && !\$canview) {\n            return self::refuse(\$url);\n        }\n}s;
