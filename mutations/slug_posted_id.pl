# slug_posted_id: read the page the slug check exempts from the posted hidden id again, so posting
# another page's id lets its slug through the form.
s{\$pageid = \(int\) \$this->callingpage;}{\$pageid = (int) (\$data['id'] ?? 0);};
