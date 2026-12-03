# pages_delete_post_only: pages.php acts on pagedel for a GET again, so a followed link deletes.
s{if \(\$deletepage !== 0 && data_submitted\(\)\) \{}{if (\$deletepage !== 0) \{};
