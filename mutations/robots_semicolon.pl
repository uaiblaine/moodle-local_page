# robots_semicolon: split the author's directives on commas only again, so "index;follow" is one
# token whose first word is "index;follow" and the index survives beside the noindex.
s{preg_split\('/\[,;\]/', \$own\) \?: \[\]}{explode(',', \$own)}s;
