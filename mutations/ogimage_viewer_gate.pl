# ogimage_viewer_gate: delete the reader half of the og:image gate, so the image of any live page in
# its window is served to anybody again, whatever its access level, onlyloggedin or category says.
s{        if \(!local_page_user_can_view_page\(\$ogimagepage\)\) \{\n            return false;\n        \}\n\n}{}s;
