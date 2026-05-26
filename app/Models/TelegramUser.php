<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class TelegramUser extends Model
{
    protected $fillable = [
        'telegram_id',
        'chat_id',
        'username',
        'first_name',
        'last_name',
        'is_admin',
        'last_seen_at',
    ];

    protected function casts(): array
    {
        return [
            'is_admin' => 'boolean',
            'last_seen_at' => 'datetime',
        ];
    }

    public function cartItems(): HasMany
    {
        return $this->hasMany(CartItem::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function session(): HasOne
    {
        return $this->hasOne(BotSession::class);
    }
}