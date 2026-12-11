<?php

// ==================================
// KONFIGURASI MIDTRANS
// ==================================

define('MIDTRANS_IS_PRODUCTION', false);

define(
    'MIDTRANS_SERVER_KEY',
    'SB-Mid-server-GANTI_DENGAN_SERVER_KEY_KAMU'
);

define(
    'MIDTRANS_CLIENT_KEY',
    'SB-Mid-client-GANTI_DENGAN_CLIENT_KEY_KAMU'
);

define(
    'MIDTRANS_SIGNATURE_KEY',
    MIDTRANS_SERVER_KEY
);

// ==================================
// KONFIGURASI WEBSITE
// ==================================

define('PREMIUM_BASE_URL', '/premium');

define('MIDTRANS_SNAP_URL',
    MIDTRANS_IS_PRODUCTION
        ? 'https://app.midtrans.com/snap/v1/transactions'
        : 'https://app.sandbox.midtrans.com/snap/v1/transactions'
);

define('MIDTRANS_SNAP_JS',
    MIDTRANS_IS_PRODUCTION
        ? 'https://app.midtrans.com/snap/snap.js'
        : 'https://app.sandbox.midtrans.com/snap/snap.js'
);

date_default_timezone_set('Asia/Jakarta');