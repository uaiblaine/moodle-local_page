# access_level_negated: drop the negated half of the access level, so holding a negated capability
# no longer refuses the reader: the shape the audit found, where "capA, !capB" admitted a holder of
# both (and, read left to right, everybody lacking capB).
s{        if \(\$negated\) \{\n            if \(has_capability\(\$capability, \$context\)\) \{\n                return false;\n            \}\n            continue;\n        \}}{        if (\$negated) {\n            continue;\n        }}s;
