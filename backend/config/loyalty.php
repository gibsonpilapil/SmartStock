<?php

return [

    /*
    |--------------------------------------------------------------------------
    | SLP Member Loyalty Settings
    |--------------------------------------------------------------------------
    | Earn rate: points awarded per ₱1 spent on a completed sale.
    | Redeem rate: every `redeem_points` points converts to ₱`redeem_peso`
    | of store credit (applied to the member's next purchase).
    */

    'earn_per_peso' => 1,   // 1 point per ₱1 spent
    'redeem_points' => 100, // 100 points
    'redeem_peso' => 5,     // = ₱5 store credit

];
