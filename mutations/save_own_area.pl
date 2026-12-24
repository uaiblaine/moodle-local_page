# save_own_area: an existing site page's files are saved under item id 0 again.
s{(                        'pagecontent',\n)                        \(int\) \$result,\n}{$1                        \$iscategory ? (int) \$result : 0,\n};
