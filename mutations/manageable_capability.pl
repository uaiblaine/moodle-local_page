# manageable_capability: any category passes, so the listing and the bin of a category the user does
# not manage open for them.
s{        if \(!has_capability\(self::capability\(\$context\), \$context\)\) \{\n            throw self::refusal\(\);\n        \}\n\n        return \$context;}{        return \$context;};
