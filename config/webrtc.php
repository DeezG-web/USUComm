<?php

return [
    'ice_servers' => array_values(array_filter([
        env('WEBRTC_STUN_URL') ? [
            'urls' => env('WEBRTC_STUN_URL'),
        ] : null,
        env('WEBRTC_TURN_URL') ? [
            'urls' => env('WEBRTC_TURN_URL'),
            'username' => env('WEBRTC_TURN_USERNAME'),
            'credential' => env('WEBRTC_TURN_CREDENTIAL'),
        ] : null,
    ])),
];
