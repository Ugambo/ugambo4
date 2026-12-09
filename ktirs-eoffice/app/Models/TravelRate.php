<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Allowance per night for a band of grade levels, within the State, elsewhere in Nigeria, and abroad. */
class TravelRate extends Model
{
    public const SCOPES = ['within_state' => 'Within Katsina State', 'outside_state' => 'Elsewhere in Nigeria', 'abroad' => 'Abroad'];

    protected $fillable = ['label', 'gl_from', 'gl_to', 'within_state', 'outside_state', 'abroad'];

    protected function casts(): array
    {
        return ['gl_from' => 'integer', 'gl_to' => 'integer', 'within_state' => 'decimal:2', 'outside_state' => 'decimal:2', 'abroad' => 'decimal:2'];
    }

    public static function forGrade(?int $gl): ?self
    {
        return $gl === null ? null : self::where('gl_from', '<=', $gl)->where('gl_to', '>=', $gl)->orderBy('gl_from')->first();
    }

    public function perNight(string $scope): float
    {
        return (float) ($this->{$scope} ?? 0);
    }

    public function bandLabel(): string
    {
        return $this->label.' (GL '.str_pad((string) $this->gl_from, 2, '0', STR_PAD_LEFT).($this->gl_to !== $this->gl_from ? '–'.str_pad((string) $this->gl_to, 2, '0', STR_PAD_LEFT) : '').')';
    }
}
