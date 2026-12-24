# files_inside_lock: the earlier draft: the files are written after the lock is released, so a move that waited for it leaves them behind.
s{(                if \(\$result && \$result > 0\) \{\n                    file_save_draft_area_files\()}{                \$lock->release();\n$1};
