<?php

namespace Modules\PixManagement\Models;

use Illuminate\Database\Eloquent\Model;

class BtgToken extends Model
{
    protected $table = 'btg_tokens';

    protected $fillable = [
        'access_token',
        'refresh_token',
        'expires_at',
        'refresh_expires_at',
    ];

    protected $casts = [
        'expires_at'         => 'datetime',
        'refresh_expires_at' => 'datetime',
    ];

    // Verifica se o access_token ainda é válido (com 5 min de margem)
    public function isAccessTokenValid(): bool
    {
        return $this->expires_at > now()->addMinutes(5);
    }

    // Verifica se o refresh_token ainda é válido
    public function isRefreshTokenValid(): bool
    {
        return $this->refresh_expires_at > now();
    }

    // Quantos dias faltam para o refresh_token expirar
    public function daysUntilRefreshExpires(): int
    {
        return (int) now()->diffInDays($this->refresh_expires_at, false);
    }
}
