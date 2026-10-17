<?php

return [

    /*
    | Telegram alert: sent once when this many guests dislike the same song
    | within the window below (and dislikes outnumber likes in it).
    | 0 disables the alert.
    */
    'dislike_alert_threshold' => (int) env('SONG_DISLIKE_ALERT_THRESHOLD', 3),

    'dislike_alert_window_minutes' => (int) env('SONG_DISLIKE_ALERT_WINDOW', 30),

];
