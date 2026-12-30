<?php

/*
 * How the browsers in a call find each other. The sound and pictures go straight between them.
 *  - STUN tells a browser its public address, which people on different networks need. It sees that address only.
 *  - TURN passes the sound and pictures on where a direct connection is blocked (many mobile networks, strict office
 *    firewalls). It needs a server or an account of your own: without one, such calls can't connect.
 * Several addresses: separated by commas.
 */
$list = fn (?string $urls): array => array_values(array_filter(array_map('trim', explode(',', (string) $urls))));
$stun = $list(env('CALL_STUN_URLS', 'stun:stun.l.google.com:19302,stun:stun.cloudflare.com:3478'));
$turn = $list(env('CALL_TURN_URLS'));

return [
    'ice_servers' => array_values(array_filter([
        $stun ? ['urls' => $stun] : null,
        $turn ? ['urls' => $turn, 'username' => (string) env('CALL_TURN_USERNAME'), 'credential' => (string) env('CALL_TURN_CREDENTIAL')] : null,
    ])),
];
