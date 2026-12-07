<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One entry in a vehicle's history: registered, attached, papers renewed, grounded, back, disposed… */
class FleetVehicleEvent extends Model
{
    protected $fillable = ['fleet_vehicle_id', 'action', 'note', 'user_id'];

    public const ACTIONS = [
        'registered' => 'Registered',
        'updated' => 'Details changed',
        'attached' => 'Attached',
        'papers' => 'Papers renewed',
        'odometer' => 'Odometer corrected',
        'workshop' => 'Into the workshop',
        'repaired' => 'Back on the road',
        'grounded' => 'Grounded',
        'restored' => 'Back on the road',
        'disposed' => 'Disposed of',
    ];

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(FleetVehicle::class, 'fleet_vehicle_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function actionLabel(): string
    {
        return self::ACTIONS[$this->action] ?? ucfirst($this->action);
    }
}
