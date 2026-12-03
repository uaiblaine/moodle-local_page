# bin_restore_publish_gate: a restore writes the stored audience back as it was, so an author who may
# not publish brings a public category page back to visitors who are not logged in.
s{                'onlyloggedin' => \(int\) \$audience->onlyloggedin,\n}{};
