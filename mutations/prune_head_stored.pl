# prune_head_stored: the head field is read from the post alone, so with its setting off a file it names is pruned.
s{\(\$data->meta \?\? \$editable->meta \?\? ''\)}{(\$data->meta ?? '')};
