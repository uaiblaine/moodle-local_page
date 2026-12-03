# placeholders_category_skip: a category page substitutes the reader's placeholders again, so an image
# address its author wrote around {email} carries every reader's address to the author's server.
s{        if \(\\local_page\\local\\scope::is_category\(\$page\)\) \{\n            return \$text;\n        \}\n\n}{}s;
