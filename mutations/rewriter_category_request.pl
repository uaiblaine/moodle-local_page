# rewriter_category_request: rewrite an address that also names a category to the site page's
# friendly address, although index.php answers it as a category request.
s{            \|\| !empty\(\$params\['category'\]\)\n}{}s;
