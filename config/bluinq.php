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

];
