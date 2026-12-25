<?php

namespace CoinSystem\Models;

class NotificationDedupe extends Model
{
    protected $table = 'coin_notification_dedupe';

    public $timestamps = false;

    protected $casts = [
        'sent_at' => 'datetime',
    ];
}
