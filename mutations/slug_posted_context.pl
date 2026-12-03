# slug_posted_context: read the slug check's context from the posted hidden field again, so an author
# can ask whether a slug is taken in a category they may not edit.
s{\$contextid = \\local_page\\local\\scope::stored_contextid\(\$this->pagecontext\);}{\$contextid = (int) (\$data['contextid'] ?? 0);};
