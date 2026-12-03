# new_page_form_context: the earlier draft. A new page is created in the contextid the browser posts,
# not in the context the form was opened for.
s{            \$formcontextid = \\local_page\\local\\scope::stored_contextid\(\$formcontext\);\n}{            \$formcontextid = (int) (\$data->contextid ?? 0);\n}s;
