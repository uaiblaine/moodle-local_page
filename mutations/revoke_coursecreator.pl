# revoke_coursecreator: the upgrade step removes nothing, so every course creator of an older site
# keeps the site-wide right to unclean HTML the archetype no longer grants.
s{        unassign_capability\('local/page:addpages', \(int\) \$roleid, \$systemid\);\n}{};
