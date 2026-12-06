<?php

return [

    /*
    | Token you choose and paste in the Meta app dashboard. Meta sends it back
    | on the GET verification request (hub.verify_token).
    */
    'verify_token' => env('WHATSAPP_VERIFY_TOKEN'),

    /*
    | App secret from the Meta app (Settings > Basic). Used to validate the
    | X-Hub-Signature-256 header on every webhook POST.
    */
    'app_secret' => env('WHATSAPP_APP_SECRET'),

    /*
    | Permanent System User token with whatsapp_business_messaging permission.
    */
    'access_token' => env('WHATSAPP_ACCESS_TOKEN'),

    'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),

    'graph_url' => env('WHATSAPP_GRAPH_URL', 'https://graph.facebook.com'),

    'graph_version' => env('WHATSAPP_GRAPH_VERSION', 'v23.0'),

    /*
    | Free-form replies are only allowed within 24h of the customer's last
    | message. Outside the window, only approved templates can be sent.
    */
    'service_window_hours' => (int) env('WHATSAPP_SERVICE_WINDOW_HOURS', 24),

    'mark_as_read' => (bool) env('WHATSAPP_MARK_AS_READ', true),

];
