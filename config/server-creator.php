<?php

return [
    // Nodes with this tag take new servers. Without a tag all public nodes do.
    'tag' => env('SC_NODE_TAG', ''),
    // What every user may create. An entry for a single user wins.
    'servers' => (int) env('SC_SERVERS', 0),
    'memory' => (int) env('SC_MEMORY', 0),
    // How many servers a user may put away. Their files stay on the node.
    'archives' => (int) env('SC_ARCHIVES', 3),
    // Names for new servers. Without a provider nothing is asked, shown or changed.
    'dns' => [
        'provider' => env('SC_DNS', ''),
        'domain' => env('SC_DNS_DOMAIN', ''),
        // The name all servers point to. Without it that is the address of their node.
        'target' => env('SC_DNS_TARGET', ''),
        'ionos_key' => env('SC_IONOS_KEY', ''),
    ],
    'donations' => [
        'PayPal' => env('SC_PAYPAL_URL', ''),
        'Buy Me a Coffee' => env('SC_COFFEE_URL', ''),
    ],
];
