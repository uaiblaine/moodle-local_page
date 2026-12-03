# manageable_category_missing: the editor's ?category= form looks a missing category up MUST_EXIST
# again, so it answers core's missing-record error where an existing one answers the refusal.
s{        \$context = \\core\\context\\coursecat::instance\(\$categoryid, IGNORE_MISSING\);}{        \$context = \\core\\context\\coursecat::instance(\$categoryid, MUST_EXIST);};
