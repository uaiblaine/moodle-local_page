# bin_purge_deleted_only: the row is read again without its deleted flag, so a live page, or one restored meanwhile, is erased.
s{\['id' => \$pageid, 'deleted' => 1\], 'id, contextid, timedeleted'}{['id' => \$pageid], 'id, contextid, timedeleted'};
