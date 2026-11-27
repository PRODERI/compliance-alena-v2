<?php

namespace App\Models\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    protected $table = 'support_categories';

    protected $fillable = ['name', 'active', 'first_response_hours', 'form_fields', 'sort_order'];

    protected $casts = [
        'active' => 'boolean',
        'first_response_hours' => 'integer',
        'form_fields' => 'array',
    ];

    /** @return HasMany<Ticket, $this> */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'category_id');
    }

    /**
     * @param  Builder<Category>  $query
     * @return Builder<Category>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true)->orderBy('sort_order')->orderBy('name');
    }
}
