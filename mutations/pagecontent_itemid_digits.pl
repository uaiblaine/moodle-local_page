# pagecontent_itemid_digits: stop refusing an item id segment that is not all digits, so the cast after
# it reads "12x" (or " 12", or "12.0") as page 12 and serves its file under a second spelling.
s{(        // A page id is digits only, as in the ogimage branch below[^\n]*\n)        if \(!ctype_digit\(\(string\) \$itemid\)\) \{\n            return false;\n        \}\n}{$1}s;
