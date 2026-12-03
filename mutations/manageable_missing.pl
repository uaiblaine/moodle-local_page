# manageable_missing: a context id that names nothing is looked up MUST_EXIST again, so it answers
# core's missing-record error while an existing category answers the capability refusal.
s{        \$context = \\core\\context::instance_by_id\(\$contextid, IGNORE_MISSING\);}{        \$context = \\core\\context::instance_by_id(\$contextid, MUST_EXIST);};
