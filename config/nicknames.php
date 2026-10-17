<?php

// Nickname rules. Words are compared after folding (Turkish letters → ASCII,
// leetspeak digits → letters, everything but letters dropped), so list them folded.
return [
    'min' => 3,
    'max' => 20,

    // Changing an existing nickname: at most once per this many hours. Picking the first one is free.
    'change_cooldown_hours' => 24,

    // Rejected anywhere inside the nickname (long enough not to hit innocent words).
    'banned_substrings' => [
        'orospu', 'yarrak', 'yarak', 'amcik', 'amina', 'aminak', 'siktir', 'sikerim', 'sikeyim',
        'pezevenk', 'kahpe', 'kaltak', 'surtuk', 'yavsak', 'dalyarak', 'gavat', 'ibne', 'pust',
        'oruspu', 'anani', 'ananin', 'serefsiz', 'gerizekali', 'fuck', 'bitch', 'whore',
    ],

    // Rejected only as a whole word (short words that live inside innocent ones: "sikke", "gotik").
    'banned_words' => [
        'amk', 'aq', 'mk', 'oc', 'pic', 'sik', 'got', 'am', 'yarram', 'sex', 'seks',
    ],

    // Would make a guest look like staff or the venue itself (store names are added at runtime).
    'reserved_substrings' => [
        'personel', 'admin', 'yonetici', 'garson', 'barmen', 'barista', 'mudur', 'kasiyer',
        'crash', 'floyd', 'resmi', 'official', 'moderator',
    ],

    // "Sıfat İsim" suggestions shown pre-filled on the nickname step.
    'suggest_adjectives' => [
        'Gececi', 'Plak', 'Sessiz', 'Kayıp', 'Uykusuz', 'Yalnız', 'Hızlı', 'Kadim', 'Deli', 'Sakin',
        'Gizemli', 'Neşeli', 'Asi', 'Tatlı', 'Kara', 'Mavi', 'Gezgin', 'Dalgın', 'Şanslı', 'Efsane',
    ],
    'suggest_nouns' => [
        'Kuzgun', 'Avcısı', 'Baykuş', 'Kaplan', 'Tilki', 'Yolcu', 'Kaptan', 'Ozan', 'Filozof', 'Kurt',
        'Şair', 'Kedi', 'Martı', 'Kartal', 'Korsan', 'Dervişi', 'Gezgin', 'Balıkçı', 'Hoca', 'Rockçı',
    ],
];
