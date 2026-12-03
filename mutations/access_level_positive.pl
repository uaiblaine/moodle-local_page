# access_level_positive: drop the positive half of the access level, so a list naming capabilities
# no longer requires the reader to hold any of them (the negated half still refuses).
s{    return \$positives === 0 \|\| \$holdspositive;}{    return true;};
