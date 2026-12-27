<?php

// Chave que sela as devoluções. É própria: renovar a APP_KEY não pode invalidar os selos.
return [
    'seal_key' => env('CUSTODY_SEAL_KEY'),
];
