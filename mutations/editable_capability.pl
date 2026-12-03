# editable_capability: the editor's ?id= form hands any live row to whoever asks, so edit.php sets up
# a foreign or hidden category on the page before lib.php's check refuses it (the audited order).
s{        if \(!has_capability\(self::capability\(\$context\), \$context\)\) \{\n            throw \$notfound;\n        \}\n}{};
