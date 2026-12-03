# delete_url_context: drop the contextid from a category card's delete form. pages.php then
# resolves the system context, checks local/page:addpages there and refuses a category manager
# outright, and refuses even an administrator at the row comparison, because the row does not
# belong to the context the screen was authorised for.
s{            \$data->deletecontextid = \(int\) \$context->id;\n}{};
