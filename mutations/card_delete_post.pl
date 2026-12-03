# card_delete_post: the card's delete confirmation becomes a GET form again, so the session key and
# the page id travel in the address the browser requests.
s{<form method="post" action="\{\{deleteurl\}\}"}{<form method="get" action="{{deleteurl}}"};
