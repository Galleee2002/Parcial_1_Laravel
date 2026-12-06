<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class Service extends Model
{
    protected $fillable = [
        'title',
        'short_description',
        'full_description',
        'price',
        'delivery_days',
        'is_active',
    ];

    public function price(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value / 100,
            set: fn ($value) => $value * 100,
        );
    }

    /**
     * Usuarios que contrataron el servicio.
     */
    public function users()
    {
        return $this->belongsToMany(
            User::class,
            'users_have_services',
            'service_fk',
            'user_fk',
            'id',
            'id',
        )->withTimestamps()->withPivot('id');
    }
}
