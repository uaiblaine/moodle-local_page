# bin_purge_context: a permanent deletion no longer asks which context the page is in, so one through another context's bin erases it.
s{                : \(int\) \$row->contextid === scope::stored_contextid\(\$context\);}{                : true;};
