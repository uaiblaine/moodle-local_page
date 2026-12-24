# prune_head_prefixes: the head field keeps a file by a placeholder that is never rewritten there.
s{\[\$meta, \$headprefixes\]}{[\$meta, array_merge(\$bodyprefixes, \$headprefixes)]};
