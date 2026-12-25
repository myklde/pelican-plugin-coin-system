<?php

namespace CoinSystem\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SignupGrant extends Model
{
    protected $table = 'coin_signup_grants';

    public $timestamps = false;

    protected $casts = [
        'amount_micros' => 'integer',
        'granted_at' => 'datetime',
        'created_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
