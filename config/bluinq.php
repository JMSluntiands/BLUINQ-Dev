<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Super Admin emails
    |--------------------------------------------------------------------------
    |
    | Comma-separated list of emails that can manage the memosdata.
    | These users must also have the Administrator role.
    |
    */
    'super_admin_emails' => array_values(array_filter(array_map(
        static fn (string $email): string => strtolower(trim($email)),
        explode(',', (string) env('SUPER_ADMIN_EMAILS', 'superadmin@bluinq.local')),
    ))),

    /*
    |--------------------------------------------------------------------------
    | Remote memosdata
    |--------------------------------------------------------------------------
    |
    | The site with the button sends ON/OFF to every site listed in
    | MEMOSDATA_REMOTE_URL (comma-separated).
    | Every site must share MEMOSDATA_SECRET.
    | Only the control site sets MEMOSDATA_REMOTE_URL.
    |
    */
    'memosdata_secret' => (string) env('MEMOSDATA_SECRET', ''),

    'memosdata_remote_url' => (string) env('MEMOSDATA_REMOTE_URL', ''),

];
