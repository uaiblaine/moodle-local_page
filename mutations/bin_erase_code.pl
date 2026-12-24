# bin_erase_code: a permanent deletion leaves the page's short code behind.
s{                links::forget\(\$pageid\);\n                \$DB->delete_records}{                \$DB->delete_records};
