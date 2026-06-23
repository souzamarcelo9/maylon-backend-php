<?php

namespace Modules\PixManagement\Models;

use Illuminate\Database\Eloquent\Model;

class PixTransaction extends Model
{
    protected $table = 'pix_transactions';

    protected $fillable = [
        'trip_id',
        'txid',
        'emv',
        'status',
        'amount',
        'paid_at',
    ];

    protected $casts = [
        'paid_at' => 'datetime',
        'amount'  => 'decimal:2',
    ];

    // Relacionamento com trip_requests
    public function tripRequest()
    {
        return $this->belongsTo(
            \Modules\TripManagement\Entities\TripRequest::class,
            'trip_id'
        );
    }

    // Scopes úteis
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopePaid($query)
    {
        return $query->where('status', 'paid');
    }
}
