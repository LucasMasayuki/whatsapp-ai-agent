<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class DeliveryZone extends Model
{
    protected $fillable = ['neighborhood', 'normalized_name', 'fee_cents', 'eta_minutes'];

    protected static function booted(): void
    {
        static::saving(fn (self $zone) => $zone->normalized_name = self::normalize($zone->neighborhood));
    }

    /**
     * "Vila Madalena", "vila  madalena" and "VILA MADALENA" match the same zone.
     */
    public static function normalize(string $name): string
    {
        return (string) Str::of($name)->ascii()->lower()->squish();
    }

    public static function findByName(string $name): ?self
    {
        return self::where('normalized_name', self::normalize($name))->first();
    }
}
