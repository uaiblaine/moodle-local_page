# access_level_empty_skip: stop skipping an empty entry, so a trailing comma or a bare "!" reaches
# has_capability(''), which answers a debugging notice and false (and counts as a positive entry).
s{        if \(\$capability === ''\) \{\n            continue;\n        \}\n\n}{}s;
