# bin_erase_lock: a permanent deletion goes ahead without the lock a restore holds.
s{        if \(!\$lock\) \{\n            return null;\n        \}\n\n        try \{\n            \$row}{        \$lock = \$lock ?: new \\core\\lock\\lock('none', new \\local_page\\tests\\racing_lock_factory(''));\n\n        try \{\n            \$row};
