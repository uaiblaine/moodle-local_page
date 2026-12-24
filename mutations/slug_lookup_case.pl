# slug_lookup_case: the lookup compares the address as typed, so on PostgreSQL a capital letter finds no page.
s{\\core_text::strtolower\(\(string\) \$menuname\)}{\$menuname};
