# editable_missing_context: a row whose context is gone lets core's missing-record error through
# instead of answering "not found" like every other refusal.
s{        try \{\n            \$context = self::context\(\$row\);\n        \} catch \(\\dml_missing_record_exception \$exception\) \{\n            throw \$notfound;\n        \}}{        \$context = self::context(\$row);};
