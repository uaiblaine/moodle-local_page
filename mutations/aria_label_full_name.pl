# aria_label_full_name: the accessible names carry the shortened title, so two long names with one start read alike.
s{(get_string\('page(?:edit|view|delete)_named', 'local_page', )\$fullname}{$1\$data->name}g;
