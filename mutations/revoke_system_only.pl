# revoke_system_only: the upgrade removes the course creator's addpages in every context, an override
# a site set in a category included.
s{        unassign_capability\('local/page:addpages', \(int\) \$roleid, \$systemid\);}{        unassign_capability('local/page:addpages', (int) \$roleid);};
