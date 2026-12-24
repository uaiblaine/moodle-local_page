# bin_erase_cutoff: the retention's cutoff is not asked again, so a page that went back to the bin just now is erased.
s{ \|\| \(\$cutoff !== null && \(int\) \$row->timedeleted > \$cutoff\)}{};
