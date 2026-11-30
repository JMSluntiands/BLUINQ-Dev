<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class ScoringRule extends Model
{
    protected $fillable = [
        'type',
        'points',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'points' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return Collection<int, self>
     */
    public static function ordered(): Collection
    {
        return static::query()
            ->orderBy('sort_order')
            ->orderBy('type')
            ->get();
    }

    /**
     * @return array<string, int>
     */
    public static function pointsByType(): array
    {
        return static::ordered()
            ->mapWithKeys(fn (self $rule) => [strtoupper($rule->type) => (int) $rule->points])
            ->all();
    }
}
