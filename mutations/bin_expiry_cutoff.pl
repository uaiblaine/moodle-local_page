# bin_expiry_cutoff: the retention is ignored: every page in the bin is over its time.
s{            \$cutoff = \$now - \$expiry;}{            \$cutoff = \$now;};
