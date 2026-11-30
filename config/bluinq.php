<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Super Admin emails
    |--------------------------------------------------------------------------
    |
    | Comma-separated list of emails that can manage the kill switch.
    | These users must also have the Administrator role.
    |
    */
    'super_admin_emails' => array_values(array_filter(array_map(
        static fn (string $email): string => strtolower(trim($email)),
        explode(',', (string) env('SUPER_ADMIN_EMAILS', 'superadmin@bluinq.local')),
    ))),

    /*
    |--------------------------------------------------------------------------
    | Remote kill switch
    |--------------------------------------------------------------------------
    |
    | The site with the button sends ON/OFF to every site listed in
    | KILL_SWITCH_REMOTE_URL (comma-separated).
    | Every site must share KILL_SWITCH_SECRET.
    | Only the control site sets KILL_SWITCH_REMOTE_URL.
    |
    */
    'kill_switch_secret' => (string) env('KILL_SWITCH_SECRET', ''),

    'kill_switch_remote_url' => (string) env('KILL_SWITCH_REMOTE_URL', ''),

];
