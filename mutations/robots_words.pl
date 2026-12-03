# robots_words: judge whole comma-separated tokens again, so "index follow" (or index and nofollow
# joined by a no-break space) keeps index beside the noindex the site imposes.
s{preg_split\('/\[\\s\\x\{00A0\}\]\+/u', \$token, -1, PREG_SPLIT_NO_EMPTY\) \?: \[\]}{[trim(\$token)]}s;
