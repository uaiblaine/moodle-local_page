# rewriter_own_host: the rewriter matches a path suffix again, as upstream did, so another host's
# viewer, or a path below this site, is rewritten into this site's friendly address.
s{        if \(\$url->out_omit_querystring\(\) !== \$CFG->wwwroot \. '/local/page/index\.php'\) \{}{        if (!str_ends_with(\$url->get_path(false), '/local/page/index.php')) \{};
