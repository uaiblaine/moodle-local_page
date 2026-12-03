# manageable_level: a context of another level is no longer refused by its level, so a course below
# a managed category passes the capability check and a level with no capability throws a coding error.
s{        if \(\$context->contextlevel != CONTEXT_COURSECAT\) \{\n            throw self::refusal\(\);\n        \}\n}{};
