# robots_indexifembedded: keep indexifembedded among the author's directives on a closed site, so a
# category page framed by another site may be indexed despite the noindex.
s{\$contrary = \['index', 'noindex', 'all', 'indexifembedded'\];}{\$contrary = ['index', 'noindex', 'all'];}s;
