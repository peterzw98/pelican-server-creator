<?php

return [
    // Nodes with this tag take new servers. Without a tag all public nodes do.
    'tag' => env('SC_NODE_TAG', ''),
    // What every user may create. An entry for a single user wins.
    'servers' => (int) env('SC_SERVERS', 0),
    'memory' => (int) env('SC_MEMORY', 0),
    // How many servers a user may put away. Their files stay on the node.
    'archives' => (int) env('SC_ARCHIVES', 3),
    'donations' => [
        'PayPal' => env('SC_PAYPAL_URL', ''),
        'Buy Me a Coffee' => env('SC_COFFEE_URL', ''),
    ],
];
